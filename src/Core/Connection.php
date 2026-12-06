<?php

declare(strict_types=1);

namespace Naf\Database\Core;

use Naf\Database\Exceptions\DatabaseException;
use PDO;
use PDOStatement;
use Throwable;

final readonly class Connection
{
    public function __construct(public PDO $pdo)
    {
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        if (!$statement || !$statement->execute($params)) {
            throw new DatabaseException('Could not execute the prepared statement.');
        }

        return $statement;
    }

    public function row(string $sql, array $params = []): ?array
    {
        return $this->query($sql, $params)->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function rows(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->query($sql, $params)->fetch(PDO::FETCH_NUM);

        return $row[0] ?? null;
    }

    /** Own one transaction. A failed nested begin must leave the caller's transaction alone. */
    public function transaction(callable $work): mixed
    {
        if (!$this->pdo->beginTransaction()) {
            throw new DatabaseException('Could not start the transaction.');
        }

        try {
            $result = $work();
            if (!$this->pdo->commit()) {
                throw new DatabaseException('Could not commit the transaction.');
            }

            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
