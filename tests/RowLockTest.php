<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database\Tests;

use Componenta\Cycle\Database\RowLock;
use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RowLockTest extends TestCase
{
    public function testReacquisitionUpdatesTheSamePrefixedRowOnTheWriterUntilCallerRollback(): void
    {
        $writer = self::database();
        $reader = self::database();
        $writer->execute('CREATE TABLE app_locks (id INTEGER PRIMARY KEY, lock_version INTEGER NOT NULL)');
        $database = new Database('split', 'app_', $writer->getDriver(), $reader->getDriver());

        $database->begin();
        try {
            RowLock::acquire($database, 'locks', ['id' => 7], 'Lock failed.');
            RowLock::acquire($database, 'locks', ['id' => 7], 'Lock failed.');

            self::assertSame(2, (int) $writer->select('lock_version')->from('app_locks')->where('id', 7)->run()->fetchColumn());
        } finally {
            $database->rollback();
        }

        self::assertSame(0, $writer->select()->from('app_locks')->count());
    }

    public function testCompositeKeyTargetsOneRowAndInitialValuesOnlyApplyOnInsert(): void
    {
        $database = self::database();
        $database->execute(
            'CREATE TABLE budgets (subject TEXT, purpose TEXT, failures INTEGER NOT NULL, '
            . 'lock_version INTEGER NOT NULL, PRIMARY KEY (subject, purpose))',
        );
        $database->transaction(static function () use ($database): void {
            $key = ['subject' => 'a', 'purpose' => 'first'];
            RowLock::acquire($database, 'budgets', $key, 'Lock failed.', ['failures' => 3]);
            RowLock::acquire($database, 'budgets', ['subject' => 'a', 'purpose' => 'second'], 'Lock failed.', ['failures' => 1]);
            RowLock::acquire($database, 'budgets', ['subject' => 'b', 'purpose' => 'first'], 'Lock failed.', ['failures' => 2]);
            RowLock::acquire($database, 'budgets', $key, 'Lock failed.', ['failures' => 0]);
        });

        self::assertSame([
            ['subject' => 'a', 'purpose' => 'first', 'failures' => 3, 'lock_version' => 2],
            ['subject' => 'a', 'purpose' => 'second', 'failures' => 1, 'lock_version' => 1],
            ['subject' => 'b', 'purpose' => 'first', 'failures' => 2, 'lock_version' => 1],
        ], $database->select()->from('budgets')->orderBy('subject')->orderBy('purpose')->fetchAll());
    }

    #[TestWith([[], []])]
    #[TestWith([['id' => 1], ['id' => 2]])]
    #[TestWith([['id' => 1], ['ID' => 2]])]
    #[TestWith([['id' => 1, 'lock_version' => 2], []])]
    #[TestWith([['id' => 1], ['lock_version' => null]])]
    #[TestWith([['id' => null], []])]
    #[TestWith([['' => 1], []])]
    #[TestWith([[1], []])]
    public function testInvalidKeysAndColumnCollisionsAreRejectedBeforeWriting(array $key, array $onInsert): void
    {
        $database = self::database();
        $database->execute('CREATE TABLE locks (id INTEGER PRIMARY KEY, lock_version INTEGER NOT NULL)');
        $database->begin();
        try {
            $this->expectException(\InvalidArgumentException::class);
            RowLock::acquire($database, 'locks', $key, 'Lock failed.', $onInsert);
        } finally {
            self::assertSame(0, $database->select()->from('locks')->count());
            $database->rollback();
        }
    }

    public function testTheCallerMustOpenTheTransactionBeforeAnyWrite(): void
    {
        $database = self::database();
        $database->execute('CREATE TABLE locks (id INTEGER PRIMARY KEY, lock_version INTEGER NOT NULL)');

        try {
            $this->expectException(\LogicException::class);
            RowLock::acquire($database, 'locks', ['id' => 1], 'Lock failed.');
        } finally {
            self::assertSame(0, $database->select()->from('locks')->count());
        }
    }

    public function testAnIgnoredUpdateUsesTheCallersFailureMessageAndRollsBackTheInsert(): void
    {
        $database = self::database();
        $database->execute('CREATE TABLE locks (id INTEGER PRIMARY KEY, lock_version INTEGER NOT NULL)');
        $database->execute('CREATE TRIGGER skip_lock BEFORE UPDATE ON locks BEGIN SELECT RAISE(IGNORE); END');

        try {
            $database->transaction(static function () use ($database): void {
                RowLock::acquire($database, 'locks', ['id' => 7], 'Could not acquire the subject lock.');
            });
            self::fail('An ignored update must not acquire the lock.');
        } catch (\RuntimeException $error) {
            self::assertSame('Could not acquire the subject lock.', $error->getMessage());
        }

        self::assertSame(0, $database->select()->from('locks')->count());
    }

    private static function database(): DatabaseInterface
    {
        return (new DatabaseManager(new DatabaseConfig([
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => new SQLiteDriverConfig()],
        ])))->database('default');
    }
}
