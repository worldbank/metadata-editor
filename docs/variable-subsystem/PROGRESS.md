# Progress

Last updated: **2026-11-01**. Nothing on `develop-variables` is committed yet.

## Where things stand

| Area | State | Evidence |
|---|---|---|
| DB model, `Variable_service`, upgrade CLI | built | plan §15.2 |
| Vue UI (paged grids, field-level save) | built, not manually tested | plan §15.3; test-plan §3 M1–M7 not run |
| FastAPI frequency rules (skip, never trim) | built, on FastAPI `develop` | baseline B→C |
| Import + JSON/DDI export | **matches legacy** except F-08 (precision) | baseline C→A, 7 fixtures |
| Edits + recompute | **fixed** F-02, F-03, F-04 | A22, A22B, A22C pass |
| Missing values end to end | **new model, slice 1 built** (`variable_missing`, data_version 3): fixed F-01, F-06, F-07, F-10 (invalrng), F-19, F-20, F-21, F-22, F-23. Open: UI (F-25, F-26), FastAPI (F-18, F-09, F-27), F-24 | missing-values-model.md §8; A15, A17, A44 pass; A23 only F-18 |
| Duplicate file / project / version | duplicate file **broken** (F-05); others untested | A16 |
| Lock, permissions, v1 guard | lock **fixed** for variable writes (F-16, A33); groups / data files open (F-32); permissions untested; v1 guard open (F-17) | review P0-6, P0-10 |
| Upgrade 1 → 2 on real data | not rehearsed | test-strategy §4.5 |
| Release blockers | 14 P0 items in review-checklist.md; P0-1, P0-4, P0-8, P0-9 ticked. **New ops step:** `migrate/latest` + `migrate_variables/all` (2 → 3) | |

Automated results now:

| Suite | Pass | Fail | Notes |
|---|---|---|---|
| Scenarios A1–A4, A6–A9, A11–A13, A15, A17, A22, A22B, A22C, A23, A44 | 18 | 0 | |
| Scenario A16 | 0 | 1 | F-05 (duplicate data file) |
| Scenario A33 (lock) | 1 | 0 | writes DB directly to lock |
| Unit `Variable_missing_test.php`, `Variable_value_key_test.php`, `Data_dictionary_csv_test.php` | all | 0 | |
| Scenarios A5, A10, A14 | — | — | write DB / site config directly; disposable DB only |
| Baselines B→C / C→A / B→A | — | — | unexplained: 2 / 0 / 2 (all D-01); ledger L-11 (`.a`), L-12 (DDI invalrng) added |
| FastAPI pytest | 161 | 1 | + 2 collection errors (F-15); 4 strict xfails left |

## Next steps

1. Decide D-01 … D-05 (FINDINGS.md).
2. ~~F-01~~, ~~F-02 / F-03~~ done 2026-11-01.
3. Missing values: slices 1–3 done. Left: F-24 (CSV NA tokens), F-31 (FastAPI letter inference), column drop after all projects ≥ 3.
4. ~~F-04~~ done 2026-11-01.
4. Add baseline step **S4** (scripted edits + recompute) and **S5** (export DTA/SAV/CSV and re-read) — the steps that would have caught F-01…F-04 in the before/after diff.
5. Write scenarios A33/A34 (lock, permissions) and A42 (v1 guard); fix F-16 / F-17.
6. FastAPI hygiene (F-15): put `tests/` in git, fix the 3 broken tests, then endpoint-level tests (test-strategy §5).
7. Use-case catalogue v1 (test-strategy §3) — routes diff, FastAPI parameter matrix, legacy UI walk.
8. Upgrade rehearsal on a copy of `editor_release3` (test-strategy §4.5).
9. Manual sessions M1–M7 (test-plan §3) once the P0s are closed.

## How to resume

```bash
php tests/Baselines/env.php status                       # FastAPI 8000/8001 up? legacy on which? keys?
cd /Volumes/webdev/metadata-editor-fastapi-before && PORT=8001 HOST=127.0.0.1 ./start.sh   # if 8001 is down
php tests/Scenarios/run.php A1 A2 A3 A4 A6 A7 A8 A9 A11 A12 A13 A16 A22 A22B A22C A23   # needs FastAPI 8000 + a worker
php tests/Baselines/snapshot.php A && php tests/Baselines/diff.php B A                  # after any change
```

A worker for scenario runs: `php index.php cli/worker/run --poll-interval=2` (`snapshot.php` starts its own). Keys live in `tests/Scenarios/config.local.php` and `tests/Baselines/envs.local.php` (both gitignored). B is recorded; re-record it only if fixtures change (`env.php use B`, `snapshot.php B`, `env.php use C`).

## Log

### 2026-11-01 (F-16 lock)
- Lock enforced on all variable writes (service guard + model delete / reorder + create before validation); 409 `PROJECT_IS_LOCKED`. New scenario A33. Found F-32 (groups / data-file endpoints). Commits now made without Claude attribution and never pushed (user preference).

### 2026-11-01 (commits, F-04)
- Commits: FastAPI `feature/missing-values` 31ea32e (src only; FastAPI `tests/` still gitignored, F-15). Editor `develop-variables` 07e40557 (111 files: variable subsystem, tests, fixtures, docs). Left uncommitted on purpose: `application/config/editor.php` (local storage path, review P0-15), unrelated small edits (Issues label key, create-revision dialog, `Project_search` comma, DSD CSV test), credential copies / zips / scratch files (P0-16, P0-17), the 42 MB `PAK_…json` fixture (P0-18), `Rerun_import_microdata` CLI.
- Fixed F-04 (declare float only for numeric variables with Stata letters; declaring all numeric columns broke text dates — caught by the strengthened A22C).

### 2026-11-01 (missing-values model, slice 3 — FastAPI)
- FastAPI (uncommitted): `MissingTally` gives frequency rows for declared missing codes (F-18) and `sysmiss_count` (F-09) on full, chunked and CSV reads; SPSS export keeps string-variable codes (F-27). Tests: 3 pinned tests updated to the new contract, 5 added; 161 pass. FastAPI on 8000 restarted.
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
- Fixed F-20 in FastAPI (`metadata-editor-fastapi`, uncommitted): `src/utils/declared_missings.py`; `DataDictionary` (full + chunked reads, `var_invalrng`), `DataDictionaryCsv` and `ExportDatafile` accept ranges. Tests: `tests/test_declared_missings.py` (new), `test_missing_values_fixtures.py` (2 xfails removed, range-by-caller and chunked tests added). FastAPI on 8000 restarted to load it.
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
