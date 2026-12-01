<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\Security;
use App\Repositories\Repository;
use App\Support\Db;
use App\Support\HttpException;
use App\Validation\Input;

final class MasterService
{
    public const MAP = [
        'menu' => [
            'table' => 'menu',
            'pk' => 'id_menu',
            'title' => 'Menu minuman',
            'singular' => 'menu',
            'fields' => [
                'nama_menu' => ['Nama menu', 'text', 100],
                'harga' => ['Harga jual (Rp)', 'money'],
                'status_menu' => ['Status', 'select', ['AKTIF', 'NONAKTIF']],
            ],
        ],
        'bahan' => [
            'table' => 'bahan_baku',
            'pk' => 'id_bahan',
            'title' => 'Bahan baku',
            'singular' => 'bahan',
            'fields' => [
                'nama_bahan' => ['Nama bahan', 'text', 100],
                'satuan' => ['Satuan', 'select', ['gram', 'ml', 'pcs']],
                'stok_minimum' => ['Stok minimum', 'stock'],
            ],
        ],
        'pengeluaran' => [
            'table' => 'pengeluaran_operasional',
            'pk' => 'id_pengeluaran',
            'title' => 'Pengeluaran operasional',
            'singular' => 'pengeluaran',
            'fields' => [
                'jenis_pengeluaran' => ['Jenis pengeluaran', 'text', 60],
                'nominal' => ['Nominal (Rp)', 'money'],
                'tanggal_waktu' => ['Tanggal & waktu', 'datetime-local'],
                'keterangan' => ['Keterangan', 'optional', 1000],
            ],
        ],
        'karyawan' => [
            'table' => 'karyawan',
            'pk' => 'id_karyawan',
            'title' => 'Karyawan',
            'singular' => 'karyawan',
            'fields' => [
                'nama_karyawan' => ['Nama karyawan', 'text', 100],
                'jabatan' => ['Jabatan', 'text', 60],
                'status_karyawan' => ['Status', 'select', ['AKTIF', 'NONAKTIF']],
            ],
        ],
        'gaji' => [
            'table' => 'gaji',
            'pk' => 'id_karyawan',
            'title' => 'Gaji karyawan',
            'singular' => 'gaji',
            'fields' => [
                'id_karyawan' => ['Karyawan', 'employee'],
                'periode' => ['Periode (tanggal 1)', 'date'],
                'nominal_gaji' => ['Nominal gaji (Rp)', 'money'],
                'tanggal_pembayaran' => ['Tanggal pembayaran', 'nullable-date'],
            ],
        ],
    ];

    public function save(array $user, string $module, array $data, ?int $id): void
    {
        Security::owner($user);
        $moduleConfig = self::MAP[$module] ?? throw new HttpException(404, 'Modul tidak ditemukan.');
        Db::transaction(function () use ($user, $module, $data, $id, $moduleConfig) {
            $repository = new Repository();
            $values = $this->validateFields($moduleConfig, $data);
            if ($module === 'gaji' && substr($values['periode'], 8) !== '01') {
                throw new HttpException(422, 'Periode gaji harus tanggal pertama bulan.');
            }
            $where = $moduleConfig['pk'] . '=?';
            $params = [$id];
            if ($module === 'gaji') {
                $where .= ' AND periode=?';
                $params[] = Input::date($data['original_period'] ?? ($data['periode'] ?? ''));
            }
            $existingRecord = $id
                ? $repository->one(
                    'SELECT * FROM ' . $moduleConfig['table'] . ' WHERE ' . $where . ' FOR UPDATE',
                    $params,
                )
                : [];
            if ($id && !$existingRecord) {
                throw new HttpException(404, 'Data tidak ditemukan.');
            }
            if (
                $module === 'gaji' &&
                $id &&
                ((int) $values['id_karyawan'] !== $id || $values['periode'] !== $existingRecord['periode'])
            ) {
                throw new HttpException(422, 'Kunci gaji tidak dapat diubah; buat entri periode lain.');
            }
            if (
                $module === 'bahan' &&
                $existingRecord &&
                $existingRecord['satuan'] !== $values['satuan'] &&
                (int) $repository->value(
                    <<<'SQL'
                        SELECT
                            (
                                SELECT
                                    COUNT(*)
                                FROM
                                    detail_bahan_menu
                                WHERE
                                    id_bahan = ?
                            ) + (
                                SELECT
                                    COUNT(*)
                                FROM
                                    stok_mutasi
                                WHERE
                                    id_bahan = ?
                            )
                        SQL,
                    [$id, $id],
                ) > 0
            ) {
                throw new HttpException(409, 'Satuan bahan yang memiliki resep/mutasi tidak dapat diubah.');
            }
            if ($module === 'pengeluaran' && !$id) {
                $values['id_owner'] = $user['id_pengguna'];
            }
            if ($id) {
                $assignments = implode(
                    ',',
                    array_map(static fn ($field) => $field . '=?', array_keys($values)),
                );
                $repository->query(
                    'UPDATE ' . $moduleConfig['table'] . ' SET ' . $assignments . ' WHERE ' . $where,
                    [...array_values($values), ...$params],
                );
            } else {
                $columns = implode(',', array_keys($values));
                $placeholders = implode(',', array_fill(0, count($values), '?'));
                $id = (int) $repository->value(
                    'INSERT INTO ' .
                        $moduleConfig['table'] .
                        " ($columns) VALUES ($placeholders) RETURNING " .
                        $moduleConfig['pk'],
                    array_values($values),
                );
            }
            $repository->audit(
                (int) $user['id_pengguna'],
                $moduleConfig['table'],
                $module === 'gaji' ? $id . ':' . $values['periode'] : $id,
                $existingRecord ? 'UPDATE' : 'CREATE',
                $existingRecord ?: [],
                $values,
            );
        });
    }

