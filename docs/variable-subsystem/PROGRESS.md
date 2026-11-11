# Progress

Last updated: **2026-11-01**. Read this first when resuming; then FINDINGS.md.

## Where the code is

| Repo | Branch | Commits (newest first) | Uncommitted on purpose |
|---|---|---|---|
| Editor `/Volumes/webdev/metadata-editor-feature` | `develop-variables` (no remote tracking; never push from here) | `4f98fe8b` lock checks (F-16) · `b083ae8e` recompute with Stata letters (F-04) · `a4de4ce8` variable subsystem + missing-values model + tests + docs | `application/config/editor.php` (local storage path + unrelated settings, review P0-15); small unrelated edits (Issues label key, create-revision dialog, `Project_search.php` comma, DSD CSV test); credential copies, zips, logs, scratch files (P0-16, P0-17); 42 MB `tests/fixtures/microdata/PAK_…json` (P0-18); `cli/Rerun_import_microdata.php` |
| FastAPI `/Volumes/webdev/metadata-editor-fastapi` | `feature/missing-values` (from `develop` 70955ff) | `8ff4bb7` SPSS declared missings, missing-code frequencies, `sysmiss_count`, SPSS string missings | `tests/` is gitignored (F-15): new / updated tests live only on disk (`tests/test_declared_missings.py`, `tests/test_missing_values_fixtures.py`); notebooks, job files, notes |
| Tests `/Volumes/webdev/metadata-editor-tests` | `main` (own repo; no remote) | `22ff625` first commit 2026-11-10 (everything except local configs, `Baselines/out/`, the 42 MB PAK fixture) | Moved out of the editor on 2026-11-10. Run every command from that folder; `editor_root.php` finds the editor (`EDITOR_ROOT` env, `editor_root.local.php`, or sibling `metadata-editor-feature`). `tests/` paths in older notes below now mean that repo. |

Commit rules (user): no Claude attribution, never push.

## Where things stand

| Area | State | Evidence |
|---|---|---|
| Storage (variable tables, `Variable_service`, upgrade CLI 1 → 2 → 3) | built | plan §15; local v2 projects upgraded to 3 |
| Import + JSON / DDI export | matches legacy except F-08 (min/max / weighted freq precision) | baseline C→A |
| Edits + recompute | fixed (F-02, F-03, F-04) | A22, A22B, A22C |
| Missing values (codes, ranges, Stata .a–.z, SPSS user missings) | **done** — model slices 1–3 (backend, UI, FastAPI); UI verified by the user | missing-values-model.md §8; A15, A17, A23, A44 |
| Variable editor UI | built; right column = categories grid (labels, Value / Label filters) → Missing values section → Variable information | user-verified 2026-11-01 |
| Project lock | **done** — variable writes (F-16), groups and data-file endpoints incl. files on disk (F-32) | A33, A33B |
| Duplicate data file / copy project / version | **done** — full copy of variable tables in one transaction (F-05); copy project fixed (F-34) | A16, A31, A32 |
| v1 (un-upgraded) projects | **done** — exports, publish, reports and variable writes refused with 409 `PROJECT_NEEDS_DATA_UPGRADE` (F-17, P0-10) | A42 |
| Permissions (view-only, no access) | **tested** — all 33 writes refused, nothing changes; codes are 400 not 403 (P2-2) | A34 |
| Upgrade on real data | rehearsed only on 4 local projects (2 → 3) | test-strategy §4.5 |
| Review blockers | P0-1, 4, 6, 8, 9 done; **open:** P0-2, 3, 5, 7, 10–18 | review-checklist.md |
| Cross-project write | **fixed** (F-33) | A34 |

## Automated results (2026-11-01)

| Suite | Result | Notes |
|---|---|---|
| Scenarios A1–A4, A6–A9, A11–A13, A15, A17, A22, A22B, A22C, A23, A33, A33B, A44 | 20 pass | need FastAPI on 8000 + a worker |
| Scenario A16 | fail | F-05 |
| Scenarios A5, A10, A14 | not run | write DB / site config directly; disposable DB only |
| Unit `Variable_missing_test.php`, `Variable_value_key_test.php`, `Data_dictionary_csv_test.php`, `Blob_readers_test.php` | pass | `php <file>` (no DB) |
| Baselines B→C / C→A / B→A | only D-01 unexplained (2 items) | ledger L-01 … L-14, F-31 tags |
| FastAPI pytest | 161 pass, 1 fail (F-15 `/tmp`), 2 collection errors, 4 strict xfails | `.venv/bin/python -m pytest --ignore=tests/test_stata_underscore_export.py --ignore=tests/test_timeseries_chart_year_gaps.py` |

