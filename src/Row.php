<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database;

final class Row
{
    private function __construct() {}

    /**
     * @param array<array-key, mixed> $row
     * @param literal-string $message Format with one %s for the column name.
     * @throws \UnexpectedValueException
     */
    public static function stringValue(
        #[\SensitiveParameter] array $row,
        string $key,
        string $message = 'Database column "%s" must contain a string-compatible value.',
    ): string {
        $value = $row[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new \UnexpectedValueException(sprintf($message, $key));
        }

        return (string) $value;
    }

    /**
     * Match native integers or unsigned digit strings returned by PDO.
     *
     * @param array<array-key, mixed> $row
     * @param literal-string $message Format with one %s for the column name.
     * @throws \UnexpectedValueException
     */
    public static function intValue(
        #[\SensitiveParameter] array $row,
        string $key,
        string $message = 'Database column "%s" must contain an integer.',
    ): int {
        $value = $row[$key] ?? null;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new \UnexpectedValueException(sprintf($message, $key));
        }

        return (int) $value;
    }
}
