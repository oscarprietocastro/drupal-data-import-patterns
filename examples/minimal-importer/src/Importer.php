<?php

declare(strict_types=1);

namespace Drupal\MinimalImporter;

use Drupal\Core\Entity\EntityStorageInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports CSV rows as Drupal article nodes.
 *
 * Responsibilities:
 * - Orchestrate validate → map → persist for each row
 * - Implement idempotency via field_source_id lookup
 * - Return a Result; never throw for row-level failures
 */
final class Importer {

    private Validator $validator;

    public function __construct(
        private readonly EntityStorageInterface $nodeStorage,
        private readonly Mapper $mapper,
        private readonly LoggerInterface $logger,
    ) {
        $this->validator = new Validator();
    }

    /**
     * Imports all rows from a CSV file and returns an aggregate result.
     *
     * @param string $filePath   Absolute path to the CSV file.
     * @param int    $batchSize  Number of rows to process before resetting caches.
     */
    public function importFile(string $filePath, int $batchSize = 100): Result {
        $parser    = new Parser();
        $aggregate = new Result();
        $batch     = [];

        foreach ($parser->parseFile($filePath) as $row) {
            $batch[] = $row;

            if (count($batch) >= $batchSize) {
                $batchResult = $this->processBatch($batch);
                $aggregate->merge($batchResult);
                $batch = [];

                // Reset entity caches to prevent unbounded memory growth.
                $this->nodeStorage->resetCache();

                $this->logger->info('Batch complete. Running totals: {created} created, {updated} updated, {failed} failed.', [
                    'created' => $aggregate->created(),
                    'updated' => $aggregate->updated(),
                    'failed'  => $aggregate->failed(),
                ]);
            }
        }

        // Process any remaining rows in the last partial batch.
        if ($batch) {
            $aggregate->merge($this->processBatch($batch));
        }

        $this->logger->info('Import finished: {created} created, {updated} updated, {failed} failed.', [
            'created' => $aggregate->created(),
            'updated' => $aggregate->updated(),
            'failed'  => $aggregate->failed(),
        ]);

        return $aggregate;
    }

    /**
     * Imports a single validated source row.
     *
     * Returns a Result indicating success (created/updated) or failure.
     * Does NOT throw exceptions for row-level problems.
     *
     * @param array<string, string> $row Source row.
     */
    public function importRow(array $row): Result {
        $sourceId = $row['id'] ?? 'unknown';
        $line     = $row['_line'] ?? '?';

        // --- Validate ---
        $errors = $this->validator->validate($row);
        if ($errors) {
            foreach ($errors as $error) {
                $this->logger->warning('Line {line} (id={id}): {error}', [
                    'line'  => $line,
                    'id'    => $sourceId,
                    'error' => $error,
                ]);
            }
            return Result::failure($sourceId);
        }

        // --- Map ---
        $fields = $this->mapper->map($row);

        // --- Lookup existing node (idempotency) ---
        $existing = $this->nodeStorage->loadByProperties([
            'type'            => 'article',
            'field_source_id' => $sourceId,
        ]);

        try {
            if ($existing) {
                // Update existing node.
                $node = reset($existing);
                foreach ($fields as $field => $value) {
                    $node->set($field, $value);
                }
                $node->save();

                $this->logger->debug('Updated node {nid} from source id {source_id}.', [
                    'nid'       => $node->id(),
                    'source_id' => $sourceId,
                ]);
                return Result::updated($sourceId, (int) $node->id());
            }

            // Create new node.
            $node = $this->nodeStorage->create($fields);
            $node->save();

            $this->logger->debug('Created node {nid} from source id {source_id}.', [
                'nid'       => $node->id(),
                'source_id' => $sourceId,
            ]);
            return Result::created($sourceId, (int) $node->id());

        } catch (\Exception $e) {
            $this->logger->error('Failed to save node for source id {source_id}: {message}', [
                'source_id' => $sourceId,
                'message'   => $e->getMessage(),
            ]);
            return Result::failure($sourceId);
        }
    }

    /**
     * Processes a batch of rows and returns a merged Result.
     *
     * @param array<int, array<string, string>> $rows
     */
    private function processBatch(array $rows): Result {
        $result = new Result();
        foreach ($rows as $row) {
            $result->merge($this->importRow($row));
        }
        return $result;
    }

}
