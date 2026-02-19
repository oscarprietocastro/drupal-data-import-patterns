# 04 — Logging and Observability

## Use PSR-3 Logger

Always inject a `Psr\Log\LoggerInterface`. In Drupal this is backed by the `logger.channel.*` service, which routes to dblog, syslog, or any configured handler.

```php
// services.yml
my_module.importer:
  class: Drupal\my_module\Importer
  arguments:
    - '@entity_type.manager'
    - '@logger.channel.my_module'
```

## Log Levels

| Level | When to use |
|-------|------------|
| `debug` | Per-row details, field values (verbose; disable in production) |
| `info` | Import started/completed, counts summary |
| `warning` | Row skipped due to validation failure |
| `error` | Row failed due to unexpected error; infrastructure problem |
| `critical` | Import aborted; data may be inconsistent |

## Structured Context

Always pass context as the second argument. Never interpolate variables into the message string directly — this breaks log aggregators and structured logging backends.

```php
// Bad
$this->logger->info("Imported node $nid from source $sourceId");

// Good
$this->logger->info('Imported node {nid} from source {source_id}', [
    'nid'       => $nid,
    'source_id' => $sourceId,
]);
```

## Import Run ID

Generate a unique run ID at the start of each import and include it in every log entry. This lets you filter all log entries for a single run in dblog or a log aggregator.

```php
$runId = uniqid('import_', true);
$this->logger->info('Import started', ['run_id' => $runId, 'source' => $file]);
```

## Drupal dblog

For imports visible to site admins, write a summary to dblog using `\Drupal::messenger()` or a final `$this->logger->info()` call. This surfaces the result in the Drupal admin log at `/admin/reports/dblog`.

## Watchdog Variables

When using dblog, log variables are stored as serialized arrays and rendered on demand. Avoid logging large objects or arrays — log scalar summaries instead.

## Progress Tracking

For long-running imports, log progress at intervals to show the process is alive:

```php
if ($processed % 100 === 0) {
    $this->logger->info('Progress: {processed}/{total}', [
        'processed' => $processed,
        'total'     => $total,
        'run_id'    => $runId,
    ]);
}
```

## Metrics (Optional)

For production systems, emit timing metrics:

```php
$start = microtime(true);
// ... import row ...
$duration = microtime(true) - $start;
$this->logger->debug('Row {id} imported in {ms}ms', [
    'id' => $row['id'],
    'ms' => round($duration * 1000, 2),
]);
```

These can be scraped by Prometheus via a log exporter or sent to StatsD/Datadog if integrated.
