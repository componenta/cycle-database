<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database\Tests;

use Componenta\Cycle\Database\WriterSelect;
use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WriterSelectTest extends TestCase
{
    public function testSelectReadsAllColumnsInTheCallersTransactionWithoutLocking(): void
    {
        $database = self::database();
        $database->begin();
        try {
            $database->execute("INSERT INTO app_jobs (id, label) VALUES ('a', 'pending')");
            self::assertSame([], $database->select()->from('jobs')->fetchAll());

            $query = WriterSelect::create($database)->from('jobs');
            self::assertFalse($query->getTokens()['forUpdate']);
            self::assertSame([['id' => 'a', 'label' => 'pending']], $query->fetchAll());
        } finally {
            $database->rollback();
        }

        self::assertSame([], WriterSelect::create($database)->from('jobs')->fetchAll());
    }

    #[TestWith(['label', ['label' => 'ready']])]
    #[TestWith([['label', 'id'], ['label' => 'ready', 'id' => 'b']])]
    public function testSelectPreservesTheRequestedColumnsAndTheirOrder(string|array $columns, array $expected): void
    {
        $database = self::database();
        $database->execute("INSERT INTO app_jobs (id, label) VALUES ('a', 'pending'), ('b', 'ready')");

        $rows = WriterSelect::create($database, $columns)
            ->from('jobs')
            ->where('id', 'b')
            ->fetchAll();

        self::assertSame([$expected], $rows);
    }

    private static function database(): DatabaseInterface
    {
        $manager = new DatabaseManager(new DatabaseConfig([
            'databases' => [
                'primary' => ['connection' => 'primary'],
                'replica' => ['connection' => 'replica'],
            ],
            'connections' => [
                'primary' => new SQLiteDriverConfig(),
                'replica' => new SQLiteDriverConfig(),
            ],
        ]));
        $primary = $manager->database('primary');
        $replica = $manager->database('replica');
        foreach ([$primary, $replica] as $database) {
            $database->execute('CREATE TABLE app_jobs (id TEXT PRIMARY KEY, label TEXT NOT NULL)');
        }

        return new Database('split', 'app_', $primary->getDriver(), $replica->getDriver());
    }
}
