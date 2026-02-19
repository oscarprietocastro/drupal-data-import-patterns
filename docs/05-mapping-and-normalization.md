# 05 — Mapping and Normalization

## The Mapper's Job

The `Mapper` transforms a validated source row (PHP array with source field names) into a Drupal-ready array (PHP array with Drupal field names and values). It does not touch the database or create entities.

```php
// Input (source row)
[
    'id'          => '42',
    'title'       => 'Hello World',
    'pub_date'    => '2024-01-15',
    'category'    => 'tech',
    'body_text'   => '<p>Content here</p>',
]

// Output (Drupal field array)
[
    'type'              => 'article',
    'title'             => 'Hello World',
    'field_source_id'   => '42',
    'created'           => 1705276800,
    'field_category'    => ['target_id' => 7],
    'body'              => ['value' => '<p>Content here</p>', 'format' => 'full_html'],
    'status'            => 1,
]
```

## Mapping Table Pattern

Define mappings as a configuration array, not scattered conditionals:

```php
private const FIELD_MAP = [
    'title'     => 'title',
    'body_text' => 'body',
    'pub_date'  => 'created',
];

public function map(array $row): array {
    $data = ['type' => 'article', 'status' => 1];
    foreach (self::FIELD_MAP as $source => $destination) {
        if (isset($row[$source])) {
            $data[$destination] = $this->transform($destination, $row[$source]);
        }
    }
    return $data;
}
```

## Type Transformations

### Dates

Convert source date strings to Unix timestamps (Drupal stores dates as timestamps in most base field types):

```php
private function toTimestamp(string $date): int {
    return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp();
}
```

### Taxonomy Terms

Look up or create taxonomy terms by name:

```php
private function resolveTerm(string $name, string $vocabulary): int {
    $terms = $this->termStorage->loadByProperties([
        'name' => $name,
        'vid'  => $vocabulary,
    ]);
    if ($terms) {
        return reset($terms)->id();
    }
    $term = $this->termStorage->create(['vid' => $vocabulary, 'name' => $name]);
    $term->save();
    return $term->id();
}
```

### Text Formats

Always specify a text format explicitly. Never rely on defaults:

```php
'body' => ['value' => $rawHtml, 'format' => 'full_html'],
```

### Entity References

```php
'field_author' => ['target_id' => $this->resolveUser($row['author_email'])],
```

## Normalization

Normalize data before mapping to reduce special cases downstream:

- Trim whitespace: `trim($value)`
- Normalize line endings: `str_replace(["\r\n", "\r"], "\n", $value)`
- Decode HTML entities: `html_entity_decode($value, ENT_QUOTES, 'UTF-8')`
- Normalize dates to ISO 8601 before converting to timestamps
- Collapse multiple spaces: `preg_replace('/\s+/', ' ', $value)`

## Missing and Null Values

Decide explicitly what to do with null/empty source values per field:
- Skip the field (leave existing value unchanged on update)
- Set to empty/null (clear the field on update)
- Use a default value

Document this per field in comments or a mapping configuration file.
