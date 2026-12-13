<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database\Tests;

use Componenta\Cycle\Database\BatchDelete;
use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;
use Cycle\Database\Exception\StatementException;
use Cycle\Database\Query\DeleteQuery;
use Cycle\Database\Query\SelectQuery;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BatchDeleteTest extends TestCase
{
    public function testLimitedBatchUsesThePrefixedPrimaryAndPreservesSelectionOrder(): void
    {
        $primary = self::database();
        $replica = self::database();
        $primary->execute("INSERT INTO app_jobs (id, due) VALUES ('later', 2), ('first', 1), ('live', 3)");
        $database = new Database('split', 'app_', $primary->getDriver(), $replica->getDriver());
        $due = static function (SelectQuery $query): void {
            $query->where('due', '<=', 2)->orderBy('due', 'ASC');
        };

        self::assertSame(1, BatchDelete::byStringId($database, 'jobs', 'id', 1, $due));
        self::assertSame(0, BatchDelete::byStringId(
            $database,
            'jobs',
            'id',
            1,
            static function (SelectQuery $query): void {
                $query->where('id', 'first');
            },
        ));
        self::assertSame(1, BatchDelete::byStringId($database, 'jobs', 'id', 10, $due));
        self::assertSame(0, BatchDelete::byStringId($database, 'jobs', 'id', 10, $due));
    }

    public function testRecheckProtectsSelectedRowsAndCannotExpandTheBatchWithOr(): void
    {
        $database = self::database();
        $database->execute("INSERT INTO app_jobs (id, due) VALUES ('renewed', 1), ('due', 2), ('outside', 3)");

        $deleted = BatchDelete::byStringId(
            $database,
            'app_jobs',
            'id',
            2,
            static function (SelectQuery $query): void {
                $query->where('due', '<=', 2);
            },
            static function (DeleteQuery $query): void {
                $query->where('due', 2)->orWhere('id', 'outside');
            },
        );

        self::assertSame(1, $deleted);
    }

    public function testOnlyStringIdentifiersAreDeletedIncludingZeroAsAString(): void
    {
        $database = self::database();
        $database->execute("INSERT INTO app_jobs (id, due) VALUES (10, 1), ('0', 1), (NULL, 1)");
        $due = static function (SelectQuery $query): void {
            $query->where('due', 1);
        };

        self::assertSame(1, BatchDelete::byStringId($database, 'app_jobs', 'id', 3, $due));
        self::assertSame(0, BatchDelete::byStringId($database, 'app_jobs', 'id', 3, $due));
    }

    public function testAnIntegerKeyCannotBeDeletedAsAString(): void
    {
        $database = self::database();
        $database->execute('CREATE TABLE counters (id INTEGER PRIMARY KEY)');
        $database->execute('INSERT INTO counters (id) VALUES (10)');

        self::assertSame(0, BatchDelete::byStringId(
            $database,
            'counters',
            'id',
            1,
            static function (SelectQuery $query): void {
                $query->where('id', 10);
            },
        ));
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function testNonPositiveBatchLimitsAreRejected(int $limit): void
    {
        $database = self::database();
        $this->expectException(\InvalidArgumentException::class);

        BatchDelete::byStringId(
            $database,
            'app_jobs',
            'id',
            $limit,
            static function (SelectQuery $query): void {
                $query->where('due', 1);
            },
        );
    }

    public function testTheCallerCanRollBackTheBatch(): void
    {
        $database = self::database();
        $database->execute("INSERT INTO app_jobs (id, due) VALUES ('first', 1)");
        $due = static function (SelectQuery $query): void {
            $query->where('due', 1);
        };

        $database->begin();
        try {
            self::assertSame(1, BatchDelete::byStringId($database, 'app_jobs', 'id', 1, $due));
            self::assertSame(0, BatchDelete::byStringId($database, 'app_jobs', 'id', 1, $due));
        } finally {
            $database->rollback();
        }

        self::assertSame(1, BatchDelete::byStringId($database, 'app_jobs', 'id', 1, $due));
    }

    public function testOneRejectedRowDoesNotLeaveAPartiallyDeletedBatch(): void
    {
        $database = self::database();
        $database->execute("INSERT INTO app_jobs (id, due) VALUES ('first', 1), ('blocked', 2)");
        $database->execute(<<<'SQL'
            CREATE TRIGGER reject_cleanup BEFORE DELETE ON app_jobs
            WHEN OLD.id = 'blocked' AND OLD.due = 2
            BEGIN SELECT RAISE(ABORT, 'delete aborted'); END
            SQL);
        $due = static function (SelectQuery $query): void {
            $query->where('due', '<=', 2)->orderBy('due', 'ASC');
        };

        try {
            BatchDelete::byStringId($database, 'app_jobs', 'id', 2, $due);
            self::fail('SQLite must reject this batch.');
        } catch (StatementException $exception) {
            self::assertStringContainsString('delete aborted', $exception->getMessage());
        }

        self::assertSame(
            ['first', 'blocked'],
            array_column($database->select('id')->from('app_jobs')->orderBy('due')->run()->fetchAll(), 'id'),
        );
        $database->execute("UPDATE app_jobs SET due = 1 WHERE id = 'blocked'");
        self::assertSame(2, BatchDelete::byStringId($database, 'app_jobs', 'id', 2, $due));
    }

    private static function database(): DatabaseInterface
    {
        $database = (new DatabaseManager(new DatabaseConfig([
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => new SQLiteDriverConfig()],
        ])))->database('default');
        $database->execute('CREATE TABLE app_jobs (id PRIMARY KEY, due INTEGER NOT NULL)');

        return $database;
    }
}
