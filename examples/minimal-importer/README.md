# Minimal Importer Example

A working CSV → Drupal node importer, kept small enough to read in one sitting. Not a toy — it handles the cases that matter: idempotent upserts, row-level validation failures that don't abort the run, structured result counts, and streaming so memory stays flat regardless of file size.

Use it as a starting point. The structure is intentionally plain so it is easy to adapt without untangling a framework.

## Structure

```
minimal-importer/
  src/
    Parser.php    — Generator that streams CSV rows one at a time
    Validator.php — Returns a list of errors per row; empty = valid
    Mapper.php    — Transforms source fields to Drupal field arrays
    Importer.php  — Idempotent upsert: create or update by field_source_id
    Result.php    — Immutable value object: created / updated / failed counts
  data/
    sample.csv    — Five representative rows for manual testing
  sql/
    schema.sql    — Optional ID map + run log tables
```

## What It Does

1. Streams `data/sample.csv` row by row — memory stays constant at any file size
2. Validates each row before touching the database; logs and skips bad rows
3. Maps source fields to Drupal node fields (dates, taxonomy terms, text formats)
4. Looks up existing node by `field_source_id` before deciding create vs. update
5. Returns a `Result` with exact counts — no guessing whether it worked

Run it twice on the same file. You get updates, not duplicates.

## How to Use

```bash
drush my-module:import /path/to/data/sample.csv --batch-size=100
```

Or instantiate directly:

```php
$parser   = new Parser();
$mapper   = new Mapper($termStorage);
$importer = new Importer($nodeStorage, $mapper, $logger);

$result = $importer->importFile('data/sample.csv');
echo $result->summary();
// "5 processed: 3 created, 2 updated, 0 failed."
```

## Design decisions worth noting

**Why a `Result` object instead of exceptions?** Because 12 bad rows out of 10,000 should not abort the other 9,988. Exceptions bubble. A `Result` accumulates. The caller decides what to do with failures.

**Why `field_source_id` instead of a key-value store?** It survives database refreshes, is visible in the Drupal UI, and works correctly even if someone deletes a node manually and you need to re-create it.

**Why a generator in `Parser`?** A 200MB CSV loaded into a PHP array exhausts the default memory limit. A generator reads one line at a time. The importer never holds the full file in memory.
