<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\DefaultAccountsRepository;
use App\Support\Db;
use App\Support\HttpException;

final class DefaultAccountsService
{
    public function initializeIfEnabled(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $repository = new DefaultAccountsRepository();
        try {
            // Normal requests only read the marker. No credential validation or hashing after setup.
            if ($repository->isInitialized()) {
                return;
            }
            $this->applyConfiguration($repository, false);
        } catch (\PDOException) {
            throw new HttpException(
                503,
                'Inisialisasi akun demo gagal. Periksa import SQL, koneksi dan izin tabel pada database demo.',
            );
        }
    }

    /** Called only by the explicit, confirmation-protected local CLI command. */
    public function reinitialize(): void
    {
        if (!$this->isEnabled()) {
            throw new HttpException(
                403,
                'Inisialisasi akun default hanya diizinkan saat APP_ENV=local dan demo aktif.',
            );
        }

        try {
            $this->applyConfiguration(new DefaultAccountsRepository(), true);
        } catch (\PDOException) {
            throw new HttpException(503, 'Inisialisasi ulang gagal. Periksa koneksi dan izin database demo.');
        }
    }

    private function isEnabled(): bool
    {
        return env('APP_ENV') === 'local' &&
            filter_var(env('DEMO_ACCOUNTS_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    private function applyConfiguration(DefaultAccountsRepository $repository, bool $force): void
    {
        $accounts = $this->readConfiguration();

        Db::transaction(function () use ($repository, $accounts, $force): void {
            // A waiter must see the previous initializer's committed marker after acquiring the lock.
            $repository->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $repository->lockInitialization();
            $alreadyInitialized = $repository->isInitialized();
            if ($alreadyInitialized && !$force) {
                return;
            }

            $owner = $accounts['owner'];
            $cashier = $accounts['cashier'];
            $users = $repository->lockUsers($owner['username'], $cashier['username']);
            foreach ($users as $user) {
                if (!$user['status_aktif']) {
                    throw new HttpException(
                        409,
                        'Akun default yang dipilih nonaktif. Pilih username demo lain.',
                    );
                }
            }
            if ($users[$cashier['username']]['is_owner'] ?? false) {
                throw new HttpException(
                    409,
                    'Username kasir default sudah menjadi owner. Pilih username kasir lain.',
                );
            }

            $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
            $ownerId = $repository->savePassword(
                $users[$owner['username']] ?? null,
                $owner['username'],
                'Owner Demo',
                password_hash($owner['password'], $algorithm),
            );
            $cashierId = $repository->savePassword(
                $users[$cashier['username']] ?? null,
                $cashier['username'],
                'Kasir Demo',
                password_hash($cashier['password'], $algorithm),
            );
            $repository->assignRoles($ownerId, $cashierId);
            $repository->recordInitialization(
                $ownerId,
                [
                    'owner_id' => $ownerId,
                    'cashier_id' => $cashierId,
                    'owner_username' => $owner['username'],
                    'cashier_username' => $cashier['username'],
                ],
                $alreadyInitialized,
            );
        });
    }

    /** Secrets are used only in memory for password_hash; never passed to audit or error output. */
    private function readConfiguration(): array
    {
        $accounts = [];
        foreach (['owner' => 'OWNER', 'cashier' => 'CASHIER'] as $role => $prefix) {
            $username = trim(env('DEFAULT_' . $prefix . '_USERNAME'));
            $password = env('DEFAULT_' . $prefix . '_PASSWORD');
            if ($username === '' || mb_strlen($username) > 50) {
                throw new HttpException(
                    503,
                    'Lengkapi username akun default pada .env, maksimal 50 karakter.',
                );
            }
            if (
                $password !== trim($password) ||
                mb_strlen($password) < 12 ||
                mb_strlen($password) > 128 ||
                str_contains($password, "\0") ||
                (!defined('PASSWORD_ARGON2ID') && strlen($password) > 72)
            ) {
                throw new HttpException(
                    503,
                    'Password akun default wajib 12–128 karakter tanpa spasi awal/akhir; Bcrypt maksimal 72 byte.',
                );
            }
            $accounts[$role] = ['username' => $username, 'password' => $password];
        }
        if (
            mb_strtolower($accounts['owner']['username']) === mb_strtolower($accounts['cashier']['username'])
        ) {
            throw new HttpException(503, 'Username owner dan kasir default harus berbeda.');
        }

        return $accounts;
    }
}
