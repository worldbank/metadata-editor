# Tests

This folder is the **characterization and regression harness** for the variable subsystem work (`docs/variable-subsystem/plan.md`).

We do not have a Docker test stack or a PHPUnit suite for the editor. These tests drive the **running local app** through its public API (same path as the UI, R, and Python clients). They record what the product does **today**, then we re-run them after each slice so export/import/save regressions show up as diffs.

Manual UI checks stay in the plan §14 checklist. This folder covers the exchange loops we cannot afford to break: create, import, export JSON/DDI, and documentation save.

## Layout

| Path | Purpose |
|---|---|
| `fixtures/MICRODATA_TEST_PROJECT/` | Packager export used as seed data: JSON, DDI, `.dta`/CSV, 49 variables (categories, frequencies, weights). Not a live `sid` — tests import a copy every run. |
| `Scenarios/run.php` | API scenarios A1–A44 (full list in `Scenarios/README.md`). Creates throwaway projects and deletes them. |
| `Scenarios/lib.php` | HTTP client, zip, JSON normalize. |
| `Scenarios/golden/` | Normalized export snapshots (A2). Compare after code changes; `--record` updates them. |
| `Scenarios/config.local.php` | Local URL + API key. **Gitignored.** Copy from `config.local.php.example`. |
| `Data_structure_csv_import_test.php` | Standalone helper tests for indicator DSD CSV import (not microdata variables). |
| `Variable_value_key_test.php` | ValueKey (category/frequency join key). No database. |
| `Variable_missing_test.php` | Missing-value rules (canonical codes, `.a`, ranges, declarations → `var_invalrng`, data-API shape). No database. |
| `Baselines/` | Before/after runner: legacy vs feature editor, old vs current FastAPI (`Baselines/README.md`). |
| `fixtures/microdata/stata_extended_missings.dta` | Stata `.a/.b/.c`, numeric 98/99, string letters, leading zeros, date, weight. Used by A15; generated in the FastAPI repo. |
| `fixtures/microdata/spss_user_missings.sav` | SPSS discrete user missings 8/9, missing range −9..−1 plus 999, ordinal, string id, date. Copy of the FastAPI fixture; for A17 (not written yet). |
| `fixtures/ddi/edge_cases_ddi25.xml` | Hand-written DDI 2.5: `catgry@missing`, `invalrng` items and range, leading-zero codes, code not in data, `.a/.b/.c`, UTF-8 labels, same-file / cross-file / dangling `wgt-var`, duplicate var IDs across two files. For A24/A25 (not written yet). |
| `TESTING.md` | Catalogue of every kind of test in the editor and FastAPI repos, how to run each, known gaps. |

## Run

```bash
cp tests/Scenarios/config.local.php.example tests/Scenarios/config.local.php
# set base_url and api_key (do not commit the key)

php tests/Scenarios/run.php
php tests/Scenarios/run.php --record
php tests/Scenarios/run.php A2
php tests/Scenarios/run.php A5
php tests/Scenarios/run.php A6
php tests/Scenarios/run.php A7
php tests/Scenarios/run.php A8
```

Details: `tests/Scenarios/README.md`.

## Scenarios (A1–A8, early set — see `Scenarios/README.md` for A9–A44)

| ID | Purpose |
|---|---|
| A1 | Empty microdata project; JSON and DDI export succeed. |
| A2 | Import the fixture package; 49 variables, `urbrur` labels/freqs, `hhweight` is a weight; DDI IDs unique; golden export. |
| A3 | Change one variable label; **categories and frequencies must not change**. Guards the save path the rewrite will split. |
| A4 | Export JSON → import into a new project → normalized exports match. |
| A5 | Legacy (data_version 1) empty and fixture projects → CLI migrate → data_version 2 and a JSONL log event; remigrate skips; export unchanged; conflict with existing table rows fails until `force`. |
| A6 | After migrate: list API is compact (no `var_catgry`); `limit`/`q` work; unmigrated detailed list still has categories. |
| A7 | After migrate: documentation POST updates `labl`/`var_txt`; poisoned `var_catgry` in body is ignored; frequencies unchanged. |
| A8 | After migrate: categories/frequencies/stats endpoints; PATCH label keeps frequencies. |

FastAPI is not required for A1–A8 (stats are already in the JSON). Use the fixture `.dta` later for upload/recompute tests.

## How this is used as we implement

1. **Now (slice 6):** categories/frequencies/stats table APIs for migrated projects; UI label edits go through PATCH. Gate still off.
2. **After each plan slice:** re-run `php tests/Scenarios/run.php`. A failure is a regression unless we intended a change — then update the golden and note it.
3. **Migrate:** imported projects start at `data_version` 2, so the CLI migrate in A3+ is a no-op check. A5 and A10 build real legacy projects to exercise the upgrade. There is no runtime gate; see `tests/Scenarios/README.md` for the upgrade CLI and log.
4. **Later:** add scenarios for category PATCH, recompute-leaves-labels. Do not wait on a large suite before coding.

## Rules

- Tests **create and delete** projects. Do not hard-code a project id.
- Do not commit `config.local.php` or API keys.
- Normalize before comparing exports: drop `uid` / timestamps / `idno`, sort variables by `name` and categories by `value`.
- New fixtures go under `tests/fixtures/`. Prefer small, committed files over a project that only exists in your database.
