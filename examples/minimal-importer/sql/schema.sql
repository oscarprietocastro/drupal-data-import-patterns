-- =============================================================================
-- Optional: Custom ID mapping table for the minimal importer.
--
-- Use this if you prefer a dedicated table over a Drupal field or key-value
-- store for tracking source_id → entity_id mappings.
--
-- See docs/02-idempotency.md for a full discussion of trade-offs.
-- =============================================================================

CREATE TABLE IF NOT EXISTS minimal_importer_id_map (
    -- The identifier from the source system (e.g. CSV "id" column).
    source_id   VARCHAR(255)    NOT NULL,

    -- The Drupal entity type (e.g. 'node', 'taxonomy_term').
    entity_type VARCHAR(64)     NOT NULL DEFAULT 'node',

    -- The Drupal entity ID assigned after the first successful import.
    entity_id   INT UNSIGNED    NOT NULL,

    -- Unix timestamp of when this mapping was first created.
    created     INT UNSIGNED    NOT NULL,

    -- Unix timestamp of the last update to this mapping.
    updated     INT UNSIGNED    NOT NULL,

    -- MD5 hash of the last imported data, used for change detection.
    -- If this matches on re-import, the row can be skipped.
    hash        VARCHAR(32)     NOT NULL DEFAULT '',

    -- Number of times this row has been successfully imported.
    import_count INT UNSIGNED   NOT NULL DEFAULT 1,

    PRIMARY KEY (source_id, entity_type),
    KEY idx_entity_id (entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- Optional: Import run log.
--
-- Stores a summary of each import run for audit and debugging purposes.
-- =============================================================================

CREATE TABLE IF NOT EXISTS minimal_importer_run_log (
    -- Auto-increment run ID.
    run_id      INT UNSIGNED    NOT NULL AUTO_INCREMENT,

    -- Unique run identifier (e.g. 'import_66b1a2...').
    run_key     VARCHAR(64)     NOT NULL,

    -- Source file or identifier used for this run.
    source      VARCHAR(512)    NOT NULL,

    -- Unix timestamp when the run started.
    started     INT UNSIGNED    NOT NULL,

    -- Unix timestamp when the run finished (NULL if still running).
    finished    INT UNSIGNED    DEFAULT NULL,

    -- Outcome: 'success', 'partial', 'failed', 'aborted'.
    status      VARCHAR(16)     NOT NULL DEFAULT 'running',

    -- Rows processed in this run.
    processed   INT UNSIGNED    NOT NULL DEFAULT 0,

    -- Rows created.
    created     INT UNSIGNED    NOT NULL DEFAULT 0,

    -- Rows updated.
    updated     INT UNSIGNED    NOT NULL DEFAULT 0,

    -- Rows failed.
    failed      INT UNSIGNED    NOT NULL DEFAULT 0,

    PRIMARY KEY (run_id),
    UNIQUE KEY idx_run_key (run_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