    private function datetime(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
            throw new HttpException(422, 'Tanggal dan waktu tidak valid.');
        }
        return $date->format('Y-m-d H:i:s');
    }

    public function delete(array $user, string $module, int $id, array $data): string
    {
        Security::owner($user);
        return Db::transaction(function () use ($user, $module, $id, $data) {
            $moduleConfig = self::MAP[$module];
            $repository = new Repository();
            $where = $moduleConfig['pk'] . '=?';
            $parameters = [$id];
            if ($module === 'gaji') {
                $where .= ' AND periode=?';
                $parameters[] = Input::date($data['periode'] ?? '');
            }
            $existingRecord = $repository->one(
                'SELECT * FROM ' . $moduleConfig['table'] . ' WHERE ' . $where . ' FOR UPDATE',
                $parameters,
            );
            if (!$existingRecord) {
                throw new HttpException(404, 'Data tidak ditemukan.');
            }
            $action = 'DELETE';
            $message = 'Data berhasil dihapus.';
            if (
                $module === 'menu' &&
                (int) $repository->value('SELECT COUNT(*) FROM detail_pesanan WHERE id_menu=?', [$id]) > 0
            ) {
                $repository->query("UPDATE menu SET status_menu='NONAKTIF' WHERE id_menu=?", [$id]);
                $action = 'ARCHIVE';
                $message = 'Menu memiliki riwayat pesanan dan telah dinonaktifkan.';
            } elseif (
                $module === 'karyawan' &&
                (int) $repository->value('SELECT COUNT(*) FROM gaji WHERE id_karyawan=?', [$id]) > 0
            ) {
                $repository->query("UPDATE karyawan SET status_karyawan='NONAKTIF' WHERE id_karyawan=?", [
                    $id,
                ]);
                $action = 'ARCHIVE';
                $message = 'Karyawan memiliki riwayat gaji dan telah dinonaktifkan.';
            } elseif (
                $module === 'bahan' &&
                (int) $repository->value(
                    <<<'SQL'
                        SELECT
                            (
                                SELECT
                                    COUNT(*)
                                FROM
                                    detail_bahan_menu
                                WHERE
                                    id_bahan = ?
                            ) + (
                                SELECT
                                    COUNT(*)
                                FROM
                                    stok_mutasi
                                WHERE
                                    id_bahan = ?
                            )
                        SQL,
                    [$id, $id],
                ) > 0
            ) {
                throw new HttpException(
                    409,
                    'Bahan digunakan resep atau ledger; penghapusan diblokir agar riwayat tetap utuh.',
                );
            } else {
                $repository->query('DELETE FROM ' . $moduleConfig['table'] . ' WHERE ' . $where, $parameters);
            }
            $repository->audit(
                (int) $user['id_pengguna'],
                $moduleConfig['table'],
                $module === 'gaji' ? $id . ':' . $parameters[1] : $id,
                $action,
                $existingRecord,
                [],
            );
            return $message;
        });
    }

    private function validateFields(array $moduleConfig, array $data): array
    {
        $values = [];
        foreach ($moduleConfig['fields'] as $key => [$label, $type]) {
            $value = $data[$key] ?? '';
            try {
                $values[$key] = match ($type) {
                    'text' => Input::text($value, $label, $moduleConfig['fields'][$key][2]),
                    'optional' => trim((string) $value) === ''
                        ? null
                        : Input::text($value, $label, $moduleConfig['fields'][$key][2]),
                    'money' => Input::money($value),
                    'stock' => Input::decimal(Input::units($value, 3, false), 3),
                    'select' => Input::enum($value, $moduleConfig['fields'][$key][2], $label),
                    'date' => Input::date($value),
                    'nullable-date' => $value === '' ? null : Input::date($value),
                    'employee' => Input::integer($value, $label, 1, 2147483647),
                    'datetime-local' => $this->datetime((string) $value),
                    default => throw new HttpException(422, 'Jenis input tidak dikenali.'),
                };
            } catch (HttpException $error) {
                throw new HttpException($error->status, $error->getMessage(), [
                    $key => $error->getMessage(),
                ]);
            }
        }
        return $values;
    }
}