## Next steps (in order)

The full route to merge-ready is **finish-plan.md** (approved 2026-11-10): Phase 0 housekeeping → Phase 1 P0 blockers (the list below) → Phase 2 P1 UI + Playwright → Phase 3 P2 correctness → Phase 4 decision gate → Phase 5 coverage matrix → Phase 6 hygiene. Tick phases there; keep this list as the immediate queue.

1. ~~F-17 / P0-10~~ done 2026-11-10 (A42).
2. ~~F-05 / P0-2~~ done 2026-11-10 (A16, A31, A32; found and fixed F-34).
3. ~~F-33~~ done 2026-11-10 (A34). Rest of P2-4 still open: `populate_category_labels_get` writes on GET, `generate_summary_stats_variable_post` leaks project existence, no batch-size caps.
4. ~~P0-3 partial import~~ done 2026-11-10 (A26). ~~P0-5 blob readers~~ done 2026-11-10 (A37, `Blob_readers_test.php`). ~~P0-7 atomic `persist()`~~ done 2026-11-10 (A38). ~~P0-11 duplicate vids~~ done 2026-11-10 (A41B). ~~P0-12…14 upgrade edge cases~~ done 2026-11-10 (A41, A35; F-40, F-42). **Phase 1 complete** — next is Phase 2 (P1 UI + Playwright) per finish-plan.md.
4b. **Later review:** D-09 (DDI documentation import replaces missing values; a DDI with none clears them) — user wants to look at it again with scenario A26.
5. **Hygiene P0-15…18** before any merge: local config, credential copies, junk files, 42 MB fixture.
6. Decisions **D-01** (interval flip; plan §4.1 says bug), D-02, D-03 (percent denominator), D-05.
7. Missing values leftovers: **F-24** (CSV NA tokens), **F-31** (letter inference), drop old columns once all projects ≥ 3.
8. FastAPI hygiene **F-15** (version `tests/`, fix 3 broken tests), endpoint tests (test-strategy §5).
9. Baseline steps S4 (edits + recompute) and S5 (export + re-read); upgrade rehearsal on a copy of `editor_release3`; manual sessions M1–M7.

## How to resume

**Services**

| What | Where | Start |
|---|---|---|
| Editor (feature) | Apache: `http://localhost/metadata-editor-feature/index.php` | always on |
| Editor (legacy) | Apache: `http://localhost/metadata-editor-release/index.php` | always on |
| FastAPI current | `/Volumes/webdev/metadata-editor-fastapi` on :8000 (branch `feature/missing-values`) | `cd … && HOST=127.0.0.1 PORT=8000 ./start.sh` (`./stop.sh`) |
| FastAPI before (pinned `ac543ee`) | `/Volumes/webdev/metadata-editor-fastapi-before` on :8001 (git worktree; README-BEFORE.md) | `cd … && HOST=127.0.0.1 PORT=8001 ./start.sh` |
| Job worker (per editor) | — | `php index.php cli/worker/run --poll-interval=2` (`snapshot.php` starts its own) |

```bash
cd /Volumes/webdev/metadata-editor-tests
php Baselines/env.php status                                  # FastAPIs up? legacy on B or C? keys present?
php Scenarios/run.php A1 A2 A3 A4 A6 A7 A8 A9 A11 A12 A13 A15 A16 A17 A22 A22B A22C A23 A33 A33B A44
php Baselines/snapshot.php A && php Baselines/diff.php B A   # after a change; report in Baselines/out/
```

**Local-only files (gitignored / git-excluded; keep them)**

| File | Holds |
|---|---|
| `metadata-editor-tests/Scenarios/config.local.php` | editor URL + API key for scenarios / env A |
| `metadata-editor-tests/Baselines/envs.local.php` | URLs + legacy API key for envs B / C |
| `application/config/production/config.php` | `sess_cookie_name = nadaeditor_feature` (F-30; listed in `.git/info/exclude`) |
| `.claude/launch.json` | optional PHP built-in server on :8091 (needs a scratch router; Apache is simpler) |
| `metadata-editor-tests/Baselines/out/` | recorded snapshots B (keep — true baseline), C, A and diff reports |

