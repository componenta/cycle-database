<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Query\SelectQuery;

final class WriterSelect
{
    private function __construct() {}

    /**
     * @param string|list<string>|null $columns Omit to use the database's default selection.
     * @return SelectQuery&iterable<array<array-key, mixed>>
     */
    public static function create(DatabaseInterface $database, string|array|null $columns = null): SelectQuery
    {
        $query = $columns === null ? $database->select() : $database->select($columns);

        return $query->withDriver(
            $database->getDriver(DatabaseInterface::WRITE),
            $database->getPrefix(),
        );
    }
}
