<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database\Tests;

use Componenta\Cycle\Database\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RowTest extends TestCase
{
    public function testStringPreservesStoredTextAndSupportsNativeIntegers(): void
    {
        $row = ['code' => '003', 'id' => 17, 'empty' => ''];

        self::assertSame('003', Row::stringValue($row, 'code'));
        self::assertSame('17', Row::stringValue($row, 'id'));
        self::assertSame('', Row::stringValue($row, 'empty'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidColumns(): iterable
    {
        yield 'missing' => [[]];
        yield 'null' => [['id' => null]];
        yield 'boolean' => [['id' => false]];
        yield 'float' => [['id' => 1.0]];
        yield 'array' => [['id' => ['a']]];
        yield 'stringable' => [['id' => new class implements \Stringable {
            public function __toString(): string
            {
                return '42';
            }
        }]];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('invalidColumns')]
    public function testRejectsValuesOutsideTheDatabaseStringContract(array $row): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Database column "id" must contain a string-compatible value.');

        Row::stringValue($row, 'id');
    }

    public function testStringErrorsUseTheStoreMessageAndColumnName(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Database column "uuid" is invalid.');

        Row::stringValue([], 'uuid', 'Database column "%s" is invalid.');
    }

    public function testIntegerAcceptsNativeIntegersAndUnsignedDecimalText(): void
    {
        self::assertSame(-1, Row::intValue(['id' => -1], 'id'));
        self::assertSame(PHP_INT_MIN, Row::intValue(['id' => PHP_INT_MIN], 'id'));
        self::assertSame(PHP_INT_MAX, Row::intValue(['id' => PHP_INT_MAX], 'id'));
        self::assertSame(0, Row::intValue(['id' => '00'], 'id'));
        self::assertSame(23, Row::intValue(['id' => '0023'], 'id'));
        self::assertSame(PHP_INT_MAX, Row::intValue(['id' => (string) PHP_INT_MAX], 'id'));
        self::assertSame(PHP_INT_MAX, Row::intValue(['id' => PHP_INT_MAX . '0'], 'id'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidIntegers(): iterable
    {
        yield from self::invalidColumns();
        foreach (['', '-1', '+1', ' 1', '1 ', '1.0', '1e2'] as $value) {
            yield 'text ' . $value => [['id' => $value]];
        }
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('invalidIntegers')]
    public function testInvalidIntegerKeepsTheColumnError(array $row): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Database column "id" must contain an integer.');

        Row::intValue($row, 'id');
    }

    public function testIntegerErrorsUseTheStoreMessageAndColumnName(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Database column "generation" must be an integer.');

        Row::intValue([], 'generation', 'Database column "%s" must be an integer.');
    }
}
