<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Fragment;
use Cycle\Database\Query\OnConflict;

final class RowLock
{
    private function __construct() {}

    /**
     * Acquire the row until the calling Cycle transaction ends.
     * The table must have a unique key and an integer lock_version column.
     *
     * @param non-empty-array<non-empty-string, int|string> $key All columns of the unique key.
     * @param array<non-empty-string, mixed> $onInsert Initial values used only for a new row.
     * @throws \RuntimeException If the update did not affect exactly one row.
     */
    public static function acquire(
        DatabaseInterface $database,
        string $table,
        #[\SensitiveParameter] array $key,
        string $failureMessage,
        #[\SensitiveParameter] array $onInsert = [],
    ): void {
        self::validateColumns($key, $onInsert);
        if ($database->getDriver(DatabaseInterface::WRITE)->getTransactionLevel() < 1) {
            throw new \LogicException('A row lock requires an active write transaction.');
        }

        $database->insert($table)
            ->values($key + $onInsert + ['lock_version' => 0])
            ->onConflict(OnConflict::target(array_keys($key))->doNothing())
            ->run();

        $update = $database->update($table);
        foreach ($key as $column => $value) {
            $update->where($column, $value);
        }

        $affected = $update->values(['lock_version' => new Fragment('lock_version + 1')])->run();
        if ($affected !== 1) {
            throw new \RuntimeException($failureMessage);
        }
    }

    /**
     * @param array<array-key, mixed> $key
     * @param array<array-key, mixed> $onInsert
     */
    private static function validateColumns(
        #[\SensitiveParameter] array $key,
        #[\SensitiveParameter] array $onInsert,
    ): void {
        if ($key === []) {
            throw new \InvalidArgumentException('A row lock requires a non-empty key.');
        }
        foreach ($key as $value) {
            if (!is_string($value) && !is_int($value)) {
                throw new \InvalidArgumentException('Row lock key values must be strings or integers.');
            }
        }

        $seen = ['lock_version' => true];
        foreach ([...array_keys($key), ...array_keys($onInsert)] as $column) {
            if (!is_string($column) || !TableName::isSimple($column)) {
                throw new \InvalidArgumentException('Row lock columns must be simple identifiers.');
            }
            $name = strtolower($column);
            if (isset($seen[$name])) {
                throw new \InvalidArgumentException('Row lock columns must be distinct and exclude lock_version.');
            }
            $seen[$name] = true;
        }
    }
}
