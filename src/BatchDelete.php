<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database;

use Closure;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\SQLite\SQLiteDriver;
use Cycle\Database\Query\DeleteQuery;
use Cycle\Database\Query\SelectQuery;

final class BatchDelete
{
    private function __construct() {}

    /**
     * Select a bounded batch of string identifiers on the writer and delete
     * only those identifiers that still match the optional predicate.
     *
     * The caller supplies the table and unique key column from the storage schema.
     *
     * @param Closure(SelectQuery&iterable<array<array-key, mixed>>): void $select Configure eligibility and ordering.
     * @param (Closure(DeleteQuery): void)|null $recheck Grouped with the selected IDs.
     */
    public static function byStringId(
        DatabaseInterface $database,
        string $table,
        string $column,
        int $limit,
        Closure $select,
        ?Closure $recheck = null,
    ): int {
        if ($limit < 1) {
            throw new \InvalidArgumentException('Batch deletion limit must be positive.');
        }

        $writer = $database->getDriver(DatabaseInterface::WRITE);
        $query = $database->select($column)
            ->withDriver($writer, $database->getPrefix())
            ->from($table);
        $select($query);

        $rows = $query->limit($limit)->run()->fetchAll();
        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row) && is_string($row[$column] ?? null)) {
                $ids[] = $row[$column];
            }
        }

        if ($ids === []) {
            return 0;
        }

        $delete = $database->delete($table);
        if ($writer instanceof SQLiteDriver) {
            // PDO SQLite can reject a second bind to a statement after RAISE(ABORT).
            // Keep the open write connection and its transaction, skip only the statement cache.
            $delete = $delete->withDriver($writer->withoutCache(), $database->getPrefix());
        }
        $delete->where($column, 'IN', $ids);
        if ($recheck !== null) {
            $delete->where($recheck);
        }

        return $delete->run();
    }
}
