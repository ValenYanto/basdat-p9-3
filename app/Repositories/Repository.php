<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Db;

class Repository
{
    public function query(string $sql, array $params = []): \PDOStatement
    {
        $statement = Db::connection()->prepare($sql);
        foreach ($params as $parameterKey => $parameterValue) {
            $statement->bindValue(
                is_int($parameterKey) ? $parameterKey + 1 : ':' . $parameterKey,
                $parameterValue,
                $this->parameterType($parameterValue)
            );
        }
        $statement->execute();
        return $statement;
    }

    public function all(string $sql, array $parameters = []): array
    {
        return $this->query($sql, $parameters)->fetchAll();
    }

    public function one(string $sql, array $parameters = []): ?array
    {
        return $this->query($sql, $parameters)->fetch() ?: null;
    }

    public function value(string $sql, array $parameters = []): mixed
    {
        return $this->query($sql, $parameters)->fetchColumn();
    }

    public function audit(
        int $actor,
        string $entity,
        string|int $entityId,
        string $action,
        array $before = [],
        array $after = [],
    ): void {
        foreach (['password', 'password_hash', '_csrf', 'create_key'] as $key) {
            unset($before[$key], $after[$key]);
        }
        $this->query(
            <<<'SQL'
                INSERT INTO
                    audit_log (id_pengguna, entity, entity_id, action, before_data, after_data)
                VALUES
                    (?, ?, ?, ?, ?::jsonb, ?::jsonb)
                SQL,
            [
                $actor,
                $entity,
                (string) $entityId,
                $action,
                json_encode($before, JSON_THROW_ON_ERROR),
                json_encode($after, JSON_THROW_ON_ERROR),
            ],
        );
    }

    private function parameterType(mixed $value): int
    {
        return match (true) {
            is_bool($value) => \PDO::PARAM_BOOL,
            is_int($value) => \PDO::PARAM_INT,
            $value === null => \PDO::PARAM_NULL,
            default => \PDO::PARAM_STR,
        };
    }
}
