# 02 — Idempotency

## Why It Matters

"Can you just re-import everything?" is a sentence every Drupal developer eventually hears from a client. If your importer is not idempotent, the answer is always "no, not safely" — and that is not a comfortable position to be in at 4pm on a Friday.

Imports run more times than expected: during development, after partial failures, when a client changes their data feed and wants to backfill, when the first run succeeded but nobody is sure. An importer that creates duplicates on re-run corrupts data and erodes trust faster than an importer that fails outright.

## The Source ID Pattern

The most reliable idempotency strategy is to store the source system's identifier on the Drupal entity and use it for lookup before creating.

I prefer explicit upsert logic over clever deduplication queries. It is more verbose, but when a production import goes wrong at 2am, "load by field, check if exists, then create or update" is immediately readable by anyone. A sophisticated query that tries to do the same thing in one database call is faster by milliseconds and slower by hours when you need to debug it.

### Implementation Options

#### Option A: Field on the Entity

Add a plain text field `field_source_id` to the content type. Query it before importing:

```php
$existing = $this->nodeStorage->loadByProperties([
    'type' => 'article',
    'field_source_id' => $row['id'],
]);

if ($existing) {
    $node = reset($existing);
    // update
} else {
    $node = $this->nodeStorage->create(['type' => 'article']);
    // create
}
```

**Pros:** Visible in the UI, portable, survives re-installs.
**Cons:** Requires a field on the content type, adds a DB query per row.

#### Option B: Key-Value Store

Use Drupal's `KeyValueFactory` to store `source_id → entity_id` mappings in a dedicated collection:

```php
$store = $this->keyValue->get('my_importer.id_map');
$nid   = $store->get($row['id']);

if ($nid) {
    $node = $this->nodeStorage->load($nid);
} else {
    $node = $this->nodeStorage->create(['type' => 'article']);
}

// After save:
$store->set($row['id'], $node->id());
```

**Pros:** No field on the content type, fast lookup.
**Cons:** Map can get out of sync if nodes are deleted outside the importer. This happens more than you'd expect — editors delete nodes manually, staging databases get refreshed, someone runs a drush entity delete. The key-value map then points to entities that no longer exist and silently skips creating the replacement.

#### Option C: Custom Mapping Table

For large datasets, a dedicated database table (`{my_importer_id_map}`) with an index on `source_id` is the fastest option and survives entity deletion gracefully. It also gives you a place to store the content hash and import timestamps without a separate key-value collection.

**This is the recommended approach for any importer that will run repeatedly in production.**

## Handling Updates

Decide on an update strategy per field and document it explicitly. This is where most import bugs live — not in the create path, but in what happens on re-import to a field an editor has already changed.

| Strategy | When to use |
| -------- | ----------- |
| Always overwrite | Source is authoritative for the field |
| Overwrite if source is newer | Source has an `updated_at` timestamp |
| Never overwrite | Field is editable by editors after import |
| Merge | List fields (tags, categories) |

Document the strategy in code with a comment. The implicit assumption kills you six months later when a different developer adds a field and has no idea which rule applies.

## Deletes and Orphans

If records disappear from the source, you have three options:

- **Unpublish** — safe, reversible, and usually the right call for content sites. Editors can review before anything disappears permanently.
- **Delete** — only if the client has explicitly asked for it and understands the implications. Confirm twice.
- **Leave it** — valid for lookup data that accumulates over time. Be honest with the client that stale records will exist.

My default is always unpublish. Deletion is irreversible and clients rarely understand the full consequences until after it happens. If they push back, unpublish with a flag field and write a separate cleanup step they have to run deliberately.

Track which entity IDs were touched in the current run. Compare against the full map to find orphans.

## Checksum-Based Skip

To avoid unnecessary saves, compute a hash of the incoming data and compare it to the stored hash. Skip the entity save if unchanged:

```php
$hash = md5(serialize($mappedData));
if ($store->get("hash:{$row['id']}") === $hash) {
    return Result::skipped($row['id']);
}
```
