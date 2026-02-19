# Drupal Data Import Patterns

A practical, agency-oriented reference for building import pipelines that survive re-runs, bad data, and production pressure.

## Why this exists

Most Drupal projects eventually need custom import logic. A client has a legacy system. A third party sends weekly CSVs. Marketing wants to re-import "just this one file" for the fourth time this month.

The Drupal Migrate API is powerful — and sometimes the right tool. But it carries significant overhead: plugin architecture, migration rollbacks, dependency management, a learning curve for every new team member.

Ad-hoc import scripts are fast to write. They also tend to duplicate data on the second run, swallow errors silently, and become impossible to test.

This repository sits in between. It documents the patterns that hold up under real conditions:

- The import that runs correctly the first time but silently duplicates on re-run
- The CSV with inconsistent column counts halfway through
- The re-import requested by a stakeholder who doesn't know what "idempotent" means
- The production failure at row 4,847 with no useful log message

These patterns are opinionated on purpose. In real projects, indecision is more expensive than being slightly wrong.

This is not a framework. It is a set of patterns extracted from production Drupal projects.

## What's here

### Documentation

| Doc | Topic |
| --- | ----- |
| [00-overview](docs/00-overview.md) | Scope, audience, when to use this vs. Migrate |
| [01-design-principles](docs/01-design-principles.md) | Pipeline structure, separation of concerns, dependency injection |
| [02-idempotency](docs/02-idempotency.md) | Preventing duplicates on re-run — three strategies with trade-offs |
| [03-validation-and-errors](docs/03-validation-and-errors.md) | Row-level failures, abort thresholds, structured error output |
| [04-logging-and-observability](docs/04-logging-and-observability.md) | PSR-3, structured context, run IDs, progress tracking |
| [05-mapping-and-normalization](docs/05-mapping-and-normalization.md) | Field mapping, type coercion, null handling |
| [06-performance](docs/06-performance.md) | Streaming, batch processing, N+1 queries, entity cache resets |
| [07-drush-and-queues](docs/07-drush-and-queues.md) | Drush commands, Queue API workers, retry strategies |
| [08-testing](docs/08-testing.md) | Unit, kernel, and functional testing — what to test at each layer |
| [09-example-schemas](docs/09-example-schemas.md) | CSV and JSON schemas, field mapping tables, SQL ID map |

### Reference implementation

- [examples/minimal-importer](examples/minimal-importer/) — a fully annotated CSV → Drupal node importer: streaming parser, validator, mapper, idempotent upsert, structured result object

## Requirements

- PHP 8.1+
- Drupal 10+
- Drush 12+

## Who this is for

Backend developers building custom import modules on client projects.

This is not a copy-paste module. It is meant to be read, understood, and adapted. If you copy it without understanding the idempotency strategy, the first re-import will tell you why that matters.

## License

MIT — see [LICENSE](LICENSE).
