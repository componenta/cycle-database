<?php

declare(strict_types=1);

namespace Componenta\Cycle\Database\Tests;

use Componenta\Cycle\Database\TableName;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TableNameTest extends TestCase
{
    #[TestWith(['orders', true])]
    #[TestWith(['_', true])]
    #[TestWith(['_User_2', true])]
    #[TestWith(['', false])]
    #[TestWith(['2jobs', false])]
    #[TestWith(['tenant.jobs', false])]
    #[TestWith(['task-list', false])]
    #[TestWith(['café', false])]
    #[TestWith(["jobs\n", false])]
    public function testSimpleTableNameIsAnUnqualifiedAsciiIdentifier(string $name, bool $expected): void
    {
        self::assertSame($expected, TableName::isSimple($name));
    }
}
