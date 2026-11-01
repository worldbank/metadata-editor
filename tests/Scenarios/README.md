# Variable scenario tests (A1–A44)

Black-box tests against a **running editor** and its API. They create throwaway projects, then delete them.

## Setup

```bash
cp tests/Scenarios/config.local.php.example tests/Scenarios/config.local.php
```

Edit `base_url` (include `index.php` if that is how the app is served) and `api_key`.

Or:

```bash
export EDITOR_API_URL='http://localhost/index.php'
export EDITOR_API_KEY='your-key'
```

`config.local.php` is gitignored. Do not commit keys.

Fixture: `tests/fixtures/MICRODATA_TEST_PROJECT` (packager export: JSON, DDI, `.dta`).

## Run

```bash
php tests/Scenarios/run.php
php tests/Scenarios/run.php --record    # write/update A2 golden
php tests/Scenarios/run.php A1 A2
php tests/Scenarios/run.php A5 A6 A7 A8 A9 A10
```

| ID | What it does |
|---|---|
| A1 | Create empty microdata project; export JSON + DDI |
| A2 | Import the fixture zip; assert 49 vars, `urbrur` freqs/labels/derived percent, weights, assembled export contract; **spot checks** on `urbrur`, `bank`, `bedrooms`, `hhsize`, `hhweight` (pinned freqs + summary stats on 8000 rows); unique DDI IDs. Full JSON golden only with `--record` (not required for pass) |
| A3 | Import fixture; migrate; change `urbrur` label via table-backed save; export — categories/frequencies unchanged |
| A4 | Import fixture → export JSON → new project `import_metadata` → exports match when normalized |
| A5 | New projects start at the current `data_version` (3; migrate skips). Empty and fixture projects rewritten to the legacy blob layout (v1): `pending` lists them; dry-run leaves v1; migrate copies 49 vars, bumps to v2, logs an `ok` JSONL event; remigrate skips; export core unchanged. Blob plus existing table rows fails `tables_not_empty`, stays v1, logs `failed`; `force` succeeds |
| A6 | After migrate, `GET /api/variables/{sid}/{fid}` is rows only (`category_count`, no `var_catgry`); `offset`/`limit`/`q`; `is_weight=1` returns weight-flagged vars only (e.g. `hhweight`) |
| A7 | After migrate, documentation POST updates docs only; `var_catgry` in body ignored |
| A7b | After migrate, change case on `labl` only — categories/frequencies unchanged |
| A8 | After migrate, categories/frequencies/stats endpoints; PATCH label keeps frequencies |
| A9 | After migrate: `POST …/batch` docs; `POST …/categories/copy-to` (freqs unchanged); batch sum-stats |
| A14 | Over-max frequency list refused whole; Option A leaves `freq` off; re-persist (simulated refresh) leaves skip state unchanged |
| A15 | Upload `tests/fixtures/microdata/stata_extended_missings.dta` via `import_microdata`; wait for the job; `q_ext` stats exclude `.a/.b/.c`, `var_invalrng` = a/b/c, freqs and labels; Stata export request carries `missings` and the `.a` label; export job finishes. Needs FastAPI and a job worker, otherwise SKIP |
| A16 | After migrate, duplicate F1; `POST …/spread/matches` finds `urbrur` in the copy; `POST …/spread` with group `info` copies the label and leaves `category_count` unchanged |
| A17 | Upload `spss_user_missings.sav`: `q2` 8/9 and `inc` range −9..−1 + 999 declared in the file are excluded (vald 140 / 180) and flagged; whole-file recompute keeps them (range part fails until F-21); `.sav` export request carries 8/9. Needs FastAPI + worker |
| A33 | Lock the project (DB): 16 variable writes (documentation, missing values, create, categories x4, spread, batch, move, order, change case, rename, batch sum-stats, recompute, delete) are refused with `PROJECT_IS_LOCKED` and the export is unchanged; unlocked, the same requests succeed |
| A44 | Import `tests/fixtures/ddi/edge_cases_ddi25.xml`: `<invalrng>` items / ranges and `catgry@missing` become declarations; DDI export writes `<invalrng>` and `missing="Y"`; re-import gives the same declarations |
| A22 | Upload `stata_extended_missings.dta`; edit `q_num_miss` (label, question, notes, `is_key`, weight, hide mean, category label + description, add code 7, delete code 2); **whole-file** recompute (`generate_summary_stats_queue` + status poll, the UI path). Every user edit must survive; weighted stats appear; stale cleared. Needs FastAPI + worker |
| A22B | Same edits; **per-variable** recompute (`generate_summary_stats_variable`, R/Python path). Same expectations |
| A22C | Weight `q_ext` (has `.a/.b/.c`) by `wgt`; whole-file recompute must succeed |
| A23 | Declare 98/99 missing on `q_num_miss` → `var_invalrng`, `is_stale`, recompute (vald 150 / invd 50 / mean 2), missing codes keep their frequencies, Stata export request `missings` for `q_num_miss` and `q_ext`, exported frequencies never sum past the case count (Sysmiss double count), un-marking 98 drops it, deleting the `.a` label keeps `.a` missing. Reports every problem in one run |

