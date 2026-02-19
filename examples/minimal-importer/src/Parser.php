<?php

declare(strict_types=1);

namespace Drupal\MinimalImporter;

/**
 * Streams rows from a CSV file as associative arrays.
 *
 * Keeps memory usage constant regardless of file size by reading
 * one row at a time via a generator.
 */
final class Parser {

    /**
     * Yields each data row as an associative array keyed by column headers.
     *
     * @param string $filePath Absolute path to the CSV file.
     *
     * @return \Generator<int, array<string, string>>
     *
     * @throws \RuntimeException If the file cannot be opened.
     */
    public function parseFile(string $filePath): \Generator {
        $handle = @fopen($filePath, 'r');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Cannot open file: %s', $filePath));
        }

        try {
            // Read the header row.
            $headers = fgetcsv($handle);
            if ($headers === false || $headers === null) {
                return; // Empty file — yield nothing.
            }

            $headers = array_map('trim', $headers);
            $lineNumber = 1;

            while (($values = fgetcsv($handle)) !== false) {
                $lineNumber++;

                // Skip blank lines (fgetcsv returns [null] for empty lines).
                if ($values === [null]) {
                    continue;
                }

                // Pad or trim $values to match $headers length.
                $values = array_slice(
                    array_pad($values, count($headers), ''),
                    0,
                    count($headers)
                );

                $row = array_combine($headers, $values);

                // Trim whitespace from all string values.
                $row = array_map('trim', $row);

                // Attach line number for error reporting.
                $row['_line'] = (string) $lineNumber;

                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }

}
