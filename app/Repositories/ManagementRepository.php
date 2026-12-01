<?php

declare(strict_types=1);

namespace App\Repositories;

final class ManagementRepository extends Repository
{
    private const PAGE_SIZE = 12;

    /** $moduleConfig must come from the trusted MasterService::MAP allowlist. */
    public function findMasterRecord(array $moduleConfig, int $id, ?string $period): ?array
    {
        $where = $moduleConfig['pk'] . '=?';
        $parameters = [$id];
        if ($period !== null) {
            $where .= ' AND periode=?';
            $parameters[] = $period;
        }

        return $this->one('SELECT * FROM ' . $moduleConfig['table'] . ' WHERE ' . $where, $parameters);
    }

    /** @return array{rows: array, total: int, page: int} */
    public function masterListing(
        array $moduleConfig,
        string $search,
        int $requestedPage,
        bool $salary,
    ): array {
        $searchColumn = $salary ? 'periode' : array_key_first($moduleConfig['fields']);
        $where = 'CAST(' . $searchColumn . ' AS TEXT) ILIKE ?';
        $parameters = ['%' . $search . '%'];
        $total = (int) $this->value(
            'SELECT COUNT(*) FROM ' . $moduleConfig['table'] . ' WHERE ' . $where,
            $parameters,
        );
        $page = max(1, min($requestedPage, max(1, (int) ceil($total / self::PAGE_SIZE))));
        $orderBy = $moduleConfig['pk'] . ' DESC' . ($salary ? ',periode DESC' : '');
        $rows = $this->all(
            'SELECT * FROM ' .
                $moduleConfig['table'] .
                ' WHERE ' .
                $where .
                ' ORDER BY ' .
                $orderBy .
                ' LIMIT 12 OFFSET ?',
            [...$parameters, ($page - 1) * self::PAGE_SIZE],
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page];
    }

    public function menuHasHistory(int $id): bool
    {
        return (bool) $this->value('SELECT EXISTS(SELECT 1 FROM detail_pesanan WHERE id_menu=?)', [$id]);
    }

    public function employeeHasSalary(int $id): bool
    {
        return (bool) $this->value('SELECT EXISTS(SELECT 1 FROM gaji WHERE id_karyawan=?)', [$id]);
    }

    public function employees(): array
    {
        return $this->all('SELECT id_karyawan,nama_karyawan FROM karyawan ORDER BY nama_karyawan');
    }

    public function ingredient(int $id): ?array
    {
        return $this->one('SELECT * FROM bahan_baku WHERE id_bahan=?', [$id]);
    }

    public function stockMovements(): array
    {
        return $this->all(
            <<<'SQL'
                SELECT s.*,b.nama_bahan,b.satuan,u.nama
                FROM stok_mutasi s
                JOIN bahan_baku b USING(id_bahan)
                JOIN pengguna u USING(id_pengguna)
                ORDER BY id_mutasi DESC
                LIMIT 30
                SQL,
        );
    }

    public function expenseTotal(string $from, string $to): mixed
    {
        return $this->value(
            <<<'SQL'
                SELECT COALESCE(SUM(nominal),0)
                FROM pengeluaran_operasional
                WHERE tanggal_waktu>=?::date
                  AND tanggal_waktu<(?::date+INTERVAL '1 day')
                SQL,
            [$from, $to],
        );
    }

    public function recipeMenus(): array
    {
        return $this->all('SELECT * FROM menu ORDER BY nama_menu');
    }

    public function recipeDetails(int $id): array
    {
        return $this->all('SELECT * FROM detail_bahan_menu WHERE id_menu=? ORDER BY id_bahan', [$id]);
    }

    public function ingredients(): array
    {
        return $this->all('SELECT * FROM bahan_baku ORDER BY nama_bahan');
    }

    public function users(): array
    {
        return $this->all(
            <<<'SQL'
                SELECT u.id_pengguna,u.nama,u.username,u.status_aktif,
                       EXISTS(SELECT 1 FROM owner o WHERE o.id_pengguna=u.id_pengguna) AS is_owner,
                       EXISTS(SELECT 1 FROM kasir k WHERE k.id_pengguna=u.id_pengguna) AS is_kasir
                FROM pengguna u
                ORDER BY id_pengguna
                SQL,
        );
    }
}
