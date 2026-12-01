<?php

declare(strict_types=1);
require dirname(__DIR__) . '/config/bootstrap.php';
use App\Controllers\AuthController;
use App\Controllers\OrderController;
use App\Controllers\ManagementController;
use App\Services\AuthService;
use App\Services\MasterService;
use App\Services\ReportsService;
use App\Middleware\Security;
use App\Support\HttpException;
use App\Validation\Input;

// Start secure session, then resolve request data and authentication.
Security::start();
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$requestMethod = $_SERVER['REQUEST_METHOD'];
$expectsJson =
    str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') ||
    str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
$data = $_POST;
$user = null;
function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => $data], JSON_THROW_ON_ERROR);
    exit();
}

function finish(string $target, string $message = 'Perubahan berhasil disimpan.'): never
{
    global $expectsJson;
    if ($expectsJson) {
        respond(['redirect' => $target, 'message' => $message]);
    }
    $_SESSION['flash'] = ['success', $message];
    unset($_SESSION['old']);
    redirect($target);
}
try {
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        try {
            $data = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'JSON tidak valid.');
        }
        if (!is_array($data)) {
            throw new HttpException(400, 'Payload harus objek JSON.');
        }
    }
    if ($requestMethod === 'POST') {
        Security::csrf($data);
    }
    initializeDefaultAccounts();
    $authService = new AuthService();
    $user = $authService->user();
    // Authentication routes.
    if ($requestPath === '/login') {
        if ($requestMethod === 'GET') {
            if ($user) {
                redirect($user['is_owner'] ? '/dashboard' : '/pos');
            }
            (new AuthController())->show();
        } elseif ($requestMethod === 'POST') {
            (new AuthController())->login($data);
        } else {
            throw new HttpException(405, 'Metode tidak diizinkan.');
        }
        exit();
    }
    if (!$user || (!$user['is_owner'] && !$user['is_kasir'])) {
        if ($expectsJson) {
            throw new HttpException(
                401,
                'Sesi login berakhir. Masuk kembali; keranjang lokal tetap tersedia.',
            );
        }
        redirect('/login');
    }
    if ($requestPath === '/' && $requestMethod === 'GET') {
        redirect($user['is_owner'] ? '/dashboard' : '/pos');
    }
    if ($requestPath === '/logout' && $requestMethod === 'POST') {
        (new AuthController())->logout();
    }
    // Cashier workflow: catalogue, drafts, checkout, cancellation and receipts.
    $orderController = new OrderController();
    $managementController = new ManagementController();
    if ($requestPath === '/pos/katalog' && $requestMethod === 'GET') {
        respond((new App\Repositories\OrderRepository())->catalogue());
    }
    if ($requestPath === '/pos' && $requestMethod === 'GET') {
        $orderController->pos(
            $user,
            isset($_GET['edit']) ? Input::integer($_GET['edit'], 'Pesanan', 1, 2147483647) : null,
        );
        exit();
    }
    if ($requestPath === '/pesanan' && $requestMethod === 'GET') {
        $orderController->listing($user);
        exit();
    }
    if (preg_match('#^/pesanan/(\d+)(/struk)?$#D', $requestPath, $routeMatches) && $requestMethod === 'GET') {
        $orderController->detail($user, (int) $routeMatches[1], isset($routeMatches[2]));
        exit();
    }
    if (
        ($requestPath === '/pesanan' ||
            preg_match('#^/pesanan/(\d+)/update$#D', $requestPath, $routeMatches)) &&
        $requestMethod === 'POST'
    ) {
        $id = $requestPath === '/pesanan' ? null : (int) $routeMatches[1];
        if (isset($data['quantity']) && is_array($data['quantity'])) {
            $data['items'] = [];
            foreach ($data['quantity'] as $menuId => $quantity) {
                if ((string) $quantity !== '0' && (string) $quantity !== '') {
                    $data['items'][] = [
                        'id_menu' => $menuId,
                        'jumlah' => $quantity,
                        'harga_satuan' => $data['price'][$menuId] ?? '0',
                    ];
                }
            }
        }
        $order = $orderController->save($user, $data, $id);
        if ($expectsJson) {
            respond($order, $id ? 200 : 201);
        }
        finish('/pesanan/' . $order['id_pesanan'], 'Draft berhasil disimpan.');
    }
    if (
        preg_match('#^/pesanan/(\d+)/(checkout|cancel)$#D', $requestPath, $routeMatches) &&
        $requestMethod === 'POST'
    ) {
        if ($routeMatches[2] === 'cancel') {
            $orderController->cancel($user, (int) $routeMatches[1]);
            finish('/pesanan/' . $routeMatches[1], 'Draft berhasil dibatalkan.');
        }
        $order = $orderController->checkout($user, (int) $routeMatches[1], $data);
        if ($expectsJson) {
            respond($order);
        }
        finish('/pesanan/' . $routeMatches[1], 'Pembayaran tersimpan. Stok diperbarui tepat sekali.');
    }
    // Owner-only modules are checked on the server before dispatch.
    $module = explode('/', trim($requestPath, '/'))[0];
    if (
        in_array(
            $module,
            ['dashboard', 'menu', 'bahan', 'resep', 'pengeluaran', 'karyawan', 'gaji', 'laporan', 'pengguna'],
            true,
        )
    ) {
        Security::owner($user);
    }
    if (in_array($requestPath, ['/dashboard', '/laporan'], true) && $requestMethod === 'GET') {
        if ($requestPath === '/laporan' && ($_GET['export'] ?? '') === 'csv') {
            (new ReportsService())->export($_GET);
            exit();
        }
        $managementController->report($user, $requestPath === '/dashboard');
        exit();
    }
    if (isset(MasterService::MAP[$module])) {
        if ($requestPath === '/' . $module && $requestMethod === 'GET') {
            $managementController->master($user, $module);
            exit();
        }
        if ($requestPath === '/' . $module && $requestMethod === 'POST') {
            $managementController->save($user, $module, $data, null);
            finish('/' . $module);
        }
        if (
            preg_match(
                '#^/' . preg_quote($module, '#') . '/(\d+)/(update|delete|stock)$#D',
                $requestPath,
                $routeMatches,
            ) &&
            $requestMethod === 'POST'
        ) {
            if ($routeMatches[2] === 'stock' && $module === 'bahan') {
                $managementController->stock($user, (int) $routeMatches[1], $data);
                finish('/bahan', 'Mutasi stok tercatat.');
            }
            if ($routeMatches[2] === 'delete') {
                finish(
                    '/' . $module,
                    $managementController->delete($user, $module, (int) $routeMatches[1], $data),
                );
            }
            if ($routeMatches[2] === 'update') {
                $managementController->save($user, $module, $data, (int) $routeMatches[1]);
                finish('/' . $module);
            }
        }
    }
    if ($requestPath === '/resep' && $requestMethod === 'GET') {
        $managementController->recipes($user);
        exit();
    }
    if (preg_match('#^/resep/(\d+)$#D', $requestPath, $routeMatches) && $requestMethod === 'POST') {
        $managementController->recipe($user, (int) $routeMatches[1], $data);
        finish('/resep?menu=' . $routeMatches[1], 'Komposisi resep disimpan atomik.');
    }
    if ($requestPath === '/pengguna' && $requestMethod === 'GET') {
        $managementController->users($user);
        exit();
    }
    if (preg_match('#^/pengguna/(\d+)/reset$#D', $requestPath, $routeMatches) && $requestMethod === 'POST') {
        $managementController->reset($user, (int) $routeMatches[1], $data);
        finish('/pengguna', 'Password berhasil direset.');
    }
    throw new HttpException(404, 'Halaman tidak ditemukan.');
} catch (Throwable $exception) {
    $status = $exception instanceof HttpException ? $exception->status : 500;
    $message = $exception->getMessage();
    $errors = $exception instanceof HttpException ? $exception->errors : [];
    if ($exception instanceof PDOException) {
        $code = $exception->getCode();
        if ($code === '23505') {
            $status = 409;
            $message = 'Data dengan nama, username, atau periode yang sama sudah ada.';
        } elseif ($code === '23503') {
            $status = 409;
            $message = 'Data masih direferensikan atau referensi tidak tersedia.';
        } elseif ($code === '23514' || $code === '22003') {
            $status = 422;
            $message = 'Nilai melanggar aturan integritas data.';
        } elseif (in_array($code, ['40001', '40P01'], true)) {
            $status = 409;
            $message = 'Transaksi lain sedang memperbarui data yang sama. Coba lagi dengan aman.';
        }
    }
    if ($status === 500) {
        error_log(get_class($exception) . ': ' . $exception->getMessage());
        $message =
            'Layanan belum dapat memproses permintaan. Periksa koneksi database atau hubungi pengelola; perubahan gagal dibatalkan.';
    }
    http_response_code($status);
    if ($expectsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $message, 'errors' => $errors], JSON_THROW_ON_ERROR);
        exit();
    }
    if ($requestMethod === 'POST') {
        $old = $data;
        unset($old['password'], $old['_csrf']);
        $_SESSION['old'] = $old;
        $_SESSION['errors'] = $errors;
        $_SESSION['flash'] = ['error', $message];
        if ($requestPath === '/login') {
            render('login', ['title' => 'Masuk', 'error' => $message]);
            exit();
        }
        $back = $data['_return'] ?? '/pesanan';
        if (
            !is_string($back) ||
            !preg_match(
                '#^/(pos|pesanan|menu|bahan|resep|pengeluaran|karyawan|gaji|pengguna)([/?][a-zA-Z0-9_=?&%.-]*)?$#D',
                $back,
            )
        ) {
            $back = '/pesanan';
        }
        redirect($back);
    }
    render('error', [
        'title' => 'Permintaan tidak dapat diproses',
        'user' => $user,
        'message' => $message,
        'status' => $status,
    ]);
}
