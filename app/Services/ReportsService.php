<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Repository;
use App\Validation\Input;
use App\Support\HttpException;

final class ReportsService
{
    public function range(array $filters): array
    {
        $days = in_array((int) ($filters['days'] ?? 1), [1, 7, 30], true) ? (int) ($filters['days'] ?? 1) : 1;
        $from = Input::date($filters['from'] ?? date('Y-m-d', strtotime('-' . ($days - 1) . ' days')));
        $to = Input::date($filters['to'] ?? date('Y-m-d'));
        if ($from > $to || strtotime($to) - strtotime($from) > 366 * 86400) {
            throw new HttpException(422, 'Rentang tanggal harus berurutan, maksimal 366 hari.');
        }
        return [$from, $to];
    }

    public function get(array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $repository = new Repository();
        $dateParameters = [$from, $to];
        $paidCondition = <<<'SQL'
            p.status_pesanan='PAID'
            AND py.waktu_pembayaran>=?::date
            AND py.waktu_pembayaran<(?::date+INTERVAL '1 day')
            SQL;
        $paymentJoin = ' FROM pembayaran py JOIN pesanan p USING(id_pesanan) ';
        $summary = $repository->one(
            <<<SQL
                SELECT COUNT(*) AS orders, COALESCE(SUM(py.nominal),0) AS sales
                {$paymentJoin}
                WHERE {$paidCondition}
                SQL,
            $dateParameters,
        );
        $summary['items'] = $repository->value(
            <<<SQL
                SELECT COALESCE(SUM(d.jumlah),0)
                {$paymentJoin}
                JOIN detail_pesanan d USING(id_pesanan)
                WHERE {$paidCondition}
                SQL,
            $dateParameters,
        );
        $expenses = $repository->value(
            <<<'SQL'
                SELECT
                    COALESCE(SUM(nominal), 0)
                FROM
                    pengeluaran_operasional
                WHERE
                    tanggal_waktu >= ?::date
                    AND tanggal_waktu < (?::date + INTERVAL '1 day')
                SQL,
            $dateParameters,
        );
        $salary = $repository->value(
            <<<'SQL'
                SELECT
                    COALESCE(SUM(nominal_gaji), 0)
                FROM
                    gaji
                WHERE
                    periode >= date_trunc('month', ?::date)::date
                    AND periode <= ?::date
                SQL,
            $dateParameters,
        );
        $chart = $repository->all(
            <<<SQL
                SELECT s.day::date AS day, COALESCE(a.sales,0) AS sales
                FROM generate_series(?::date,?::date,INTERVAL '1 day') s(day)
                LEFT JOIN (
                    SELECT py.waktu_pembayaran::date AS day, SUM(py.nominal) AS sales
                    {$paymentJoin}
                    WHERE {$paidCondition}
                    GROUP BY py.waktu_pembayaran::date
                ) a ON a.day=s.day::date
                ORDER BY s.day
                SQL,
            [...$dateParameters, ...$dateParameters],
        );
        $top = $repository->all(
            <<<SQL
                SELECT m.nama_menu, SUM(d.jumlah) AS units, SUM(d.jumlah*d.harga_satuan) AS amount
                {$paymentJoin}
                JOIN detail_pesanan d USING(id_pesanan)
                JOIN menu m USING(id_menu)
                WHERE {$paidCondition}
                GROUP BY m.id_menu,m.nama_menu
                ORDER BY units DESC,m.nama_menu
                LIMIT 8
                SQL,
            $dateParameters,
        );
        $methods = $repository->all(
            <<<SQL
                SELECT py.metode_pembayaran, COUNT(*) AS orders, SUM(py.nominal) AS amount
                {$paymentJoin}
                WHERE {$paidCondition}
                GROUP BY py.metode_pembayaran
                ORDER BY 1
                SQL,
            $dateParameters,
        );
        $cashiers = $repository->all(
            <<<SQL
                SELECT u.nama, COUNT(*) AS orders, SUM(py.nominal) AS amount
                {$paymentJoin}
                JOIN pengguna u ON u.id_pengguna=p.id_pengguna
                WHERE {$paidCondition}
                GROUP BY u.id_pengguna,u.nama
                ORDER BY orders DESC
                SQL,
            $dateParameters,
        );
        $usage = $repository->all(
            <<<SQL
                SELECT b.nama_bahan,b.satuan, SUM(d.jumlah*r.jumlah_bahan) AS quantity
                {$paymentJoin}
                JOIN detail_pesanan d USING(id_pesanan)
                JOIN detail_bahan_menu r USING(id_menu)
                JOIN bahan_baku b USING(id_bahan)
                WHERE {$paidCondition}
                GROUP BY b.id_bahan,b.nama_bahan,b.satuan
                ORDER BY b.nama_bahan
                SQL,
            $dateParameters,
        );
        $low = $repository->all('SELECT * FROM bahan_baku WHERE stok<=stok_minimum ORDER BY stok,nama_bahan');
        $recent = $repository->all(
            <<<SQL
                SELECT p.id_pesanan,u.nama,py.nominal,py.metode_pembayaran,py.waktu_pembayaran
                {$paymentJoin}
                JOIN pengguna u ON u.id_pengguna=p.id_pengguna
                WHERE {$paidCondition}
                ORDER BY py.waktu_pembayaran DESC
                LIMIT 6
                SQL,
            $dateParameters,
        );
        return [
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
            'expenses' => $expenses,
            'salary' => $salary,
            'chart' => $chart,
            'top' => $top,
            'methods' => $methods,
            'cashiers' => $cashiers,
            'usage' => $usage,
            'low' => $low,
            'recent' => $recent,
        ];
    }

    public function export(array $filters): void
    {
        [$from, $to] = $this->range($filters);
        $repository = new Repository();
        $rows = $repository->all(
            <<<'SQL'
                SELECT
                    p.id_pesanan,
                    py.waktu_pembayaran,
                    u.nama,
                    py.metode_pembayaran,
                    py.nominal
                FROM
                    pesanan p
                    JOIN pembayaran py USING (id_pesanan)
                    JOIN pengguna u ON u.id_pengguna = p.id_pengguna
                WHERE
                    p.status_pesanan = 'PAID'
                    AND py.waktu_pembayaran >= ?::date
                    AND py.waktu_pembayaran < (?::date + INTERVAL '1 day')
                ORDER BY
                    py.waktu_pembayaran
                SQL,
            [$from, $to],
        );
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="teh-sari-' . $from . '-' . $to . '.csv"');
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Pesanan', 'Waktu WIB', 'Kasir', 'Metode', 'Nominal'], ',', '"', '');
        foreach ($rows as $row) {
            $safe = array_map(
                static fn ($value) => preg_match('/^[\s]*[=+@\-]/u', (string) $value) ? "'" . $value : $value,
                array_values($row),
            );
            fputcsv($output, $safe, ',', '"', '');
        }
        fclose($output);
    }
}
