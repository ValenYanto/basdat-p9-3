<?php

declare(strict_types=1);

namespace App\Repositories;

final class DefaultAccountsRepository extends Repository
{
    private const ENTITY = 'default_accounts';
    private const INSTALLATION = 'installation_v1';

    public function isInitialized(): bool
    {
        return (bool) $this->value(
            <<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM audit_log
                WHERE entity=? AND entity_id=? AND action='INITIALIZE'
            )
            SQL
            ,
            [self::ENTITY, self::INSTALLATION],
        );
    }

    public function lockInitialization(): void
    {
        // Transaction-scoped and database-local. All instances use the same schema-specific key.
        $this->query('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [
            'teh-sari:default-accounts:v1:' . env('DB_SCHEMA', 'teh_sari'),
        ]);
    }

    /** Existing rows are locked in primary-key order, including during explicit reinitialization. */
    public function lockUsers(string $ownerUsername, string $cashierUsername): array
    {
        $users = $this->all(
            <<<'SQL'
            SELECT u.id_pengguna,u.username,u.status_aktif,
                   EXISTS(SELECT 1 FROM owner o WHERE o.id_pengguna=u.id_pengguna) AS is_owner
            FROM pengguna u
            WHERE u.username IN (?,?)
            ORDER BY u.id_pengguna
            FOR UPDATE OF u
            SQL
            ,
            [$ownerUsername, $cashierUsername],
        );

        return array_column($users, null, 'username');
    }

    public function savePassword(?array $user, string $username, string $name, string $hash): int
    {
        if ($user !== null) {
            $this->query('UPDATE pengguna SET password_hash=? WHERE id_pengguna=?', [
                $hash,
                $user['id_pengguna'],
            ]);
            return (int) $user['id_pengguna'];
        }

        return (int) $this->value(
            'INSERT INTO pengguna(nama,username,password_hash,status_aktif) VALUES (?,?,?,TRUE) RETURNING id_pengguna',
            [$name, $username, $hash],
        );
    }

    public function assignRoles(int $ownerId, int $cashierId): void
    {
        $this->query('INSERT INTO owner(id_pengguna) VALUES (?) ON CONFLICT DO NOTHING', [$ownerId]);
        $this->query('INSERT INTO kasir(id_pengguna) VALUES (?) ON CONFLICT DO NOTHING', [$ownerId]);
        $this->query('INSERT INTO kasir(id_pengguna) VALUES (?) ON CONFLICT DO NOTHING', [$cashierId]);
    }

    public function recordInitialization(int $ownerId, array $accounts, bool $alreadyInitialized): void
    {
        // The first INITIALIZE row is the durable marker; later reinitializations never remove it.
        $this->audit(
            $ownerId,
            self::ENTITY,
            self::INSTALLATION,
            $alreadyInitialized ? 'REINITIALIZE' : 'INITIALIZE',
            [],
            $accounts,
        );
    }
}
