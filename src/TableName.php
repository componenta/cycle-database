<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database;

final class TableName
{
    private function __construct() {}

    public static function isSimple(string $name): bool
    {
        return preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $name) === 1;
    }
}
