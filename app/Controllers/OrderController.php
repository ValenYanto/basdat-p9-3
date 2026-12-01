<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Services\OrderService;
use App\Services\CheckoutService;
use App\Middleware\Security;
use App\Support\HttpException;

final class OrderController
{
    public function pos(array $user, ?int $orderId = null): void
    {
        $orderRepository = new OrderRepository();
        $order = $orderId ? $orderRepository->detail($orderId) : null;
        if ($order) {
            Security::order($user, $order);
            if ($order['status_pesanan'] !== 'DRAFT') {
                throw new HttpException(409, 'Hanya draft yang dapat dibuka di POS.');
            }
        }
        render('pos', [
            'title' => $orderId ? 'Edit draft #' . $orderId : 'Kasir & pesanan',
            'user' => $user,
            'menus' => $orderRepository->catalogue(),
            'order' => $order,
        ]);
    }

    public function listing(array $user): void
    {
        $orderRepository = new OrderRepository();
        render('orders', [
            'title' => 'Pesanan',
            'user' => $user,
            'listing' => $orderRepository->listing($user, $_GET),
            'cashiers' => $user['is_owner']
                ? $orderRepository->all('SELECT id_pengguna,nama FROM pengguna ORDER BY nama')
                : [],
        ]);
    }

    public function detail(array $user, int $orderId, bool $receipt = false): void
    {
        $order = (new OrderRepository())->detail($orderId);
        Security::order($user, $order);
        render($receipt ? 'receipt' : 'order', [
            'title' => 'Pesanan #' . str_pad((string) $orderId, 4, '0', STR_PAD_LEFT),
            'user' => $user,
            'order' => $order,
        ]);
    }

    public function save(array $user, array $data, ?int $orderId = null): array
    {
        return (new OrderService())->save($user, $data, $orderId);
    }

    public function checkout(array $user, int $orderId, array $data): array
    {
        return (new CheckoutService())->pay($user, $orderId, $data);
    }

    public function cancel(array $user, int $orderId): void
    {
        (new OrderService())->cancel($user, $orderId);
    }
}