`--record` writes `tests/Scenarios/golden/A2-export.json` (normalized snapshot for manual diff). A2 does **not** compare to that file during normal runs; use **A4** for round-trip export equality.

A5 and A10 write to the editor database directly (`scenarios_db`, read from `application/config/database.php`) to build legacy projects, so they must run against the same DB as the editor. A10 migrates through `POST /api/editor/migrate_variables/{sid}`.

Project upgrade CLI (also used by A5):

```bash
php index.php cli/migrate_variables/pending                    # projects below the current data_version
php index.php cli/migrate_variables/all [dry-run] [force]      # writes run-{id}.json summary; exit 1 if any failed
php index.php cli/migrate_variables/project/{sid} [dry-run] [force]
php index.php cli/migrate_variables/failed                     # last result per project from the log, still pending
```

`editor_projects.data_version` is the per-project storage layout: 1 = variable blob, 2 = variable tables. New projects are created at `Editor_model::PROJECT_DATA_VERSION`. Readers never check it; projects must be upgraded before use. Each step runs in one transaction and bumps the version only on success, so a failed project stays at its old version and is retried by the next `all`.

- Log: `{storage_path}/data-migrations/data-migrations.jsonl`, one JSON object per line (`ts`, `run`, `event` = start/ok/failed, `sid`, `from`, `to`, `dry_run`, `ms`, `reason`, counts, `diffs`). Append-only and advisory; the database is the source of truth.
- Lock: `data-migrations.lock` in the same folder. A second run (CLI or API) fails with `DATA_MIGRATION_LOCKED`.
- Failure reasons: `tables_not_empty` (variable already has table rows; rerun with `force` to overwrite them from the blob), `verify_diff` (assembled output differs from the blob; rolled back), `exception` (for example `VARIABLES_BLOB_DECODE_FAILED`, which notes when the blob was truncated at the column size limit).
- Run the upgrade in maintenance mode: an edit made to a legacy project while it migrates can be lost.

## Notes

- Each run uses a new `idno` so it does not collide with the project you exported from.
- Cleanup is `POST /api/editor/delete/{sid}`. If a run is killed, a leftover `Scenario test scen-…` project may remain.
- FastAPI is not required for A1–A14 (frequencies are already in the JSON).
- A15 needs FastAPI (`.venv/bin/python -m uvicorn main:app --port 8000` in the FastAPI repo) and a worker (`php index.php cli/worker/run --max-jobs=1 --poll-interval=2`). `SCENARIOS_JOB_TIMEOUT` (seconds, default 180) caps the wait for the import job.
- Catalogue of all test kinds across both repos: `tests/TESTING.md`.
