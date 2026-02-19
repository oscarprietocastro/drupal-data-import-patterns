# 07 — Drush and Queues

## Drush Commands

Drush is the primary way to trigger imports from the command line or cron. Create a custom Drush command in your module.

### Command Class

```php
// src/Commands/ImportCommands.php
namespace Drupal\my_module\Commands;

use Drupal\my_module\Importer;
use Drush\Commands\DrushCommands;

final class ImportCommands extends DrushCommands {

    public function __construct(
        private readonly Importer $importer,
    ) {}

    /**
     * Import articles from a CSV file.
     *
     * @command my-module:import
     * @aliases mmi
     * @argument file Path to the CSV file.
     * @option batch-size Number of rows per batch. Default: 100.
     * @usage drush my-module:import /path/to/data.csv --batch-size=200
     */
    public function import(string $file, array $options = ['batch-size' => 100]): void {
        if (!file_exists($file)) {
            throw new \InvalidArgumentException("File not found: $file");
        }

        $this->logger()->info('Starting import from {file}', ['file' => $file]);

        $result = $this->importer->importFile($file, (int) $options['batch-size']);

        $this->logger()->success(
            'Import complete: {created} created, {updated} updated, {failed} failed.',
            [
                'created' => $result->created(),
                'updated' => $result->updated(),
                'failed'  => $result->failed(),
            ]
        );
    }
}
```

### Register as Service

```yaml
# my_module.services.yml
services:
  my_module.commands.import:
    class: Drupal\my_module\Commands\ImportCommands
    arguments: ['@my_module.importer']
    tags:
      - { name: drush.command }
```

## Queue API

For large or scheduled imports, push rows onto a Drupal queue and process them with workers. This prevents timeouts and enables retries.

### Enqueue Phase

```php
$queue = $this->queueFactory->get('my_module_import');
foreach ($this->parser->parse($file) as $row) {
    $queue->createItem($row);
}
$this->logger->info('Queued {count} items for import.', ['count' => $queue->numberOfItems()]);
```

### Queue Worker

```php
// src/Plugin/QueueWorker/ImportWorker.php
namespace Drupal\my_module\Plugin\QueueWorker;

use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\RequeueException;

/**
 * @QueueWorker(
 *   id = "my_module_import",
 *   title = @Translation("My Module Import Worker"),
 *   cron = {"time" = 60}
 * )
 */
final class ImportWorker extends QueueWorkerBase {

    public function processItem(mixed $data): void {
        $errors = $this->validator->validate($data);
        if ($errors) {
            // Log and discard; do not requeue invalid items.
            \Drupal::logger('my_module')->warning('Invalid item skipped: {errors}', [
                'errors' => implode(', ', $errors),
            ]);
            return;
        }

        try {
            $this->importer->importRow($data);
        } catch (TemporaryFailureException $e) {
            // Requeue for retry on transient failures (e.g. external API timeout).
            throw new RequeueException($e->getMessage(), 0, $e);
        }
    }
}
```

### Cron vs. Drush Queue Run

| Method | When to use |
|--------|------------|
| `drush queue:run my_module_import` | Manual run, CI pipelines, controlled processing |
| Cron (`cron = {"time" = 60}`) | Background processing, time-limited per cron run |

## Running Imports in CI/CD

```bash
# Drush import command in a deploy script
drush my-module:import /data/export.csv --batch-size=200 2>&1 | tee import.log

# Or process a queue
drush queue:run my_module_import --time-limit=300
```

## Error Retries with Queues

Drupal's queue system supports lease expiry. If a worker crashes, the item becomes available again after the lease expires (default: 1 hour). Set an appropriate lease time:

```php
// Claim item with 10-minute lease.
$item = $queue->claimItem(600);
```

For explicit retry logic with backoff, track retry count in the queue item data and discard after a maximum number of attempts.
