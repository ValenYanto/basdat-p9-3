<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Validation\Input;
use App\Support\HttpException;

final class OrderRepository extends Repository
{
    private const PAGE_SIZE = 12;

    public function draftCount(array $user): mixed
    {
        return $this->value(
            "SELECT COUNT(*) FROM pesanan WHERE status_pesanan='DRAFT'"
                . ($user['is_owner'] ? '' : ' AND id_pengguna=?'),
            $user['is_owner'] ? [] : [$user['id_pengguna']]
        );
    }

    public function find(int $id, bool $lock = false): array
    {
        $order = $this->one('SELECT * FROM pesanan WHERE id_pesanan=?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if (!$order) {
            throw new HttpException(404, 'Pesanan tidak ditemukan.');
        }
        return $order;
    }

    public function detail(int $id): array
    {
        $order = $this->find($id);
        $order['items'] = $this->all(
            <<<'SQL'
                SELECT
                    d.*,
                    m.nama_menu,
                    d.jumlah * d.harga_satuan AS subtotal
                FROM
                    detail_pesanan d
                    JOIN menu m USING (id_menu)
                WHERE
                    id_pesanan = ?
                ORDER BY
                    no_detail
                SQL,
            [$id],
        );
        $order['total'] = $this->value(
            'SELECT COALESCE(SUM(jumlah*harga_satuan),0) FROM detail_pesanan WHERE id_pesanan=?',
            [$id],
        );
        $order['payment'] = $this->one('SELECT * FROM pembayaran WHERE id_pesanan=?', [$id]);
        $order['nama'] = $this->value('SELECT nama FROM pengguna WHERE id_pengguna=?', [
            $order['id_pengguna'],
        ]);
        $order['history'] = $this->all(
            <<<'SQL'
                SELECT
                    a.action,
                    a.waktu,
                    u.nama
                FROM
                    audit_log a
                    JOIN pengguna u USING (id_pengguna)
                WHERE
                    entity = 'pesanan'
                    AND entity_id = ?
                ORDER BY
                    waktu
                SQL,
            [(string) $id],
        );
        return $order;
    }

    public function catalogue(): array
    {
        return $this->all(
            <<<'SQL'
                SELECT
                    m.*,
                    (
                        SELECT
                            COUNT(*)
                        FROM
                            detail_bahan_menu r
                        WHERE
                            r.id_menu = m.id_menu
                    ) AS recipe_count,
                    (
                        SELECT
                            MIN(FLOOR(b.stok / r.jumlah_bahan))
                        FROM
                            detail_bahan_menu r
                            JOIN bahan_baku b USING (id_bahan)
                        WHERE
                            r.id_menu = m.id_menu
                    ) AS available
                FROM
                    menu m
                ORDER BY
                    nama_menu
                SQL,
        );
    }

    public function listing(array $user, array $filters): array
    {
        $where = ['1=1'];
        $parameters = [];
        if (!$user['is_owner']) {
            $where[] = 'p.id_pengguna=?';
            $parameters[] = $user['id_pengguna'];
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(CAST(p.id_pesanan AS TEXT) ILIKE ? OR u.nama ILIKE ?)';
            $parameters[] = '%' . $filters['q'] . '%';
            $parameters[] = '%' . $filters['q'] . '%';
        }
        if (in_array($filters['status'] ?? '', ['DRAFT', 'PAID', 'CANCELED'], true)) {
            $where[] = 'p.status_pesanan=?';
            $parameters[] = $filters['status'];
        }
        if (in_array($filters['method'] ?? '', ['CASH', 'QRIS'], true)) {
            $where[] = 'py.metode_pembayaran=?';
            $parameters[] = $filters['method'];
        }
        if (($filters['from'] ?? '') !== '') {
            $where[] = 'p.tanggal_waktu>=?::date';
            $parameters[] = Input::date($filters['from']);
        }
        if (($filters['to'] ?? '') !== '') {
            $where[] = "p.tanggal_waktu<(?::date+INTERVAL '1 day')";
            $parameters[] = Input::date($filters['to']);
        }
        if ($user['is_owner'] && ctype_digit((string) ($filters['cashier'] ?? ''))) {
            $where[] = 'p.id_pengguna=?';
            $parameters[] = (int) $filters['cashier'];
        }
        $baseQuery =
            ' FROM pesanan p JOIN pengguna u USING(id_pengguna) LEFT JOIN pembayaran py USING(id_pesanan) WHERE ' .
            implode(' AND ', $where);
        $total = (int) $this->value('SELECT COUNT(*)' . $baseQuery, $parameters);
        $page = max(1, min((int) ($filters['page'] ?? 1), max(1, (int) ceil($total / self::PAGE_SIZE))));
        $sortDirection = ($filters['sort'] ?? '') === 'oldest' ? 'ASC' : 'DESC';
        $rows = $this->all(
            <<<'SQL'
                SELECT
                    p.*,
                    u.nama,
                    py.metode_pembayaran,
                    (
                        SELECT
                            COALESCE(SUM(jumlah * harga_satuan), 0)
                        FROM
                            detail_pesanan d
                        WHERE
                            d.id_pesanan = p.id_pesanan
                    ) AS total
                SQL.
                $baseQuery .
                " ORDER BY p.id_pesanan $sortDirection LIMIT 12 OFFSET ?",
            [...$parameters, ($page - 1) * self::PAGE_SIZE],
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page];
    }
}
