<?php

declare(strict_types=1);

namespace Tests\Unit;

use Error;
use Naf\Database\Core\Connection;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use function Naf\app;
use function Naf\Database\db;

final class ConnectionTest extends TestCase
{
    public function testPreparedQueriesAndMissingValues(): void
    {
        $db = new Connection(new PDO('sqlite::memory:'));
        $db->query('CREATE TABLE items (name TEXT)');
        $name = "O'Brien";
        self::assertSame(1, $db->query('INSERT INTO items VALUES (:name)', ['name' => $name])->rowCount());
        self::assertSame(['name' => $name], $db->row('SELECT * FROM items WHERE name = ?', [$name]));
        self::assertSame([['name' => $name]], $db->rows('SELECT * FROM items'));
        self::assertNull($db->row('SELECT * FROM items WHERE 0'));
        self::assertSame([], $db->rows('SELECT * FROM items WHERE 0'));
        self::assertNull($db->value('SELECT 1 WHERE 0'));
        self::assertSame(0, $db->value('SELECT 0, 1'));
    }

    public function testCommitRollbackAndNestedFailure(): void
    {
        $db = new Connection(new PDO('sqlite::memory:'));
        $db->query('CREATE TABLE items (id INTEGER)');
        self::assertSame(1, $db->transaction(fn() => $db->query('INSERT INTO items VALUES (1)')->rowCount()));
        $error = new Error('stop');

        try {
            $db->transaction(function () use ($db, $error) {
                $db->query('DELETE FROM items');
                throw $error;
            });
            self::fail('Expected rollback');
        } catch (Error $caught) {
            self::assertSame($error, $caught);
        }
        self::assertSame(1, $db->value('SELECT id FROM items'));
        $db->pdo->beginTransaction();

        try {
            $db->transaction(fn() => null);
            self::fail('Expected nested transaction to fail');
        } catch (PDOException) {
            self::assertTrue($db->pdo->inTransaction());
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHelperUsesInjectedConnection(): void
    {
        $pdo = new PDO('sqlite::memory:');
        app()->container()->set(PDO::class, static fn() => $pdo);
        self::assertSame($pdo, db()->pdo);
    }
}
