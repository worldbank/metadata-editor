# Finish plan: variable subsystem to merge-ready (approved 2026-11-10)

## Context

The editor branch `develop-variables` moves microdata variables out of the project metadata blob into tables (`editor_variables` + `doc`, `variable_categories`, `variable_frequencies`, `variable_stats`, `variable_missing`), with `Variable_service` as the single reader/writer, a CLI upgrade 1 → 2 → 3, a new paged variable UI, and FastAPI changes (`feature/missing-values`, `8ff4bb7`) for missing values. Work paused 2026-11-01 (see `docs/variable-subsystem/PROGRESS.md`, `FINDINGS.md`).

What is **done and proven**: storage, import/export parity with legacy (except precision F-08), recompute keeping user edits, the missing-values model (slices 1–3), lock enforcement on variables (committed) and on groups/data files (F-32, **uncommitted**). 20 API scenarios pass.

What is **not done**: review-checklist P0-2/3/5/7/10–18, all 19 P1 UI regressions, most P2 API/perf items, the §14 manual checklist (74 rows, none run), planned scenarios A18–A42, baselines S4–S6, upgrade rehearsal, FastAPI tests not in git, four product decisions.

Tests now live in a **separate repo** `/Volumes/webdev/metadata-editor-tests` (no commits yet; `editor_root.php` finds the editor; `phpunit.xml`; `Scenarios/run.php` A1–A44 incl. A33B; `Baselines/`; fixtures incl. the 42 MB PAK file; gitignored local configs present). The editor's `.gitignore` now ignores `/tests/`; editor docs still reference `tests/…` paths.

**Finish line (agreed):** merge-ready to `main` = all P0 + all P1 + correctness/compat P2 (P2-2, 4, 5, 6, 12, 13, 14, 15, 28) + test coverage below. Performance P2 (18–26) and the remaining P2 go to a follow-up list in PROGRESS.md. Product decisions handled at a gate (Phase 4) with recommendations.

**Rules:** no Claude attribution in commits, never push (memory `commit-conventions`); never commit `application/config/editor.php`; update PROGRESS.md/FINDINGS.md at the end of each session; "done" = a test shows it.

---

## Phase 0 — Housekeeping (first session)

1. **Commit the tests repo** (`metadata-editor-tests`, branch `main`, first commit): everything not gitignored. Confirm `.gitignore` excludes `config.local.php`, `envs.local.php`, `Baselines/out/`, `oidc.txt`, `vendor/`. Decide the 42 MB `fixtures/microdata/PAK_….json` (P0-18): recommend **exclude** (add to `.gitignore`, keep on disk, note in TESTING.md §5); if a test needs it, derive a ≤2 MB slice.
2. **Commit the pending F-32 work** in the editor (the 18 controller/model/library files + `docs/variable-subsystem/*` edits). Exclude: `application/config/editor.php`, `Project_search.php` comma, create-revision dialog, header/home/nav edits, `Data_structure_csv_import_test.php` (now deleted), `.gitignore` (commit separately as "tests moved to metadata-editor-tests").
3. **Re-point docs** at the new repo: `docs/variable-subsystem/README.md`, `PROGRESS.md` (How to resume commands → `cd /Volumes/webdev/metadata-editor-tests && php Scenarios/run.php …`), `test-plan.md`, `test-strategy.md`, `review-checklist.md` P3-4, `missing-values-model.md`. Tests repo: `README.md` says "this repo (`metadata-editor-feature`)" in TESTING.md → fix. Update memory `variable-subsystem-tracker.md`.
4. **Sanity run** to re-establish the baseline: `php Scenarios/run.php A1 A2 A3 A4 A6 A7 A8 A9 A11 A12 A13 A15 A16 A17 A22 A22B A22C A23 A33 A33B A44`, unit tests, `php Baselines/env.php status`. Record results in PROGRESS.md.

## Phase 1 — P0 blockers (each item = fix + test, in this order)

