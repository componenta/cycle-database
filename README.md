# Componenta Cycle Database

Typed row values, row locks and bounded deletion for PHP 8.4+ and Cycle Database 2.24+.

## Reading a database row

`Row::stringValue($row, $key)` accepts strings and native integers. It preserves
empty strings and leading zeros. `Row::intValue($row, $key)` accepts native
integers or non-empty strings of decimal digits, then applies PHP's integer
cast. A native negative integer is accepted, a signed string is rejected.
Callers that need range checks or different parsing rules perform them locally.

Missing columns, nulls and other unsupported values throw
`UnexpectedValueException`. Both methods accept a literal message format with
one `%s` for the column name. Keep nullable column handling in the caller.

## Serializing writes by key

Call `RowLock::acquire()` inside the Cycle transaction that performs the
protected work. The table needs a unique key and an integer `lock_version`
column. Supply trusted table and column names from the schema.

```php
use Componenta\Cycle\Database\RowLock;

$database->transaction(static function () use ($database, $tenant, $job): void {
    RowLock::acquire(
        database: $database,
        table: 'job_locks',
        key: ['tenant_id' => $tenant, 'job_id' => $job],
        failureMessage: 'Could not acquire the job lock.',
        onInsert: ['attempts' => 0],
    );

    // Read and update the protected state on the same connection.
});
```

The key supplies both the conflict target and the update conditions.
The first acquisition creates the row at version zero. Every acquisition
increments the version once. Existing rows keep their other values.
The key must be nonempty and contain string or integer values. Use distinct
simple column names in `key` and `onInsert` and omit `lock_version` from both.

The caller controls commit and rollback. Without an active write transaction
the method throws `LogicException` before writing. If the update affects
anything other than one row, it throws `RuntimeException` with the supplied
message. Database exceptions propagate. SQLite serializes writes at database
level.

## Deleting a batch

```php
use Componenta\Cycle\Database\BatchDelete;
use Cycle\Database\Query\DeleteQuery;
use Cycle\Database\Query\SelectQuery;

$expired = static function (SelectQuery|DeleteQuery $query) use ($now): void {
    $query->where('expires_at', '<=', $now);
};

$deleted = BatchDelete::byStringId(
    $database,
    'jobs',
    'uuid',
    100,
    $expired,
    recheck: $expired,
);
```

Use a unique string key and trusted table and column names. The selection uses
the write connection and its table prefix. The caller defines eligibility,
ordering and a positive limit. Rows with non-string identifiers are ignored.
An empty batch returns zero. Otherwise a single delete is constrained to the
selected IDs and any grouped recheck predicate. The return value is the number
of rows actually deleted.

The two queries do not start a transaction. If a row can become ineligible
between selection and deletion, supply the recheck predicate. The caller owns
any surrounding transaction.

## Verification

Run `composer install` and `composer check` with PDO SQLite enabled.
