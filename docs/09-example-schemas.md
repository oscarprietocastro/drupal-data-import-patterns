# 09 — Example Schemas

## CSV Schema

A well-structured CSV source file for article imports:

```
id,title,body,pub_date,category,author_email,url,status
1,Hello World,"<p>First post content.</p>",2024-01-15,tech,editor@example.com,https://example.com/1,published
2,Second Post,"<p>Second post content.</p>",2024-02-01,news,admin@example.com,https://example.com/2,published
3,Draft Post,"<p>Not yet published.</p>",2024-02-10,tech,editor@example.com,https://example.com/3,draft
```

### Field Definitions

| Column | Type | Required | Notes |
|--------|------|----------|-------|
| `id` | string | Yes | Unique identifier in source system |
| `title` | string | Yes | Max 255 characters |
| `body` | string (HTML) | No | May contain HTML; will be sanitized |
| `pub_date` | date (YYYY-MM-DD) | Yes | UTC |
| `category` | string | No | Taxonomy term name; created if absent |
| `author_email` | email | No | Mapped to Drupal user by email |
| `url` | URL | No | Must be a valid absolute URL |
| `status` | enum | Yes | `published` or `draft` |

## JSON Schema

For REST API sources, document the expected JSON structure:

```json
{
  "$schema": "http://json-schema.org/draft-07/schema#",
  "title": "ArticleImport",
  "type": "object",
  "required": ["id", "title", "pub_date", "status"],
  "properties": {
    "id":           { "type": "string" },
    "title":        { "type": "string", "maxLength": 255 },
    "body":         { "type": "string" },
    "pub_date":     { "type": "string", "format": "date" },
    "category":     { "type": "string" },
    "author_email": { "type": "string", "format": "email" },
    "url":          { "type": "string", "format": "uri" },
    "status":       { "type": "string", "enum": ["published", "draft"] }
  }
}
```

## Drupal Entity Schema

The Drupal content type fields that the importer targets:

| Drupal field | Type | Cardinality | Notes |
|-------------|------|-------------|-------|
| `title` | string | 1 | Base field |
| `body` | text_long | 1 | With format `full_html` |
| `created` | timestamp | 1 | Base field; set from `pub_date` |
| `status` | boolean | 1 | Base field |
| `field_source_id` | string | 1 | Custom; indexed; used for idempotency |
| `field_category` | entity_reference | unlimited | Taxonomy: `categories` vocabulary |
| `field_source_url` | link | 1 | External URL |
| `uid` | entity_reference | 1 | Author; base field |

## Import Mapping Table

| Source column | Drupal field | Transformation |
|--------------|-------------|----------------|
| `id` | `field_source_id` | Direct |
| `title` | `title` | Trim whitespace |
| `body` | `body.value` | Sanitize HTML; format = `full_html` |
| `pub_date` | `created` | ISO date → Unix timestamp (UTC) |
| `category` | `field_category` | Term name → `target_id` (create if missing) |
| `author_email` | `uid` | Email → user ID (default to UID 1 if not found) |
| `url` | `field_source_url` | Validate URL format |
| `status` | `status` | `"published"` → `1`, `"draft"` → `0` |

## Database ID Map Table Schema

If using a custom mapping table (see [02-idempotency](02-idempotency.md)):

```sql
CREATE TABLE IF NOT EXISTS my_module_id_map (
    source_id  VARCHAR(255) NOT NULL,
    entity_id  INT UNSIGNED NOT NULL,
    entity_type VARCHAR(64) NOT NULL DEFAULT 'node',
    created    INT UNSIGNED NOT NULL,
    updated    INT UNSIGNED NOT NULL,
    hash       VARCHAR(32)  NOT NULL DEFAULT '',
    PRIMARY KEY (source_id, entity_type),
    KEY entity_id (entity_id)
);
```