| # | Item | Fix | Test |
|---|---|---|---|
| 1.1 ✅ 2026-11-10 | **F-17 / P0-10** v1 projects export empty variables | One guard `Editor_model::assert_data_version_current($sid)` (uses `project_data_version_context()` `Editor_model.php:745`) throwing `PROJECT_NEEDS_DATA_UPGRADE` (409). Call it in: `api/Editor.php` `json_get`, `ddi_get`, `generate_json_get`, `generate_ddi_get`, `html_get`, `pdf_get`, `generate_pdf_get`, `publish_to_catalog_post`; `api/Jobs.php` `generate_pdf_post`, `publish_to_nada_post`; `api/Datafiles.php` `export_metadata_get`, `batch_export_zip_post`; `api/Data.php` `export_datafile_queue_post`, `validate_export_get`; `api/Variables.php` `export_csv_get`, `export_documentation_csv_get`; `api/Packager.php` (both). Variable **writes** gated through `Variable_service::assert_editable` (same error); reads stay open (the UI is already blocked by the upgrade page and the migrator needs reads). Library-level guards too (`Project_json_writer`, `generate_project_ddi/pdf`, `Datafile_export`, CSV writers, `Html_report`) so job workers and CLI paths are covered. Non-microdata projects unaffected (context returns false). | **A42**: build a v1 project directly in DB (reuse A10's builder), assert every endpoint above returns 409 `PROJECT_NEEDS_DATA_UPGRADE`; migrate; all succeed and JSON has full variables. Disposable DB only (like A5/A10). |
| 1.2 ✅ 2026-11-10 | **F-05 / P0-2** duplicate data file | Rewrite `Editor_datafile_model::duplicate_datafile()` (`:1414-1530`): transaction; copy `editor_variables` rows with `INSERT … SELECT` of `Editor_variable_model::row_fields()` (`:2060`) minus uid/fid/vid; build `$uid_map`; reuse `Variable_service::copy_project_variable_tables()` (`:3023`) after changing its `var_wgt_id` remap to filter by the target uids (not just `sid`); remap weights within the new file; **stop copying `user_missings`**. Same `user_missings` fix in `Project_versions::copy_project_variables` (`:522`). | **A16** passes (extend: categories/freqs/stats/missing/weights of the copy equal the source; source untouched; spread after duplicate). **A31** copy project / **A32** new version: variable tables equal, weights remapped. |
| 1.3 ✅ 2026-11-10 (F-33; other P2-4 items pending) | **F-33 / P2-4** `sequence_post` cross-project | `Datafiles.php:301-345`: load each `row['id']` with `data_file_by_pk_id($id, $sid)` (`Editor_datafile_model.php:923`), 404 if null; wrap in a transaction. Same pass for the other P2-4 items: `user_has_project_access` with `$this->api_user` in `index_delete`, `order_post`, `variable_create_post`; `populate_category_labels_get` → POST (keep GET alias logged deprecated); `generate_summary_stats_variable_post` returns 404 not 403 for unknown project. | **A34** (permissions): view-only key and no-access user against every variable/datafile/group write → 403; `sequence` with a foreign file id → 404 and the foreign row unchanged. |
| 1.4 ✅ 2026-11-10 | **P0-3** partial DDI import reads blob | `Editor_partial_import.php:234-283`: replace `get_variable_by_filename()` + `update_variable_metadata()` merge with `Variable_service::assemble()` of the matched uid, merge the imported fields, write via `update_documentation` / `patch_categories` / `replace_missing` (not a full `persist`). | **A26** partial DDI import on a migrated project: imported fields change, categories/stats/missing values untouched; new variables created. |
| 1.5 ✅ 2026-11-10 | **P0-5** remaining blob readers | `Editor_variable_model::variables_by_name()` (`:1135`) → assemble for microdata; `Variables.php:255` `by_name_post`; `Editor_model::variables()/variable()` (`:1664/:1745`) → delegate to `Editor_variable_model` or delete if unused (`Variable_groups.php:154` only). Audit list from §15.6 (`decode_metadata` paths for translations/non-microdata) → document in FINDINGS as N-nn if safe. | **A37** `by_name` returns full categories/stats on migrated project; grep-based unit check: no `decode_metadata(` call outside the migrator and non-microdata branches (script in tests repo). |
| 1.6 ✅ 2026-11-10 | **P0-7** `persist()` atomic | `Variable_service::persist()` (`:567-636`): `trans_begin/commit/rollback`; check `$this->db->error()` after each write; absent `var_catgry` key = leave categories unchanged (only `[]` clears); `value_key` dedupe → reject with a clear error, not silent drop. | New unit test `Variable_persist_test.php` (needs DB; mark in TESTING.md) + **A38**: payload without `var_catgry` keeps categories; duplicate value keys → 400 with message; forced failure mid-write leaves tables unchanged. |
| 1.7 ✅ 2026-11-10 | **P0-11** duplicate VIDs | `Variable_groups::variable_create_post` ignores client `vid` (mint); add migration `UNIQUE(sid, vid)` on `editor_variables` after a repair CLI `cli/migrate_variables/repair_vids/{sid|all}` (uses `resolve_import_vid`); `assert_vids_unique` gives the list of offending names in the error. | **A41b**: project with duplicate vids → export 409 with names; repair → unique, export OK. Unit: `mint_vid` under a simulated collision retries. |
| 1.8 ✅ 2026-11-10 | **P0-12/13/14** migrator robustness (+ F-40: seed original labels on upgrade, A5) | `migrate_project`: cross-file/stale weight → warn and drop weight (log event), not fail; `--skip-bad` flag: one undecodable blob → log + skip variable (keep name/label), project still upgrades; `force` only for admins in `api/Editor.php:754` (`migrate_variables_post`) — CLI unchanged. | **A41** bad legacy blobs (cross-file weight, dangling weight, invalid JSON, empty blob): upgrade completes with logged events; counts match. **A35** `force` as non-admin → 403. All disposable-DB. |

Checklist ticks: P0-2, 3, 5, 7, 10, 11, 12, 13, 14; P2-4 partially.

## Phase 2 — P1 UI regressions + Playwright

Group by file; one commit per group; each verified by Playwright (new) or an API scenario.

| Group | Items | Files | Verification |
|---|---|---|---|
| Data/state (P1-10 ✅ 2026-11-10) | P1-3 selection by uid not index, survives reload; P1-8 drop stale Vuex `state.variables[fid]` copy / guard `var_format`; P1-10 sequence token on detail fetch, never drop pending saves; P1-16 `table-grid-component` `emitOnSort` default off | `vue-variable-*`, `table-grid-component.js`, store | PW: select → page → reload → selection; rapid open A then B → B shown |
| Grid writes ✅ 2026-11-10 | P1-4 paged categories grid writes to wrong variable (`exitEditMode` index-0, debounce) | `vue-variable-categories-*` | PW: edit label on page 2, switch variable within 500 ms → correct variable; A8 extension |
| Bulk ✅ 2026-11-10 | ✅ P1-1 (2026-11-10) batch sum-stats needs `interval_type` in compact rows (`Variable_service::list` add it); P1-2 bulk edit only sends touched fields; P1-5 bulk save surfaces `{errors:[]}` | `vue-dialog-batch-sum-stats-options-component.js`, list endpoint | **A39** list rows carry `interval_type`; batch with one invalid uid → 207/400 reported; PW bulk dialog |
| Numbers ✅ 2026-11-10 | P1-6 percent across pages (server computes % with `frequency_total`); P1-11 `var_valrng` min/max/decimals in `buildDocumentationPatch` | info pane, `Variable_service::list_frequencies` | **A40** paged frequencies: % sums to 100 over all pages; A7 ext: min/max edit persists |
| Navigation ✅ 2026-11-10 | P1-7 drag to last slot of a page (`before_uid` = first uid of next page); P1-13 prev/next crosses pages, clamp offset, `addVariable` without full scan; P1-12 search keeps `_` (`Editor_variable_model.php:1962`) | list component, `move_variable_in_file` | **A36** move with `before_uid` across pages; A6 ext: `q=a_b`; PW drag |
| Robustness | P1-9 error toasts in `editVariable`, `loadListPage`, `fetchDuplicateNames`, `loadPage`; P1-15 `:key`, cancel timers, `beforeDestroy`, validate page size; P1-17 weight dialog > 500 message + es/fr/uz keys; P1-18 a11y labels/tabindex | Vue components, lang files | PW: kill API → toast shown; keys lint script (missing i18n keys) |
| P1-19 manual pass | run §14 rows F*, V*, C*, X*, G* once after the above | plan.md §14 | tick Now/After columns |

**Playwright suite** (tests repo `ui/`, `npm` + `@playwright/test`, logs in with a local user from `ui/config.local.ts`, gitignored): ~10 specs: open project → variables tab; edit label + save; paged grid edit; bulk sum-stats; drag reorder across pages; missing values add/remove code + range; recompute (needs FastAPI + worker); duplicate names warning; locked project read-only; view-only user. Each spec creates its own project via API (`Scenarios/lib.php` equivalent in TS) and deletes it.

## Phase 3 — P2 correctness / compatibility

| Item | Fix | Test |
|---|---|---|
| P2-2 error codes | map `NOT_FOUND`→404, access→403, lock/version→409 in `MY_REST_Controller` error mapper | A34, A42 assert codes |
| P2-5 / F-08 precision | keep floats as floats in `payload_to_stats` / writers; `json_encode` with `serialize_precision=-1` | Baseline C→A: F-08 diff gone; A2 golden re-recorded with `range.count`/`UNITS` |
| P2-6 / D-03 | per Phase 4 decision | A40 |
| P2-12 `resolve_show_freq` | explicit `show_freq=0/1` wins; only infer when null | **A14b**: untick → recompute → still unticked |
| P2-13 round trip | export `var_wgt_id`, `sum_stats_options`, `variable_categories_source`; skip-list for extra keys | **A27** JSON export → import → export identical incl. these; **A28** ZIP package round trip |
| P2-14 staleness | write `data_changed` / `computed_weight_uid` on data-file replace and weight change; UI shows stale | A23 ext (already asserts stale on missing change) + A22 ext: change weight → stale |
| P2-15 names | uniqueness check in `update_documentation` (per file), truncation → 400 | **A29** rename to existing name → 400; 100-char name → 400 |
| P2-28 delete cascade | `delete_variables` removes group membership | **A32b** delete file → groups have no dangling uids |
| P2-1/3 docs | list default/`detailed` honoured; fix docblocks + `openapi.yaml` + `background/variable-api-r-python.md` | A6 ext |

Deferred (listed in PROGRESS.md "Follow-up"): P2-7, 8, 9 (add ValueKey cases only), 11, 16, 17, 18–27.

## Phase 4 — Decision gate (ask the user when reached; recommendations)

| ID | Question | Recommendation | Why |
|---|---|---|---|
| D-01 | FastAPI flips `discrete`→`contin` when a ticked variable exceeds the max frequency limit | **Bug — fix in FastAPI**: measure comes from type/labels, never from whether frequencies were computed | plan §4.1; since F-03 only first upload is affected, so the fix is small; legacy data unaffected |
| D-02 | CSV / unlabelled discrete variables get frequencies by default? | **Keep opt-in** | identical to legacy and old FastAPI (N-01); default-on floods ID columns; document in UI tooltip |
| D-03 | Percent denominator | **Keep all listed cases incl. missing codes** (today, = legacy, DDI convention shows missing rows); add nothing now | changing it is a visible diff for every published study; can add a "valid %" column later |
| D-05 | FastAPI sync `/data-dictionary` | **Keep, but route through the same code as the queue** (fix F-13) | third-party R/Python users may call it; two answers for one file is worse than either |
| D-08 | `show_missing` vs `show_invd` | **done** in slice 3 (Statistics rows) — close | FINDINGS F-25 |

Each decision gets a pinning test (A14 / A40 / FastAPI pytest).

## Phase 5 — Test coverage completion

### 5.0 Method: how we know the tests cover every use case

The scenario list below was derived from the existing docs. To catch what those docs forgot, build a **traceability matrix** (`metadata-editor-tests/COVERAGE.md`) whose rows come from five *independent* enumerations of the system, not from memory, and whose columns are the tests. A row without a test is a gap; the matrix is reviewed at the end of every phase.

| Enumeration | How the rows are produced (mechanically where possible) | Row shape | Expected count |
|---|---|---|---|
| **E1 API surface** | Script `tools/list_routes.php`: every `*_get/_post/_put/_delete` method in `api/Variables.php`, `api/Datafiles.php`, `api/Data.php`, `api/Variable_groups.php`, export/publish/migrate routes in `api/Editor.php`, `api/Jobs.php`, `api/Packager.php`, and `cli/Migrate_variables.php` commands | route × {happy path, view-only key, no-access user, locked project, v1 project, bad input} | ~70 routes × 6 |
| **E2 UI actions** | Grep the Vue variable components for every HTTP call (`axios`, `$http`, `fetch`) and every user-triggered method (`@click`, `@change`, `@input`, drag handlers) in `vue-variable-*.js`, `table-grid-component.js`, batch/weight/spread dialogs | action → the API route(s) it hits → Playwright spec or scenario | ~60 |
| **E3 Data shapes** | test-plan.md §1 matrix (Stata S1–S18, SPSS P1–P9, CSV C1–C2, DDI D1–D4, JSON J1–J2) | fixture case × operation {upload, recompute, edit, export .dta/.sav/.csv, export JSON/DDI, round trip} | ~35 × 6 |
| **E4 Lifecycle & state** | Hand list, reviewed once with the user: project {create, import JSON/DDI/ZIP, partial import, upgrade 1→2→3, copy, new version, lock/unlock, delete, publish}; data file {add, replace, duplicate, reorder, delete}; variable {create, edit doc, edit categories, edit missing, move, spread, batch, recompute file, recompute one, delete}; groups {add/remove members, rename, delete file with members} | event × invariant (below) | ~30 |
| **E5 Table writers** | Grep every method that writes `editor_variables`, `variable_categories`, `variable_frequencies`, `variable_stats`, `variable_missing`, `variable_categories_source`, `editor_variable_groups*` (`$this->db->insert/update/delete/replace/query` on those tables) | writer → test proving it preserves what it does not own | ~25 |

**Invariants every E4/E5 row is checked against** (these are the "nothing breaks" guarantees; each has a reusable assertion helper in `Scenarios/lib.php`):
1. *Edits survive data operations*: label, question, notes, `is_key`, weight, `show_*`, category labels/descriptions, missing declarations unchanged after recompute (file / variable), data-file replace, duplicate, copy, version, upgrade.
2. *Export = import*: JSON export → import → export identical (normalized); same for ZIP and DDI (modulo documented DDI losses).
3. *Legacy parity*: for the same fixture, feature export = legacy export except ledger entries (Baselines B/C/A).
4. *Upgrade preserves export*: a v1/v2 project's export before upgrade = after upgrade.
5. *Counts add up*: frequencies + declared missing + sysmiss = N; percent sums to 100 over all pages.
6. *Nothing partial*: a failing write leaves every table as before (transactions).
7. *Access*: view-only / no-access / locked / v1 → refused with the documented code; nothing on disk or in DB changed.

**Mechanical checks (run in CI-style by `php tools/coverage.php`)**:
- `Scenarios/lib.php` and the Playwright request logger record every `method + route` hit during a full run → `out/routes-hit.json`; `coverage.php` diffs it against `list_routes.php` output and prints untested routes (E1 happy path). Target: 0 untested routes in the variable/datafile/group/export set.
- For E1 negative cells, scenario A34 (permissions), A33/A33B (lock) and A42 (v1) are *table-driven*: they iterate the route list from `list_routes.php`, so a new route is automatically tested or explicitly whitelisted.
- E5: `tools/table_writers.php` greps writers and checks each method name appears in at least one test file; prints the rest.
- E3: `COVERAGE.md` grid is maintained by hand but `coverage.php` asserts every fixture file in `fixtures/` is referenced by at least one scenario.

**Review cadence**: at the end of Phases 1, 2, 3 and 5 run `coverage.php`, paste the gap list into PROGRESS.md, and either write the test or record in FINDINGS.md why it is accepted (`N-nn`). The matrix also doubles as the "did we forget a task" list: any route/action/writer without a passing test is, by definition, unfinished work.

### 5.1 Unit (no DB), tests repo root, add to `phpunit.xml` suite `Variables`
`Variable_payload_mapping_test.php` (`payload_to_doc/stats/row` round trip, skip list), `Variable_assemble_test.php` (`assemble_from_parts`, `frequency_total`), `Variable_show_freq_test.php` (`resolve_show_freq` matrix incl. P2-12), ValueKey extra cases (`-0`, `1e3`, NBSP, `.A`, `"."`), `Variable_missing_test.php` keep; JS `Paged_grid_util_test.js`.

### 5.2 Scenarios (tests repo `Scenarios/run.php`)
Write the unwritten IDs from test-plan.md: **A18–A21** data-file import shapes (CSV leading zeros F-12 pinned as known, SPSS P4/P7/P8, wide file), **A24/A25** DDI round trips (extend A44), **A26–A30** JSON/ZIP/partial round trips, **A31/A32** copy/version/delete, **A34/A35** permissions, **A36–A40** paging/contract, **A41/A42** upgrade. Mark DB-direct ones (A5, A10, A14, A33, A41, A42) with a `--db` flag so the default run skips them; add a `make`-style `run.php --all --db` for the disposable DB. Refresh A2 golden once P2-5 lands (P3-1).

### 5.3 Fixtures to add (test-plan §1 matrix)
Stata S15–S18 (shared label set, latin-1, long labels, wide file — generate with `make_frequency_limits_fixture.py` style script in FastAPI repo), SPSS P4/P7/P9 (`LO THRU`, string "NA" missing, multiple response), JSON J2, CSV C2.

### 5.4 Baselines
Implement S4 (edits + recompute driver per editor), S5 (export DTA/SAV/CSV → re-read through FastAPI → compare dictionary), S6 (legacy DB copy upgraded 1→3, export before/after identical modulo ledger). Record B (needs legacy API key for S2/S3 — ask), C, A; ledger entries for every intended diff; **D-01 resolved** so no unexplained diff remains.

### 5.5 Upgrade rehearsal
Copy of `editor_release3` DB → `migrate/latest` → `migrate_variables/all dry-run` → `all` → `pending` = 0 → export 10 representative projects before/after and diff (reuse `Baselines/diff.php`). Record timing and memory (feeds P2-20 follow-up).

### 5.6 FastAPI
Un-ignore `tests/` in `metadata-editor-fastapi` (F-15), fix the `/tmp/test.sav` test and 2 collection errors, add endpoint tests for `/data-dictionary-queue` with the editor's exact payload shapes (contract test, test-strategy §5), `/version` returns the real version (F-14) and the editor logs a mismatch warning (handshake lite, P2-27).

### 5.7 Manual
Run plan §14 (74 rows) once at the end of Phase 2 and once before merge; M1–M7 sessions from test-plan. Tick in plan.md.

## Phase 6 — Pre-merge hygiene and deploy

1. P0-15 revert `application/config/editor.php` to committed values (keep local copy outside the repo). P0-16 delete `auth copy*.php`, `application.zip` (secrets: rotate the OIDC client secret if it ever left the machine). P0-17 remove junk list from the checklist (or add to `.gitignore` where they are local tools). P0-18 done in Phase 0.
2. Drop-old-columns SQL (`install/schema-drop-variable-metadata-later.sql` + `missing_codes`, `is_missing`, `user_missings`) stays **unrun**; add a CLI `migrate_variables/verify_no_blob_readers` note instead. Deferred to after all environments ≥ 3.
3. Update `plan.md §15`, `review-checklist.md` ticks, `FINDINGS.md`, `PROGRESS.md` (follow-up list), `CHANGELOG.md`.
4. Deploy order (unchanged): FastAPI `feature/missing-values` with the editor; `cli/migrate/latest`; `cli/migrate_variables/all` in a maintenance window; `pending` = 0.
5. Merge: `develop-variables` → `develop` → `main` is the user's call; never pushed from here.

## Session cadence
Each session: start with `PROGRESS.md`, pick the next unticked row above, finish fix + test, run the full scenario set + unit tests, update PROGRESS/FINDINGS, commit (no attribution, no push). Target granularity: one checklist item or one scenario group per commit.

## Verification (end-to-end, before calling it merge-ready)
- Tests repo: `./vendor/bin/phpunit` green; `php Scenarios/run.php` (default set) all pass; `php Scenarios/run.php --db` on the disposable DB all pass; `npx playwright test` green against the local feature editor with FastAPI :8000 + worker.
- Baselines: `php Baselines/snapshot.php A && php Baselines/diff.php B A` → every diff has a ledger entry.
- FastAPI: `.venv/bin/python -m pytest` green with no ignores.
- Upgrade rehearsal report in `Baselines/out/` shows 0 failed projects and identical exports.
- plan.md §14 all rows ticked; review-checklist P0 all ticked, P1 all ticked, listed P2 ticked.
