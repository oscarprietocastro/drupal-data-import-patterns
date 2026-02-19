<?php

declare(strict_types=1);

namespace Drupal\MinimalImporter;

use Drupal\Core\Entity\EntityStorageInterface;

/**
 * Transforms a validated source row into a Drupal node field array.
 *
 * The Mapper is pure data transformation — it does not create entities
 * or touch the database (except for taxonomy term lookups/creation).
 */
final class Mapper {

    public function __construct(
        private readonly EntityStorageInterface $termStorage,
    ) {}

    /**
     * Maps a source CSV row to a Drupal node field array.
     *
     * @param array<string, string> $row Validated source row.
     *
     * @return array<string, mixed> Field array suitable for entity creation/update.
     */
    public function map(array $row): array {
        $data = [
            'type'            => 'article',
            'title'           => $row['title'],
            'field_source_id' => $row['id'],
            'status'          => $this->mapStatus($row['status'] ?? 'draft'),
            'created'         => $this->toTimestamp($row['pub_date']),
            'body'            => [
                'value'  => $row['body'] ?? '',
                'format' => 'full_html',
            ],
        ];

        if (!empty($row['category'])) {
            $termId = $this->resolveTerm($row['category'], 'categories');
            $data['field_category'] = ['target_id' => $termId];
        }

        if (!empty($row['url'])) {
            $data['field_source_url'] = ['uri' => $row['url']];
        }

        return $data;
    }

    /**
     * Converts an ISO date string (YYYY-MM-DD) to a UTC Unix timestamp.
     */
    private function toTimestamp(string $date): int {
        try {
            return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception) {
            // Fall back to now if the date is unparseable.
            return time();
        }
    }

    /**
     * Maps a source status string to a Drupal published boolean.
     */
    private function mapStatus(string $status): int {
        return $status === 'published' ? 1 : 0;
    }

    /**
     * Looks up a taxonomy term by name, creating it if it does not exist.
     */
    private function resolveTerm(string $name, string $vocabulary): int {
        $existing = $this->termStorage->loadByProperties([
            'name' => $name,
            'vid'  => $vocabulary,
        ]);

        if ($existing) {
            return (int) reset($existing)->id();
        }

        $term = $this->termStorage->create([
            'vid'  => $vocabulary,
            'name' => $name,
        ]);
        $term->save();

        return (int) $term->id();
    }

}
