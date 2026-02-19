# 03 — Validation and Error Handling

## Validation Layer

Validation runs after parsing and before mapping. It operates on the raw source data structure, not on Drupal fields.

### What to Validate

- **Required fields** — is the field present and non-empty?
- **Data types** — is the value a valid integer, date, URL?
- **Referential integrity** — does a referenced taxonomy term or user exist?
- **Business rules** — e.g., start date must be before end date

### Validator Structure

```php
final class Validator {
    /** @return string[] List of error messages, empty if valid */
    public function validate(array $row): array {
        $errors = [];

        if (empty($row['title'])) {
            $errors[] = 'Missing required field: title';
        }

        if (!empty($row['url']) && !filter_var($row['url'], FILTER_VALIDATE_URL)) {
            $errors[] = sprintf('Invalid URL: %s', $row['url']);
        }

        return $errors;
    }
}
```

Returning an array of error strings (rather than throwing) lets the caller collect all errors for a row rather than stopping at the first.

## Error Handling Strategy

### Row-Level Errors

Errors in a single row should not abort the entire import. Log the error, increment a failure counter, and continue to the next row.

```php
$errors = $this->validator->validate($row);
if ($errors) {
    foreach ($errors as $error) {
        $this->logger->warning('Row {id} skipped: {error}', [
            'id'    => $row['id'] ?? 'unknown',
            'error' => $error,
        ]);
    }
    $result->addFailure($row['id'] ?? 'unknown', $errors);
    continue;
}
```

### Infrastructure Errors

Database failures, file read errors, and memory exhaustion are unrecoverable mid-run. Let these propagate as exceptions to the caller (Drush command, queue worker), which will log the stack trace and abort the batch.

### Threshold-Based Abort

For large imports, abort automatically if the failure rate exceeds a threshold:

```php
if ($result->failureRate() > 0.1) {
    throw new ImportAbortedException(
        sprintf('Failure rate %.0f%% exceeds threshold. Aborting.', $result->failureRate() * 100)
    );
}
```

## Error Reporting

At the end of the run, write a structured summary:

```
Import complete: 1000 processed, 947 created, 42 updated, 11 failed.
Failed row IDs: 12, 47, 88, ...
```

Optionally write failed rows to a file for manual inspection or retry.

## Drupal Entity Validation

After mapping, optionally run Drupal's entity validation before saving:

```php
$violations = $node->validate();
if (count($violations) > 0) {
    foreach ($violations as $violation) {
        $this->logger->error('Entity validation failed on {field}: {message}', [
            'field'   => $violation->getPropertyPath(),
            'message' => $violation->getMessage(),
        ]);
    }
    return Result::failed($row['id'], 'Entity validation failed');
}
```
