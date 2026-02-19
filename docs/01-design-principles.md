# 01 — Design Principles

## Separation of Concerns

A well-structured importer has distinct, independently testable phases:

```
Source → Parse → Validate → Map → Import → Report
```

| Phase | Responsibility | Class |
| ----- | -------------- | ----- |
| Parse | Read raw source data into PHP arrays/objects | `Parser` |
| Validate | Check field presence, types, constraints | `Validator` |
| Map | Transform source fields to Drupal field names/values | `Mapper` |
| Import | Create or update Drupal entities | `Importer` |
| Report | Return structured results (counts, errors) | `Result` |

In real projects, these phases tend to collapse into a single procedural script. That works for the first version. It breaks on the third re-import, when someone changes the CSV format, or when you need to test a mapping change without touching the database.

## Single Responsibility

Each class does one thing. The `Parser` never touches the database. The `Importer` never reads files. This sounds obvious until you inherit an importer where the mapping logic is buried inside a `foreach` loop that also saves nodes and logs errors. At that point you cannot test any of it without running the whole thing.

## Dependency Injection

Accept Drupal services via constructor injection. Never call `\Drupal::service()` inside business logic.

This is not a style preference. It is what determines whether the class can be unit tested at all. `\Drupal::service()` requires a bootstrapped Drupal container. A constructor parameter requires nothing. The first version of every import module I have seen breaks this rule. The second version fixes it, usually after someone tries to write a test.

```php
// This works but cannot be unit tested.
public function import(array $row): void {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
}

// This can be tested by passing a mock.
public function __construct(
    private readonly EntityStorageInterface $nodeStorage,
    private readonly LoggerInterface $logger,
) {}
```

## Fail Fast, Fail Loudly

Validate input before touching the database. Log a clear error with enough context — source row number, field name, bad value — that you can diagnose the problem without re-running the import. "An error occurred" is not a log message. "Row 412, field pub_date: expected YYYY-MM-DD, got '15/01/24'" is.

## Immutable Results

Import operations return a `Result` value object, not thrown exceptions for row-level failures. The caller decides whether to abort or continue after a failure. Exceptions are reserved for infrastructure problems (database down, file unreadable) — things where continuing makes no sense.

This distinction matters when you have 10,000 rows and 12 of them are malformed. You probably want to import the 9,988 valid rows and report the 12 failures, not abort at row 1 and leave the client with nothing.

## No Silent Successes

Log a summary at the end of every import run: rows processed, created, updated, skipped, and failed. A process that exits without output has not succeeded — it has hidden its result. The next person to run it will not know whether it worked.

## Configuration Over Hardcoding

Field mappings, source paths, and batch sizes belong in Drupal config (`config/install/*.yml`) or constructor parameters — not hardcoded in methods.

A note on over-engineering this: not every importer needs a YAML-driven mapping system. If the importer serves one client and one data format, a `const FIELD_MAP = [...]` array in the Mapper is perfectly reasonable and far easier to follow. Config-driven mapping pays off when the same importer handles multiple source formats or when non-developers need to change mappings. Otherwise it adds indirection for no practical benefit.
