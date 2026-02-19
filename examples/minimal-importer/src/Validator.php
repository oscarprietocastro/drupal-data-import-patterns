<?php

declare(strict_types=1);

namespace Drupal\MinimalImporter;

/**
 * Validates a source row before mapping and import.
 *
 * Returns an array of human-readable error strings.
 * An empty array means the row is valid.
 */
final class Validator {

    /**
     * Required fields that must be present and non-empty.
     */
    private const REQUIRED = ['id', 'title', 'pub_date', 'status'];

    /**
     * Allowed values for the status field.
     */
    private const ALLOWED_STATUSES = ['published', 'draft'];

    /**
     * Validates a source row.
     *
     * @param array<string, string> $row Source row from the CSV parser.
     *
     * @return string[] List of error messages; empty if the row is valid.
     */
    public function validate(array $row): array {
        $errors = [];

        // Required fields.
        foreach (self::REQUIRED as $field) {
            if (!isset($row[$field]) || $row[$field] === '') {
                $errors[] = sprintf('Missing required field: %s', $field);
            }
        }

        // Date format (YYYY-MM-DD).
        if (!empty($row['pub_date']) && !$this->isValidDate($row['pub_date'])) {
            $errors[] = sprintf('Invalid pub_date format (expected YYYY-MM-DD): %s', $row['pub_date']);
        }

        // Status enum.
        if (!empty($row['status']) && !in_array($row['status'], self::ALLOWED_STATUSES, true)) {
            $errors[] = sprintf(
                'Invalid status "%s". Allowed: %s',
                $row['status'],
                implode(', ', self::ALLOWED_STATUSES)
            );
        }

        // URL format (optional field, but must be valid if present).
        if (!empty($row['url']) && !filter_var($row['url'], FILTER_VALIDATE_URL)) {
            $errors[] = sprintf('Invalid URL: %s', $row['url']);
        }

        // Email format (optional field).
        if (!empty($row['author_email']) && !filter_var($row['author_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = sprintf('Invalid author_email: %s', $row['author_email']);
        }

        // Title length.
        if (!empty($row['title']) && mb_strlen($row['title']) > 255) {
            $errors[] = sprintf('Title exceeds 255 characters (%d).', mb_strlen($row['title']));
        }

        return $errors;
    }

    private function isValidDate(string $date): bool {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

}
