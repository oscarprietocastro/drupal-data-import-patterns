# 06 — Performance

> This section covers the most common performance problems in Drupal imports. It is not exhaustive — every project has its own bottleneck, and the only way to find yours is to profile under real data volume, not sample data.

## Memory Management

PHP's default memory limit (128M) is insufficient for large imports. Set it explicitly in your Drush command:

```php
ini_set('memory_limit', '512M');
```

Or better: process data in chunks so memory never grows unbounded. Raising the memory limit is a workaround, not a solution. It delays the crash but does not prevent it.

### Free Memory Between Rows

Drupal's entity system caches loaded entities in memory. After each batch, reset the static caches:

```php
\Drupal::entityTypeManager()->getStorage('node')->resetCache();
// Or more aggressively:
drupal_static_reset();
```

### Stream Large Files

Never load an entire CSV or JSON file into memory. Use streaming parsers:

```php
// Stream CSV line by line
$handle = fopen($filePath, 'r');
$headers = fgetcsv($handle);
while (($row = fgetcsv($handle)) !== false) {
    yield array_combine($headers, $row);
}
fclose($handle);
```

## Batch Processing

### Batch Size

Process records in batches of 50–200 rows (tune based on entity complexity and available memory). After each batch:

1. Save entities
2. Reset entity caches
3. Run garbage collection if needed: `gc_collect_cycles()`
4. Log progress

### Drupal Batch API

For imports triggered from the admin UI, use the Drupal Batch API to avoid browser timeouts:

```php
$batch = [
    'title'      => t('Importing data...'),
    'operations' => [],
    'finished'   => 'my_module_import_finished',
];

foreach (array_chunk($ids, 50) as $chunk) {
    $batch['operations'][] = ['my_module_process_batch', [$chunk]];
}

batch_set($batch);
```

### Queue API

For background imports, use the Queue API. See [07-drush-and-queues](07-drush-and-queues.md).

## Database Optimization

### Disable Hooks During Import

When importing large volumes, some entity hooks (search indexing, pathauto) cause significant overhead. Disable them temporarily:

```php
// Disable pathauto
\Drupal::state()->set('pathauto.item.my_module_import', TRUE);
// Re-enable after import and run in bulk
```

Or use the `EntityStorageInterface::save()` with a flag field approach to suppress hook_entity_insert/update for performance.

### Use Database Transactions

Wrap batch operations in a transaction to ensure atomicity and improve write performance:

```php
$transaction = $this->database->startTransaction();
try {
    foreach ($batch as $row) {
        $this->importRow($row);
    }
} catch (\Exception $e) {
    $transaction->rollBack();
    throw $e;
}
// Transaction commits automatically when $transaction goes out of scope.
```

### Avoid N+1 Queries

Pre-load all taxonomy terms and user references before processing a batch, rather than querying the database once per row.

```php
// Bad: 1 query per row
foreach ($rows as $row) {
    $termId = $this->resolveTerm($row['category']); // DB query
}

// Good: 1 query before the loop
$termMap = $this->buildTermMap($vocabulary); // ['tech' => 7, 'news' => 3, ...]
foreach ($rows as $row) {
    $termId = $termMap[$row['category']] ?? null;
}
```

## Profiling

During development, use `xhprof` or `Blackfire` to identify bottlenecks. Common culprits:
- Entity validation on every save (can be skipped for trusted data)
- Pathauto alias generation
- Search API indexing
- Views cache invalidation

In practice: if your import suddenly slows down after the first few hundred rows, check entity cache growth before anything else. It is the cause more often than it should be.