**Databases:** feature `nada_editor`, legacy `editor_release3`. Migrations applied locally up to `20261110120000`. Local test project 1664 ("UI check: missing values") is safe to delete. The feature editor shows an "upgrade needed" page (`project_upgrade_blocked.php`) for projects below `data_version` 3 — run `php index.php cli/migrate_variables/project/{sid}` (152k local variables in v1 projects were deliberately not upgraded).

**Deploy order (when it gets there):** FastAPI `feature/missing-values` together with the editor; preview `php index.php cli/migrate_variables/repair_vids` (the next migration renames those vids and adds `UNIQUE(sid, vid)`); `php index.php cli/migrate/latest`; `php index.php cli/migrate_variables/all` (maintenance window); `pending` must be 0.

## Log

### 2026-11-10 (restart, plan, tests repo)
- Resumed after 9 days. Wrote finish-plan.md (phases 0–6, coverage method §5.0) from the review checklist, plan §15, test-plan and FINDINGS; approved by the user.
- Tests moved to their own repo `/Volumes/webdev/metadata-editor-tests` (first commit `22ff625`; PAK fixture gitignored → P0-18 resolved as "keep local"). Editor `.gitignore` now ignores `/tests/`.
- Committed the F-32 work (`f2b2f64c`). Re-pointed tracker docs at the tests repo. Sanity run before any change: 20 pass, A16 fails (F-05) — same as 2026-11-01.
- **Phase 2 started.** Browser tests: Playwright 1.65 + Chromium in the tests repo (`npm run ui`; installed with `NODE_EXTRA_CA_CERTS` = macOS keychain roots because of TLS inspection on this network). `ui/global-setup.js` creates a throwaway site admin (`ui/helper.php`), logs in through the real form, saves the session; teardown deletes the user. Specs import their own fixture project. **P1-1 fixed** (compact rows carry the interval type; spec `batch-sum-stats`), **P1-12 already fixed** (A6 asserts it). **P1-2, P1-5 fixed** (bulk edit sends only what changed — it used to overwrite every selected variable's display options and "is weight"; partial failures are reported; spec `bulk-edit`, 2 tests, both fail on the old UI). **P1-6, P1-11 fixed** (percent over all pages from server totals; min / max read-only; spec `variable-info`). **P1-10 fixed** (spec `open-and-save`): edits while a variable opens or just before leaving it were lost — the debounced save was a bound Vue method without `flush` / `cancel`; one fetch per open; late replies ignored. Index-0 bug in `exitEditMode` (P1-4 part) and page-size clamp (P1-15 part) fixed on the way. **P1-4 fixed** (spec `categories-grid`): the categories grid's save debounce was shared by all grids, so quick edits in two variables lost the first one. **P1-3 fixed** (spec `selection`): the selection is kept by uid across list reloads. **P1-7, P1-13 fixed** (spec `reorder`, A36): drop on a page's last slot stays there (`after_uid`); previous / next cross pages; offset clamped; server names new variables. Flaky `bulk-edit` test fixed (synchronous PHP helpers delay Playwright request events — wait with `waitForRequest`).
- **Paused here 2026-11-10 at the user's request.** Phase 2 left: P1-8 (stale Vuex list), P1-9 (silent failures), P1-15 rest (render perf, `:key`, O(n²) selection), P1-16 (table-grid `emitOnSort`), P1-17 (weight dialog cap / i18n), P1-18 rest (a11y), P1-19 (manual pass). Then Phase 3. Run `npm run ui` (14 pass) and the 34-scenario set before continuing.
- **F-38 fixed** (user asked before Phase 2): `persist()` keeps hidden statistics on update (statistics the user hid were deleted by an API write-back or JSON round trip). Corrected the F-38 description (the "discrete hides by default" reading came from an intermediate P0-7 state). New scenario **A27**. Found **F-43** (JSON export lacks `sum_stats_options`, so a round trip shows hidden statistics again) for Phase 3 / P2-13.
- **P0-12 / 13 / 14 fixed** (plan 1.8): the upgrade decides every per-variable problem before writing — weights outside the file dropped (warning), file / name / vid recovered from the blob (warning), unreadable / unrecoverable / refused variables listed as `bad_variables` (project fails naming them, or `skip-bad` leaves them in the blob and reports them); original labels seeded (F-40, A5 passes again); `force` / `skip_bad` admin-only in the API. New scenarios **A41**, **A35**. Dry run on local project 676: 88 bad rows named, 4 cross-file weights dropped. **Phase 1 (P0 blockers) complete.**
- **P0-11 fixed** (plan 1.7, F-41): migration `20261110120000` repairs duplicate / empty vids in every project (user chose: repair in the migration, log every rename) and adds `UNIQUE(sid, vid)`; insert guard; group create no longer trusts the client's vid; preview CLI `repair_vids`. **Applied locally** (migrations now at `20261110120000`; 363 renames in projects 676, 822, 893, logged in `data-migrations.jsonl`). New scenario **A41B**. Found **F-42** (project 676 has rows without file / name; cannot be upgraded) for plan 1.8. Note: retrying a vid clash inside `persist()`'s transaction is not possible with CodeIgniter (the failed status sticks); a race now fails with `VARIABLE_PERSIST_FAILED`.
- **P0-7 fixed** (plan 1.6, F-39): `persist()` is one transaction checked after every write; partial payloads keep everything they leave out (the variable row included — any update used to reset type / interval / display options / documentation); duplicate codes merged or refused. New scenario **A38** (uses a temporary DB trigger to force a mid-write failure). Found **F-38** (hidden statistics lost when an exported variable is written back; for P2-13). Regression now also runs A10 (upgrade); A5 fails on an older expectation (F-40, upgrade does not seed original labels; same on the old code) — for plan 1.8. An update payload that describes the variable (type, interval or `sum_stats_options`) still rewrites all display flags, as before (A2 / A4 depend on it). Next: plan 1.7 (P0-11 duplicate VIDs).
- **P0-5 fixed** (plan 1.5, F-37): last blob readers on microdata moved to the tables (by-name API, legacy `Editor_model` readers, group variable create); `populate_category_labels` no longer rewrites variables and needs edit access. New scenario **A37** and no-DB guard **`Blob_readers_test.php`** (16 reviewed `decode_metadata` calls; a new one fails the test). Next: plan 1.6 (P0-7 atomic `persist()`).
- **P0-3 fixed** (plan 1.4, F-36): partial DDI import updates existing variables through `Variable_service` per option; nothing else changes. Found and fixed **F-35** (variables ignored unless "data files" ticked). New scenario **A26** (3 imports; against the old code it fails exactly where users would). Next: plan 1.5 (P0-5 blob readers).
- **F-33 fixed** (plan 1.3): `sequence_post` checks every file belongs to the project before writing (404 otherwise), one transaction. New scenario **A34** (permissions; creates throwaway users + keys in the DB): view-only and no-access users refused on all 33 writes, editor of P cannot touch Q. A33 / A33B / A34 now share the write lists (`scenarios_variable_writes`, `scenarios_datafile_writes` in `Scenarios/lib.php`), so a new write added there is tested for lock and permissions.
- Fixed a doc slip from the F-05 commit: the F-33 row in FINDINGS.md had been overwritten by a script placeholder.
- **F-05 fixed** (plan 1.2): `duplicate_datafile` rewritten (all columns + child tables via new `Variable_service::copy_variable_children`, one transaction, files last); project-copy weight remap limited to the copied rows. A16 now compares the whole copy; new **A31** (copy project) and **A32** (new version). A31 found **F-34** (copy project always failed, old bug) — fixed.
- **F-17 fixed** (plan 1.1): `check_project_data_current()` guard in 19 API paths + the export libraries + `Variable_service::assert_editable`; new scenario **A42** (DB-direct). Decision recorded: variable reads are not gated (UI already blocked; migrator needs them).

### 2026-11-01 (F-32 lock on groups / data files)
- Lock refused right after the edit-access check in 18 group / data-file endpoints (`MY_REST_Controller::project_editable_or_throw`, 409 via `project_write_error_code`), plus model / library guards on the writers that touch disk. Exports, CSV generation and validate-export stay open; version copy (`remap_variable_uids`) exempt.
- New scenario A33B (17 writes, snapshot includes groups and files on disk). Without the fix 6 went through, incl. `delete_file` deleting the CSV of a locked project. 20 scenarios pass, A16 only F-05; unit tests pass. Found F-33 (`sequence_post` cross-project). Not committed yet.

### 2026-11-01 (hand-off)
- Removed the Claude attribution from the earlier local commits (history rewritten, never pushed): editor 07e40557 → a4de4ce8, db57dcd9 → b083ae8e, e73ea1ef → 4f98fe8b; FastAPI 31ea32e → 8ff4bb7. File contents unchanged.
- Refreshed this file, README, test docs and the memory notes for a later restart.

### 2026-11-01 (F-16 lock)
- Lock enforced on all variable writes (service guard + model delete / reorder + create before validation); 409 `PROJECT_IS_LOCKED`. New scenario A33. Found F-32 (groups / data-file endpoints). Commits now made without Claude attribution and never pushed (user preference).

### 2026-11-01 (commits, F-04)
- Commits: FastAPI `feature/missing-values` 31ea32e → now 8ff4bb7 (src only; FastAPI `tests/` still gitignored, F-15). Editor `develop-variables` 07e40557 → now a4de4ce8 (111 files: variable subsystem, tests, fixtures, docs). Left uncommitted on purpose: `application/config/editor.php` (local storage path, review P0-15), unrelated small edits (Issues label key, create-revision dialog, `Project_search` comma, DSD CSV test), credential copies / zips / scratch files (P0-16, P0-17), the 42 MB `PAK_…json` fixture (P0-18), `Rerun_import_microdata` CLI.
- Fixed F-04 (declare float only for numeric variables with Stata letters; declaring all numeric columns broke text dates — caught by the strengthened A22C).

### 2026-11-01 (missing-values model, slice 3 — FastAPI)
- FastAPI: `MissingTally` gives frequency rows for declared missing codes (F-18) and `sysmiss_count` (F-09) on full, chunked and CSV reads; SPSS export keeps string-variable codes (F-27). Tests: 3 pinned tests updated to the new contract, 5 added; 161 pass. FastAPI on 8000 restarted.
- Editor: `variable_stats.sysmiss_count` (migration `20261101130000`, applied locally), import from `Sysmiss` rows, JSON / DDI `Sysmiss` from the real count (fallback for old stats), Statistics split rows (F-25).
- Tests: 17 scenarios pass (A23 now passes; A15 checks q_ext sums to 200). Baselines re-recorded (C, A); ledger L-13, L-14, F-31; only D-01 unexplained. Found F-31.

### 2026-11-01 (UI verified)
- User tested the variable editor UI (categories grid, Missing values section, single right column): works.

### 2026-11-01 (UI review follow-up)
- Missing values section: codes and ranges as table rows (no labels). Grid: Missing filter removed (Value / Label filters stay).
- Logouts while editing traced to F-30 (both editors share the `nadaeditor` cookie on localhost); fixed locally with `application/config/production/config.php` (`sess_cookie_name = nadaeditor_feature`, git-excluded). Log in to the feature editor once more.

### 2026-11-01 (slice 2 reworked)
- After review: categories grid = value labels only (Missing column and strip removed); per-column filters (Value, Label) + read-only Missing filter; new **Missing values** section (`vue-variable-missing-values-component.js`) under the grid with codes (+ labels) and ranges; info pane has no missing field; right column is one scrolling section with sticky headers (split bar removed).
- Found and fixed F-29 (slice 1 regression: editor's variable summary lacked `var_invalrng`, so saves could wipe declarations). Guard added to A17. Only test project 1664 hit; restored.
- Tests: 16 scenarios pass, A23 only F-18; unit tests pass. Visual check by user pending.

### 2026-11-01 (missing-values model, slice 2 — UI)
- Info pane: missing ranges editor. Categories grid: Missing column + declared-missing strip. Statistics: honest label for the invalid count. Wrapper syncs `var_invalrng` after grid saves. API extras on categories list / save. Translations en, fr, es, uz (uz English placeholders).
- Verified through the API on test project 1664 (SPSS + Stata files; safe to delete). Regression: 16 scenarios pass, A23 only F-18; unit tests pass. Browser check needs a login in the preview (built-in PHP server on :8091, `.claude/launch.json`).

### 2026-11-01 (missing-values model, slice 1)
- Built the approved model: table `variable_missing` (migration `20261101120000`, `install/schema.mysql-update-variable-missing.sql`, `schema.mysql.sql`), `Editor_variable_missing_model`, rules in `Variable_service`; every reader/writer switched (PATCH, categories, copy-to, persist, persist_computed, assemble, list APIs, stats job, `Datafile_export`, CSV dictionary, DDI import/export, JSON/partial import, project copy). `PROJECT_DATA_VERSION = 3`, upgrade step `migrate_missing_v3`.
- Fixed on the way: JSON and partial import replaced `var_invalrng` with flagged categories only (codes without labels and ranges were dropped).
- Local DB: `migrate/latest` applied; the 4 v2 projects upgraded to 3 (294 declarations, 0 verify diffs, exports match the old columns for all 1,865 variables). v1 projects untouched.
- Tests: new `Variable_missing_test.php`, A44; A13 / A15 / A23 updated to the model; A17 passes fully. Baselines: only D-01 unexplained.

### 2026-11-01 (missing-values model review)
- Inventory of every field, code path and UI place that stores or shows missing information → missing-values-model.md (proposal: one `variable_missing` table with kinds value / range / extended; category flag, `var_invalrng`, frequencies derived; `sysmiss_count` stored; upgrade step 2 → 3; drop `missing_codes`, `variable_categories.is_missing`, `user_missings`). New findings F-25…F-28, decision D-08. No code changed.

### 2026-11-01 (F-20)
- Fixed F-20 in FastAPI (`metadata-editor-fastapi`): `src/utils/declared_missings.py`; `DataDictionary` (full + chunked reads, `var_invalrng`), `DataDictionaryCsv` and `ExportDatafile` accept ranges. Tests: `tests/test_declared_missings.py` (new), `test_missing_values_fixtures.py` (2 xfails removed, range-by-caller and chunked tests added). FastAPI on 8000 restarted to load it.
- Editor: scenario A17 (SPSS upload → recompute → `.sav` export). Baselines C and A re-recorded; ledger gained L-10 (intended) and known-bug tags F-18, F-21; S1 snapshots now record ranges.
- Learned: the legacy editor keeps SPSS ranges in its blob; the feature editor drops them (F-21 is now a regression vs legacy for ranges).

### 2026-11-01 (F-02/F-03, missing-values review)
- Fixed F-02, F-03 (review P0-8, P0-9): new `Variable_service::persist_computed` for existing microdata variables on both recompute paths; per-variable endpoint sends stored weights / missings / dtypes / categorical and checks the lock. A22, A22B pass; A1–A15 unchanged; baseline A unchanged.
- Missing-values review → missing-values-review.md. New F-20 (SPSS user missings ignored on import), F-21 (no range model), F-22 (`a` vs `.a`), F-23, F-24; decisions D-06, D-07.

### 2026-11-01 (F-01)
- Fixed F-01, F-06, F-19 (review P0-1, P0-4): new `Variable_service::missing_codes_by_name` / `missing_codes_for_data_api` and `DataUtils::data_api_missings`; used by the stats job, per-variable recompute, `Datafile_export` (export + validation), `Data_dictionary_csv`. Stale marking on missing-code changes.
- A23 corrected: `.dta` cannot carry numeric missing codes (Stata has only `.`/a–z, legacy behaviour kept); checks `.sav` for 98/99 and Stata validation instead.
- Results: A15 now passes; A1–A13 unchanged; baseline A re-recorded, identical to before (C→A unchanged). Found F-18; F-04 cause identified (not F-01).

### 2026-11-01
- Checked the "CSV / unlabelled get no frequencies" risk: **not a regression** (N-01). Found F-12, F-13, F-14.
- Pinned FastAPI `ac543ee` permanently at `/Volumes/webdev/metadata-editor-fastapi-before`, port 8001.
- Built `tests/Baselines/` (env switch, snapshot S1–S3, diff, ledger). Recorded B, C, A on 7 fixtures. Ledger L-01, L-02, L-06…L-09. Found F-08 regression (precision), D-01.
- Created this folder; moved plan, review checklist, test plan, test strategy and background docs here; added README, PROGRESS, FINDINGS. `.gitignore` now un-ignores `docs/variable-subsystem/` and `tests/Baselines/` (not `envs.local.php`, not `out/`).

### 2026-10-31
- Wrote test-plan.md. Ran the safe scenarios (11 pass, A16 fails).
- Added fixtures: `spss_user_missings.sav` (copy from FastAPI), `ddi/edge_cases_ddi25.xml`, `csv_plain.csv`.
- Added scenarios A22, A22B, A22C, A23 and shared helpers in `tests/Scenarios/lib.php`. Found F-01…F-07, F-09…F-11.

### 2026-10-20
- Code review of `develop-variables` → review-checklist.md (P0-1…P0-18, P1, P2, P3).

### 2026-09-15 → 2026-10-19
- Design agreed and implemented per plan.md slices 0–13 (status in plan §15). FastAPI frequency planning (`99b7979`, 2026-09-26) and relaxed rule (`4bc81bf`, 2026-10-25).
