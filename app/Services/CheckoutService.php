<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Support\Db;
use App\Support\HttpException;
use App\Validation\Input;
use App\Middleware\Security;

final class CheckoutService
{
    public function pay(array $user, int $orderId, array $data): array
    {
        return Db::transaction(function () use ($user, $orderId, $data) {
            $orderRepository = new OrderRepository();
            $order = $orderRepository->find($orderId, true);
            Security::order($user, $order);
            // The order row is the idempotency boundary: retry returns the same payment.
            if ($order['status_pesanan'] === 'PAID') {
                return $orderRepository->detail($orderId);
            }
            if ($order['status_pesanan'] !== 'DRAFT') {
                throw new HttpException(409, 'Pesanan dibatalkan dan tidak dapat dibayar.');
            }
            if ((int) ($data['version_no'] ?? 0) !== (int) $order['version_no']) {
                throw new HttpException(409, 'Isi draft berubah. Muat ulang sebelum membayar.');
            }
            $paymentMethod = Input::enum($data['method'] ?? '', ['CASH', 'QRIS'], 'Metode pembayaran');
            $detail = $orderRepository->detail($orderId);
            if (!$detail['items']) {
                throw new HttpException(422, 'Pesanan kosong.');
            }
            $total = Input::units($detail['total']);
            if ($paymentMethod === 'CASH' && Input::units($data['received'] ?? '0') < $total) {
                throw new HttpException(422, 'Uang diterima belum mencukupi tagihan.');
            }
            if ($paymentMethod === 'QRIS' && ($data['confirmed'] ?? '') !== '1') {
                throw new HttpException(422, 'Konfirmasikan pembayaran QRIS yang sudah diterima.');
            }
            $this->lockAndValidateMenus($orderRepository, $orderId);
            $lockedIngredients = $this->lockAndValidateIngredients($orderRepository, $orderId);
            $this->deductIngredients($orderRepository, $orderId, $user, $lockedIngredients);
            $this->recordPayment($orderRepository, $orderId, $user, $paymentMethod, $total);
            return $orderRepository->detail($orderId);
        });
    }

    private function lockAndValidateMenus(OrderRepository $orderRepository, int $orderId): void
    {
        // Parent menu locks prevent concurrent price/status/recipe edits during calculation.
        $menus = $orderRepository->all(
            <<<'SQL'
                SELECT
                    m.*
                FROM
                    menu m
                    JOIN detail_pesanan d USING (id_menu)
                WHERE
                    d.id_pesanan = ?
                ORDER BY
                    m.id_menu
                FOR SHARE OF
                    m
                SQL,
            [$orderId],
        );
        foreach ($menus as $menu) {
            if ($menu['status_menu'] !== 'AKTIF') {
                throw new HttpException(
                    409,
                    "{$menu['nama_menu']} sudah nonaktif. Edit draft terlebih dahulu.",
                );
            }
            if (
                !(int) $orderRepository->value('SELECT COUNT(*) FROM detail_bahan_menu WHERE id_menu=?', [
                    $menu['id_menu'],
                ])
            ) {
                throw new HttpException(
                    422,
                    "Resep {$menu['nama_menu']} belum tersedia. Owner perlu melengkapi halaman Resep (/resep).",
                );
            }
        }
    }

    /** Locks follow id_bahan order; every lock remains inside the pay() transaction. */
    private function lockAndValidateIngredients(OrderRepository $orderRepository, int $orderId): array
    {
        $ingredientNeeds = $orderRepository->all(
            <<<'SQL'
                SELECT
                    r.id_bahan,
                    SUM(d.jumlah * r.jumlah_bahan) AS required
                FROM
                    detail_pesanan d
                    JOIN detail_bahan_menu r USING (id_menu)
                WHERE
                    d.id_pesanan = ?
                GROUP BY
                    r.id_bahan
                ORDER BY
                    r.id_bahan
                SQL,
            [$orderId],
        );
        $lockedIngredients = [];
        foreach ($ingredientNeeds as $need) {
            $ingredient = $orderRepository->one('SELECT * FROM bahan_baku WHERE id_bahan=? FOR UPDATE', [
                $need['id_bahan'],
            ]);
            $available = Input::units($ingredient['stok'], 3, false);
            $required = Input::units($need['required'], 3);
            if ($available < $required) {
                throw new HttpException(
                    409,
                    "Stok {$ingredient['nama_bahan']} kurang: tersedia {$ingredient['stok']} {$ingredient['satuan']}, kebutuhan {$need['required']}, kurang " .
                        Input::decimal($required - $available, 3) .
                        " {$ingredient['satuan']}.",
                );
            }
            $lockedIngredients[] = [$need, $ingredient];
        }
        return $lockedIngredients;
    }

    private function deductIngredients(
        OrderRepository $orderRepository,
        int $orderId,
        array $user,
        array $lockedIngredients,
    ): void {
        foreach ($lockedIngredients as [$need, $ingredient]) {
            $orderRepository->query('UPDATE bahan_baku SET stok=stok-?::numeric WHERE id_bahan=?', [
                $need['required'],
                $ingredient['id_bahan'],
            ]);
            $orderRepository->query(
                <<<'SQL'
                    INSERT INTO
                        stok_mutasi (id_bahan, id_pesanan, delta_jumlah, jenis, id_pengguna, alasan)
                    VALUES
                        (?, ?, - ?::numeric, 'PENJUALAN', ?, 'Checkout pesanan')
                    SQL,
                [$ingredient['id_bahan'], $orderId, $need['required'], $user['id_pengguna']],
            );
        }
    }

    private function recordPayment(
        OrderRepository $orderRepository,
        int $orderId,
        array $user,
        string $paymentMethod,
        int $total,
    ): void {
        $orderRepository->query(
            'INSERT INTO pembayaran(id_pesanan,metode_pembayaran,nominal) VALUES (?,?,?)',
            [$orderId, $paymentMethod, Input::decimal($total)],
        );
        $orderRepository->query(
            "UPDATE pesanan SET status_pesanan='PAID',version_no=version_no+1 WHERE id_pesanan=?",
            [$orderId],
        );
        $orderRepository->audit(
            (int) $user['id_pengguna'],
            'pesanan',
            $orderId,
            'CHECKOUT',
            ['status' => 'DRAFT'],
            ['status' => 'PAID', 'metode' => $paymentMethod, 'total' => Input::decimal($total)],
        );
    }
}
