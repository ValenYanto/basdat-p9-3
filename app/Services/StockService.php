<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\Security;
use App\Repositories\Repository;
use App\Support\Db;
use App\Support\HttpException;
use App\Validation\Input;

final class StockService
{
    public function adjust(array $user, int $id, array $data): void
    {
        Security::owner($user);
        Db::transaction(function () use ($user, $id, $data) {
            $repository = new Repository();
            $ingredient = $repository->one('SELECT * FROM bahan_baku WHERE id_bahan=? FOR UPDATE', [$id]);
            if (!$ingredient) {
                throw new HttpException(404, 'Bahan tidak ditemukan.');
            }
            $movementType = Input::enum($data['jenis'] ?? '', ['RESTOCK', 'PENYESUAIAN'], 'Jenis mutasi');
            $amount = Input::units($data['jumlah'] ?? '', 3, $movementType === 'RESTOCK');
            $before = Input::units($ingredient['stok'], 3, false);
            $delta = $movementType === 'RESTOCK' ? $amount : $amount - $before;
            if ($delta === 0) {
                throw new HttpException(422, 'Saldo stok tidak berubah.');
            }
            $reason = Input::text($data['alasan'] ?? '', 'Alasan mutasi', 500);
            $repository->query('UPDATE bahan_baku SET stok=stok+?::numeric WHERE id_bahan=?', [
                Input::decimal($delta, 3),
                $id,
            ]);
            $repository->query(
                'INSERT INTO stok_mutasi(id_bahan,delta_jumlah,jenis,id_pengguna,alasan) VALUES (?,?,?,?,?)',
                [$id, Input::decimal($delta, 3), $movementType, $user['id_pengguna'], $reason],
            );
            $repository->audit(
                (int) $user['id_pengguna'],
                'bahan_baku',
                $id,
                $movementType,
                ['stok' => $ingredient['stok']],
                ['delta' => Input::decimal($delta, 3), 'alasan' => $reason],
            );
        });
    }

    public function recipe(array $user, int $id, array $data): void
    {
        Security::owner($user);
        Db::transaction(function () use ($user, $id, $data) {
            $repository = new Repository();
            if (!$repository->one('SELECT * FROM menu WHERE id_menu=? FOR UPDATE', [$id])) {
                throw new HttpException(404, 'Menu tidak ditemukan.');
            }
            $ingredientIds = $data['id_bahan'] ?? [];
            $ingredientAmounts = $data['jumlah_bahan'] ?? [];
            if (!is_array($ingredientIds) || !is_array($ingredientAmounts) || count($ingredientIds) > 100) {
                throw new HttpException(422, 'Rincian resep tidak valid.');
            }
            $validatedIngredients = [];
            foreach ($ingredientIds as $index => $ingredientValue) {
                if ($ingredientValue === '') {
                    continue;
                }
                $ingredientId = Input::integer($ingredientValue, 'Bahan', 1, 2147483647);
                if (isset($validatedIngredients[$ingredientId])) {
                    throw new HttpException(422, 'Bahan duplikat. Gabungkan takarannya.');
                }
                $validatedIngredients[$ingredientId] = Input::decimal(
                    Input::units($ingredientAmounts[$index] ?? '', 3),
                    3,
                );
            }
            $previousRecipe = $repository->all('SELECT * FROM detail_bahan_menu WHERE id_menu=?', [$id]);
            $repository->query('DELETE FROM detail_bahan_menu WHERE id_menu=?', [$id]);
            foreach ($validatedIngredients as $ingredientId => $amount) {
                $repository->query(
                    'INSERT INTO detail_bahan_menu(id_menu,id_bahan,jumlah_bahan) VALUES (?,?,?)',
                    [$id, $ingredientId, $amount],
                );
            }
            $repository->audit(
                (int) $user['id_pengguna'],
                'resep',
                $id,
                'UPDATE',
                $previousRecipe,
                $validatedIngredients,
            );
        });
    }
}
