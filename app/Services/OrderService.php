<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Support\Db;
use App\Support\HttpException;
use App\Validation\Input;
use App\Middleware\Security;

final class OrderService
{
    private OrderRepository $orderRepository;

    public function __construct()
    {
        $this->orderRepository = new OrderRepository();
    }

    public function save(array $user, array $data, ?int $orderId = null): array
    {
        return Db::transaction(function () use ($user, $data, $orderId) {
            $snapshotPrices = [];
            $createKey = Input::text($data['create_key'] ?? '', 'Kunci formulir', 64);
            if (!preg_match('/^[a-f0-9]{32,64}$/D', $createKey)) {
                throw new HttpException(422, 'Kunci formulir tidak valid.');
            }
            if (!$orderId) {
                // Serialize retries sharing a form key before checking existence.
                $this->orderRepository->query('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [
                    $createKey,
                ]);
                $existing = $this->orderRepository->one('SELECT * FROM pesanan WHERE create_key=?', [
                    $createKey,
                ]);
                if ($existing) {
                    Security::order($user, $existing);
                    return $this->orderRepository->detail((int) $existing['id_pesanan']);
                }
            } else {
                $order = $this->orderRepository->find($orderId, true);
                Security::order($user, $order);
                if ($order['status_pesanan'] !== 'DRAFT') {
                    throw new HttpException(409, 'Hanya draft yang dapat diedit.');
                }
                if ((int) ($data['version_no'] ?? 0) !== (int) $order['version_no']) {
                    throw new HttpException(
                        409,
                        'Draft berubah di tab lain. Buka ulang draft untuk memuat versi terbaru.',
                    );
                }
                foreach ($this->orderRepository->detail($orderId)['items'] as $item) {
                    $snapshotPrices[(int) $item['id_menu']] = $item['harga_satuan'];
                }
            }
            $validatedItems = $this->validateItems($data['items'] ?? [], $snapshotPrices);
            if (!$orderId) {
                $orderId = (int) $this->orderRepository->value(
                    'INSERT INTO pesanan(id_pengguna,create_key) VALUES (?,?) RETURNING id_pesanan',
                    [$user['id_pengguna'], $createKey],
                );
            } else {
                $this->orderRepository->query('DELETE FROM detail_pesanan WHERE id_pesanan=?', [$orderId]);
                $this->orderRepository->query(
                    'UPDATE pesanan SET version_no=version_no+1 WHERE id_pesanan=?',
                    [$orderId],
                );
            }
            $detailNumber = 1;
            foreach ($validatedItems as $menuId => $item) {
                $this->orderRepository->query(
                    'INSERT INTO detail_pesanan(id_pesanan,no_detail,id_menu,jumlah,harga_satuan) VALUES (?,?,?,?,?)',
                    [$orderId, $detailNumber++, $menuId, $item['jumlah'], $item['harga']],
                );
            }
            $this->orderRepository->audit(
                (int) $user['id_pengguna'],
                'pesanan',
                $orderId,
                $snapshotPrices ? 'UPDATE' : 'CREATE',
                [],
                ['items' => $validatedItems],
            );
            return $this->orderRepository->detail($orderId);
        });
    }

    public function cancel(array $user, int $orderId): void
    {
        Db::transaction(function () use ($user, $orderId) {
            $order = $this->orderRepository->find($orderId, true);
            Security::order($user, $order);
            if ($order['status_pesanan'] === 'CANCELED') {
                return;
            }
            if ($order['status_pesanan'] !== 'DRAFT') {
                throw new HttpException(409, 'Pesanan lunas tidak dapat dibatalkan.');
            }
            $this->orderRepository->query(
                "UPDATE pesanan SET status_pesanan='CANCELED',version_no=version_no+1 WHERE id_pesanan=?",
                [$orderId],
            );
            $this->orderRepository->audit(
                (int) $user['id_pengguna'],
                'pesanan',
                $orderId,
                'CANCEL',
                ['status' => 'DRAFT'],
                ['status' => 'CANCELED'],
            );
        });
    }

    /** Existing item prices are snapshots; only new items take the current menu price. */
    private function validateItems(mixed $items, array $snapshotPrices): array
    {
        if (is_string($items)) {
            try {
                $items = json_decode($items, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new HttpException(422, 'Keranjang tidak valid.');
            }
        }
        if (!is_array($items) || count($items) < 1 || count($items) > 100) {
            throw new HttpException(422, 'Tambahkan 1–100 jenis menu ke keranjang.');
        }
        $validatedItems = [];
        $total = 0;
        usort(
            $items,
            static fn ($firstItem, $secondItem) => (int) ($firstItem['id_menu'] ?? 0) <=>
                (int) ($secondItem['id_menu'] ?? 0),
        );
        foreach ($items as $item) {
            $menuId = Input::integer($item['id_menu'] ?? null, 'Menu', 1, 2147483647);
            $quantity = Input::integer($item['jumlah'] ?? null, 'Jumlah');
            if (isset($validatedItems[$menuId])) {
                throw new HttpException(422, 'Menu yang sama tidak boleh duplikat.');
            }
            $menu = $this->orderRepository->one('SELECT * FROM menu WHERE id_menu=? FOR SHARE', [$menuId]);
            if (!$menu || $menu['status_menu'] !== 'AKTIF') {
                throw new HttpException(
                    409,
                    'Menu tidak tersedia atau sudah dinonaktifkan. Hapus item tersebut dari keranjang.',
                );
            }
            $price = $snapshotPrices[$menuId] ?? $menu['harga'];
            if (
                !isset($snapshotPrices[$menuId]) &&
                isset($item['harga_satuan']) &&
                Input::units($item['harga_satuan']) !== Input::units($price)
            ) {
                throw new HttpException(
                    409,
                    "Harga {$menu['nama_menu']} berubah. Harga terbaru " .
                        \rupiah($price) .
                        '. Muat katalog ulang sebelum menyimpan.',
                );
            }
            $total += Input::units($price) * $quantity;
            $validatedItems[$menuId] = ['jumlah' => $quantity, 'harga' => $price];
        }
        if ($total > 999999999999) {
            throw new HttpException(422, 'Total melebihi batas transaksi.');
        }
        return $validatedItems;
    }
}
