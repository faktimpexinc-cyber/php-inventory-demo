# PHP / MariaDB Inventory Adjustment Demo

**FAKT technical portfolio:** [View the company website demonstration page](https://faktimpexinc.com/phpcode/)

A small, framework-free PHP example prepared with AI assistance for review as a coding sample. It is a newly created, standalone demonstration, not production code or a past client project. All example product and transaction data is fictional. It contains no business records, credentials, external integrations, or private source code.

## What it demonstrates

- Plain PHP 8.1+ and `mysqli`, with prepared statements.
- Transactional stock changes and an auditable movement ledger in InnoDB.
- A SKU row lock to serialize concurrent adjustments.
- Idempotent request keys: accidental retries do not deduct stock twice.
- Validation, bounds checking, rollback, and an isolated integration test.

## Local setup

Use a dedicated empty **test** database on MariaDB 10.6+ and PHP 8.1+ with the mysqli extension. Do not run this against a live inventory database. The schema is intended for a fresh demo database, not an existing production migration.

1. Create a test database and a local database user. Import `sql/001_schema.sql` as the schema owner.
2. Set `DEMO_DB_HOST` (defaults to `127.0.0.1`), `DEMO_DB_NAME`, `DEMO_DB_USER` and `DEMO_DB_PASSWORD` in your local shell using your own development credentials. Never commit credentials.
3. Grant the application account SELECT, UPDATE on inventory and SELECT, INSERT on stock_movements. The integration test also requires INSERT and DELETE on inventory and DELETE on stock_movements; use a separate disposable test account for it.
4. Run:

```sh
php stock.php DEMO-SWITCH-24 -2 example-sale-001
php stock.php DEMO-SWITCH-24 -2 example-sale-001
php tests/integration.php
```

Expected first result for a fresh database:
```json
{"sku":"DEMO-SWITCH-24","delta":-2,"resulting_quantity":10,"replayed":false}
```

The repeated call returns the same quantity with `replayed:true` without a second deduction. A different adjustment with the same key is rejected.

## Verification notes

This sample includes executable integration checks for replay, conflicting keys, overselling, malformed input, unknown SKU, and stock/ledger consistency. **PHP and MariaDB were not available in the preparation environment, so the tests have not been executed.** They should be run locally before presenting the sample as tested. For a concurrency check, invoke identical requests simultaneously on a fresh SKU and confirm one movement is recorded. For production use, add authenticated calling context, monitoring, bounded deadlock retry and an operational migration/backup plan.

A request key uniquely identifies one intended adjustment for one SKU. All stock writers must follow the same locking protocol. This sample does not implement a web API, access control, or external suppliers.
