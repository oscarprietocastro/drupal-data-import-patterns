# 00 — Overview

## What problem this solves

Import logic tends to start as a quick script. It works. Then someone asks to re-run it. Suddenly there are duplicates. The script has no logging, no validation, and no way to tell what happened. The next developer has to read 300 lines of procedural code to understand what it was supposed to do.

This repository documents the patterns that prevent that — not in theory, but in the specific shape Drupal projects require.

## Scope

These patterns apply to:

- Batch imports from CSV, XML, or JSON files
- Incremental sync from external REST APIs or databases
- One-time data migrations from legacy systems
- Scheduled recurring imports via Drush or cron

They do **not** replace the Drupal Migrate API. If you are moving large volumes of structured data between Drupal installations, or you need rollback support, use Migrate. Its plugin ecosystem (migrate_plus, migrate_tools, drush migrate commands) is purpose-built for that.

These patterns are for the cases where Migrate is too much: a custom integration, a client-specific CSV feed, a lightweight sync that a new developer needs to understand in under an hour.

## Audience

Backend developers who already know Drupal and need to build something that works reliably in production — not a tutorial on what a node is.

## The five properties worth defending

Every importer in this repo is designed around these:

1. **Correctness** — the Drupal entity state after import matches the source data
2. **Idempotency** — running it twice produces the same result as running it once
3. **Observability** — when something goes wrong, the log tells you what, where, and which row
4. **Performance** — 50,000 rows does not mean 50,000 MB of memory usage
5. **Testability** — the core logic can be exercised without booting Drupal

These are not aspirational. They are the minimum bar for import code that goes to production.

## Navigation

- Starting fresh? Read [01-design-principles](01-design-principles.md) first — it defines the pipeline structure everything else builds on.
- Debugging a duplicate data problem? [02-idempotency](02-idempotency.md).
- Production failure with no useful logs? [04-logging-and-observability](04-logging-and-observability.md).
- Need working code to copy from? [examples/minimal-importer](../examples/minimal-importer/).
