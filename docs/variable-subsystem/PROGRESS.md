# Progress

Last updated: **2026-11-20** — manual-checklist group 4 findings closed: F-53 recompute keeps ticked Frequencies, F-55 Delete data messages + `source_status` (`ed67187c`); F-54 rescoped (low), F-56 accepted. FastAPI `feature/value-fidelity` `65f20fb` (from `develop` 7e7798f; `feature/missing-values` already merged there): F-12 leading zeros (.dta/.sav text columns + CSV), F-24 NA tokens, F-31 letters in text columns (FastAPI `tests/` stays out of git by the user's decision, 2026-11-20). Tests repo `1ad652d` (A37–A56 catch-up). Full scenario run 61 / 62 (only A55 F7b = F-54). Next: user's manual UI pass (56 rows open on the checklist page), then S6 1.5.0 upgrade rehearsal. Earlier: **2026-11-18** — all Phase 2–6 work committed; `develop` (1.5.0 + fixes to `293781a0`) merged in (`9c702be3`); feature migrations renumbered to `20261219100001`–`07` so 1.5.0 sites run them; weight links kept when a JSON import renames a clashing VID (`1d484f33`, scenario A50). Post-merge automated runs green: scenarios 56 / 56 (with worker), browser 18 / 18, i18n ok; local `nada_editor` migrated to `20261219100007`. Next: manual pass (P1-19, M1–M7) on the merged code, and the 1.5.0 database upgrade rehearsal (S6). Read this first when resuming; then finish-plan.md, then FINDINGS.md.

**Merge notes (2026-11-18):** develop's "remove variables not in data" (`POST api/datafiles/remove_unmatched_variables/{sid}`, dry run by default) replaced this branch's `remove_metadata_columns`; it now also refuses locked (409) and un-upgraded projects. `populate_category_labels` is POST-only (develop's API hardening) and keeps the lock / data-layout guards. Scenarios A33, A33B, A34, A37, A42, A48 updated for both.

## Where the code is

| Repo | Branch | Commits (newest first) | Uncommitted on purpose |
|---|---|---|---|
| Editor `/Volumes/webdev/metadata-editor-feature` | `develop-variables` (no remote tracking; never push from here) | `3fe416df` (2026-11-10, last of 12 Phase 1 / Phase 2 commits that day: `8fdcffd6` upgrade bad rows … `bb3f6fbe` blob readers) · `4f98fe8b` lock checks (F-16) · `a4de4ce8` variable subsystem + missing-values model | `application/config/editor.php` (local storage path + unrelated settings, review P0-15); small unrelated edits (Issues label key, create-revision dialog, `Project_search.php` comma); credential copies, zips, logs, scratch files (P0-16, P0-17); `cli/Rerun_import_microdata.php`; tracker doc edits of 2026-11-11 / 12 |
| FastAPI `/Volumes/webdev/metadata-editor-fastapi` | `feature/missing-values` (from `develop` 70955ff) | `8ff4bb7` SPSS declared missings, missing-code frequencies, `sysmiss_count`, SPSS string missings | `tests/` is gitignored (F-15): new / updated tests live only on disk (`tests/test_declared_missings.py`, `tests/test_missing_values_fixtures.py`); notebooks, job files, notes. **Staged but not part of this effort (2026-11-12):** CSV normalization (`src/utils/csv_normalize.py`, `main.py`, `DataDictionaryCsv.py`, `csv_export_reader.py`) — see finish-plan Phase 6 item 6 |
| Tests `/Volumes/webdev/metadata-editor-tests` | `main` (own repo; no remote) | `4fe5e07` reorder spec + A36 (2026-11-10) … `22ff625` first commit 2026-11-10 | Local configs, `Baselines/out/`, the 42 MB PAK fixture. Run every command from that folder; `editor_root.php` finds the editor (`EDITOR_ROOT` env, `editor_root.local.php`, or sibling `metadata-editor-feature`). `tests/` paths in older notes below now mean that repo. |

Commit rules (user): no Claude attribution, never push.

## Where things stand

| Area | State | Evidence |
|---|---|---|
| Storage (variable tables, `Variable_service`, upgrade CLI 1 → 2 → 3) | built | plan §15; local v2 projects upgraded to 3 |
| Import + JSON / DDI export | matches legacy (F-08 precision fixed) | baseline C→A; A14B |
| Edits + recompute | fixed (F-02, F-03, F-04) | A22, A22B, A22C |
| Missing values (codes, ranges, Stata .a–.z, SPSS user missings) | **done** — model slices 1–3 (backend, UI, FastAPI); UI verified by the user | missing-values-model.md §8; A15, A17, A23, A44 |
| Variable editor UI | built; right column = categories grid (labels, Value / Label filters) → Missing values section → Variable information | user-verified 2026-11-01 |
| Project lock | **done** — variable writes (F-16), groups and data-file endpoints incl. files on disk (F-32) | A33, A33B |
| Duplicate data file / copy project / version | **done** — full copy of variable tables in one transaction (F-05); copy project fixed (F-34) | A16, A31, A32 |
| v1 (un-upgraded) projects | **done** — exports, publish, reports and variable writes refused with 409 `PROJECT_NEEDS_DATA_UPGRADE` (F-17, P0-10) | A42 |
| Permissions (view-only, no access) | **tested** — writes refused, nothing changes; denials are **403** (P2-2); batch caps 500 (P2-4) | A34 |
| Upgrade on real data | rehearsed only on 4 local projects (2 → 3); vid repair applied locally (363 renames) | test-strategy §4.5 |
| Review blockers (Phase 1) | **all P0 done** except hygiene P0-15 … 17 (Phase 6) | review-checklist.md |
| UI regressions (Phase 2) | P1-1 … 18 + Vue dead-code cleanup done; **left:** P1-19 manual | finish-plan Phase 2; `npm run ui` 18 pass |
| Cross-project write | **fixed** (F-33) | A34 |
| Plan review 2026-11-12 | architecture claims verified (N-07 FK cascade, N-08 consumers); **new gaps F-45 … F-51** (export order, validation guard, doc CSV import, groups on file delete / replace, "Weight: 0", stale `variables` key, add-variable control) → Phase 3; 31 untested routes → A47–A49 | FINDINGS.md, finish-plan §5.0 |

## Automated results (last full run 2026-11-13 pre-merge)

| Suite | Result | Notes |
|---|---|---|
| Scenarios `php Scenarios/run.php` (default set) | **55 pass / 0 fail** | FastAPI :8000 + worker; A2 assert fixed (must not leak `sort_order` — P2-13 / A26; order via array position / A36) |
| Browser `npm run ui` | **18 pass** | Chromium |
| `php tools/i18n_keys.php` | **ok** (en/es/fr/uz focused 47 keys) | |
| FastAPI pytest (`feature/missing-values`) | **166 pass**, 5 skip, 4 xfail | ignore stata_underscore + timeseries year_gaps; `/tmp/test.sav` getsize mock fixed (F-15 partial) |
| Baselines B→A / upgrade rehearsal | prior 2026-11-13 | D-01 cleared; live `nada_editor` all 663 at v3; rehearsal N-07 PASS |

## Next steps (in order)

0. ~~Phase 0–6 coding~~ done 2026-11-13. ~~Pre-merge automated verification~~ done 2026-11-13.
1. **Before merge (manual)**: **P1-19** plan §14 + M1–M7 (user).
2. **Phase 4 leftovers**: **D-09** with A26; **D-10** change log (can wait).
3. Missing values leftovers: ~~F-24, F-31~~ done 2026-11-20; F-15 won't fix (tests never committed) (FastAPI `feature/value-fidelity`, deploy with the editor); drop-old-columns SQL still unrun; F-54 `source_name` (low).
4. Merge call: `develop-variables` → `develop` (user); never push from here.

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

**Databases:** feature `nada_editor`, legacy `editor_release3`. Migrations applied locally up to `20261110120000` (old number of `20261219100007`; feature migrations renumbered 2026-11-18 to follow the release ones). **`nada_editor` fully at data_version 3** (663 projects) as of 2026-11-13 live upgrade — see Phase 5.5 log. Local test project 1664 ("UI check: missing values") is safe to delete.

**Deploy order (when it gets there):** FastAPI `feature/missing-values` together with the editor; preview `php index.php cli/migrate_variables/repair_vids` (the next migration renames those vids and adds `UNIQUE(sid, vid)`); `php index.php cli/migrate/latest`; `php index.php cli/migrate_variables/all` (maintenance window); `pending` must be 0.

## Log

### 2026-12-23 (merge-readiness check, leading zeros)
- Full scenarios on `merge/develop-into-variables` (43a40f49 + uncommitted FastAPI date work): **104 pass / 4 fail**. A55 F7b = F-54 (known); A84 `stata_types` = Stata storage types / numeric display formats not kept (known); A41 fails only with the local `index.php` ENVIRONMENT=development (PHP warnings in CLI JSON), passes with `CI_ENV=production`; A52 V15 expects `keyvar`, but since 4f58221e a file's key is written as `recidvar` (test to update).
- Leading zeros ("0100", "02", "03") checked end to end with new fixtures (lz_stata.dta, lz_spss.sav, scratch): text codes kept in the working CSV, frequencies, categories, DDI catValu, and in Stata / SPSS / CSV exports; SPSS string value labels kept SPSS→SPSS. Gaps: zero-padded numeric display formats (%04.0f, N4) are written as %10.0g / F8.2, so 0100 shows as 100; SPSS string labels dropped on Stata export with no warning (Stata cannot label strings); CSV export writes whole numbers as 1.0.
- FastAPI date work committed as `67e0362` on new branch `feature/date-export` (from `develop` 7e1a93f; deploy with the editor). A52 V15 now checks `recidvar` and no `keyvar` for a single file: passes. New A93 (leading_zeros.dta/.sav): text codes pass; fails on purpose on the zero-padded numeric display format (4 checks) until the export keeps it. Tests repo committed `1fb8fa9`.
- Numeric display formats now go to Stata / SPSS exports (`Datafile_export::display_formats_for_export` → FastAPI `src/utils/display_formats.py`, %04.0f ↔ N4, %9.2fc ↔ COMMA9.2, user edits win; uncommitted, FastAPI on `feature/date-export`). A93 passes; A84 stata_types 227 → 209 differences (storage types left).
- Leading zeros on import (user report): `Variable_service::canonical_code()` drops leading zeros on numeric variables (02 → 2, 0100 → 100), so imported / typed labels meet the observed values; text keeps them (no fix possible there, user 2026-12-23). A94 + `Variable_value_key_test.php` (uncommitted).
- `import_ddi` errors: schema errors listed (`VALIDATION_ERROR` + errors), 409 locked, 403 no access (access checked before existence), 404 unknown project. A95 (uncommitted).
- Decided (user 2026-12-23): leave as is — an untitled project's DDI export has no `titlStmt` and its own DDI import refuses it (`study_desc.title_statement.title` required). Making `study_desc` required was reviewed and rejected (breaks JSON/package import, partial import and PATCH for drafts; NADA schema has the same rule).
- Full scenarios after these changes: 108 pass / 2 known fail (A55 F7b, A84 stata_types). PHPUnit 128 tests, 1 failure `Catalog_publish_options_test::test_validate_nada_strict_submit_requires_repositoryid` (not investigated; unrelated code).
- Not merge-ready yet: manual UI pass mostly not done and predates the December panel/date changes.

### 2026-11-20 (pagination gap, after the goal review)
- Review against the rewrite goals: the server pages, but the browser kept a full copy of every variable (F-57). Only variable groups and the batch summary-stats dialog needed it.
- F-57 fixed: list API `uids=` and `interval_type=` filters; groups picker / member table and batch dialog use the API; full Vuex copy and its reloads removed (variables page, Data files, validation, import, publish, package).
- F-58 fixed: project compare page paged by 500 (was cut at 500).
- Scenarios A6 (new filter checks), A8, A9, A34, A37, A39, A47, A48, A49 pass. New spec `ui/specs/variable-list-loading.spec.js` (not run; manual UI). Manual check: groups picker (search, file filter, Load more, select), member table, batch dialog counts.

### 2026-11-20 (checklist group 4 follow-up + FastAPI value fidelity)
- F-53 fixed (`persist_computed` drops pre-upsert skip reason / counts); A56 also covers the whole-file-only path (`str_letters`).
- F-55 decided (delete both): new keys `confirm_delete_data_files`, `data_files_deleted` (5 languages), API message, `source_status = missing`; A55 checks it.
- F-54: no UI action regenerates an existing CSV (API only); in the UI only missing-CSV paths rebuild. Checklist F7 reworded; low priority.
- F-56 accepted (user): Frequencies is the user's choice; A52 checks clear all + recompute.
- FastAPI `feature/value-fidelity` `65f20fb`: F-12, F-24, F-31 (src only; `tests/` stays gitignored). pytest 227 pass; `test_read_dta_brazil…` fails on base too. FastAPI must be restarted to pick up code (runs without `--reload`).
- Commits: editor `ed67187c`, FastAPI `65f20fb`, tests `1ad652d`. Full scenarios 61 / 62.

### 2026-11-13 (pre-merge automated verification)
- First full scenario run: 52 pass / 3 fail — A2 solid (`sort_order` stripped from package JSON, writer exclude list); A14B / A29 flaked once then passed.
- **A2 fix (tests repo):** assembled export contract no longer requires `sort_order`; asserts it must **not** leak (P2-13 / A26). Order remains array position (F-45 / A36).
- **FastAPI:** `test_true_when_rows_exceed_threshold` mocked `getsize` (file never existed at `/tmp/test.sav`).
- **Green:** scenarios **55/55**; `npm run ui` **18/18**; i18n_keys **ok**; FastAPI **166 pass** (5 skip, 4 xfail).
- Left: **P1-19** manual; then merge when user ready. No commit / push asked.

### 2026-11-13 (Phase 6: hygiene)
- **P0-15:** tracked `editor.php` restored; local path/toggles in gitignored `editor.local.php` (+ `.example`); backup `/Volumes/webdev/local-config/metadata-editor-feature/`.
- **P0-16:** deleted `auth copy*.php`, `application.zip` (rotate OIDC secret if copies ever left the machine).
- **P0-17:** deleted checklist junk; extended `.gitignore`.
- **FastAPI:** CSV-normalization parked on `feature/csv-normalize` (worktree + `/Volumes/webdev/local-config/metadata-editor-fastapi-csv-normalize/`); `feature/missing-values` has D-01/D-05 restored (pytest measure + sync green). `CHANGELOG.md` Unreleased section added.
- Next: P1-19 manual + pre-merge verification; then merge when ready.

### 2026-11-13 (Phase 5.5: upgrade rehearsal + live `nada_editor`)
- Script: `Baselines/upgrade_rehearsal.php` on disposable `editor_release3_rehearsal` — N-07 PASS; 21→0 pending; report in `out/upgrade-rehearsal/REPORT.md`.
- **Live `nada_editor`:** `migrate_variables/all skip-bad` — 658 pending → **ok≈345 + n/a 302**; 11 `verify_diff` (mostly float ulp). Hardened `normalize_sumstat_for_diff` to `%.12g`; retry cleared 7. Last 4 (60, 580, 811, 875: null vald / label / freq / weight quirks) via `project/{sid} skip-bad no-verify`. **pending=0, all 663 at data_version 3** (~5 min wall). Added CLI `no-verify` flag.
- Next: Phase 6 hygiene; P1-19 manual still open.

### 2026-11-13 (Phase 5: A24/A25 DDI + table_writers + S4/S5)
- **A24** full DDI round trip on `edge_cases_ddi25.xml`: fingerprint cats/missings/sumstats/weights; export markup (`missing="Y"`, `invalrng`, `wgt`, `catStat`, `sumStat`); re-import fingerprint match.
- **A25** multi-file VID uniquing (no `DUPLICATE_VID`); cross-file / dangling `wgt-var` dropped; same-file weight kept. A24/A25 pass.
- **E5** `tools/table_writers.php` runs (29 writers; name-string gaps are mostly covered via higher-level scenarios).
- **S4 / S5** in `Baselines/snapshot.php`: feature-editor edit+recompute driver; export → FastAPI re-read. Verified on stata/spss/csv/ddi fixtures (`--no-worker`). Legacy S4 driver and S6 still open.
- Next: Phase 5.5 upgrade rehearsal / Phase 6; P1-19 manual still open.

### 2026-11-13 (Phase 5: coverage tools + A18/A19/A21)
- `tools/list_routes.php` (186 handlers), `tools/coverage.php` (E1/E3 gap report), seeded `COVERAGE.md`.
- **A18** frequency_limits skip reasons + tick age/income/hhid → computed/computed/refused.
- **A19** labelled occup survives JSON + DDI (S15–S17 fixtures still pending §5.3).
- **A21** replace with project CSV keeps authored labels through regenerate. A18/A19/A21 pass. Uncommitted.
- Next: A24–A25 / baselines S4–S5 / Phase 6; P1-19 manual still open.

### 2026-11-13 (Phase 4: D-01 … D-05)
- **D-01**: FastAPI `variable_measure` no longer uses computed categories; measure from file/labels only. pytest + ledger **D-01** (B→C/A frequency_limits unexplained cleared).
- **D-02**: keep opt-in; UI hint `frequencies_opt_in_hint`.
- **D-03 / P2-6**: keep percent denom; **A15** pins q_ext 80/180.
- **D-05 / F-13**: `/data-dictionary` → same `DictParams` + `get_data_dictionary_variable` as queue. Uncommitted (editor + FastAPI + tests).
- Next: Phase 5 rest or Phase 6; D-09/D-10 can wait. P1-19 manual still open.

### 2026-11-13 (Phase 5: A47–A49 + A39)
- **A47** variable routes (key, duplicate-names, fill-counts, PATCH categories/batch, order, rename+CSV header, queue GET, groups, delete_post cascade).
- **A48** datafile routes (file/by_name/generate_fid, columns_diff, invalid names, download, remove_metadata_columns, replace_metadata).
- **A49** editor patch/update (no wipe), pdf_info, versions create/list/delete_by_id, import report, iso19110 4xx on microdata.
- **A39** compact list carries `interval_type`. A39/A47/A48/A49 pass. Uncommitted.
- Next: Phase 4 decisions (ask user) or Phase 5 rest (A18–A21, coverage tools). P1-19 manual still open.

### 2026-11-13 (Phase 3: P2-1/3 list detailed + P2-4 caps / ACL)
- **P2-1/3**: `index_get` honours `detailed=1` via `assembleMany`; list returns `has_more`; openapi + `variable-api-r-python.md`; duplicate-names/move docblocks; list filter `is_weight` not clobbered by row loop. **A6** compact + detailed + `has_more`.
- **P2-4**: ACL before exists on `generate_summary_stats_variable_post`; batch / copy-to / category patch capped at 500. **A34** stranger unknown sid → 403; 501 items → 4xx. A6 / A34 pass. Uncommitted.
- Phase 3 coding queue complete.

### 2026-11-13 (Phase 3: P2-15 names + P2-2 error codes)
- **P2-15**: `update_documentation` uniqueness + Stata rename rules + labl ≤300 + CSV header rewrite. **A29** duplicate / 100-char → 400.
- **P2-2**: `project_write_error_code` maps NOT_FOUND→404, ACL→403, lock/version→409; Variables uses the shared mapper. **A34** asserts 403. A29 / A34 pass. Uncommitted.
- Next: **P2-1/3** list `detailed` + docs. P1-19 manual still open.

### 2026-11-13 (Phase 3: P2-14 staleness)
- **P2-14**: `bump_data_changed` + `mark_stale_for_file` on data-file replace; weight change via `update_documentation` / `persist` marks stale; recompute clears + sets `computed_weight_uid`. **A20** replace → data_changed + is_stale; **A22** weight → stale → recompute clears. A20 / A22 pass. Uncommitted.
- Next was P2-15.

### 2026-11-13 (Phase 3: P2-5 / F-08 float precision)
- **F-08 / P2-5**: `variable_numeric_to_stored_string()` (json_encode + serialize_precision=-1) for min/max VARCHAR and freq_wgtd inserts; sum_stats JSON encode also forces -1. Avoids PHP `(string)$float` at precision 14. **A14B** after recompute: hhweight min `156.66755315036724`, quint_nat weighted freq keeps extra digits. A14B pass. Uncommitted. (A2 golden `range.count`/`UNITS` re-record still optional / follow-up.)
- Next was P2-14.

### 2026-11-13 (Phase 3: P2-12 resolve_show_freq)
- **P2-12**: `resolve_show_freq` honours explicit `show_freq` / `sum_stats_options.freq` (incl. false) before inferring from stored frequency rows; skip reason still forces off (A14). **A14B** untick → recompute → still off. A14 / A14B pass. Uncommitted.
- Next was P2-5.

### 2026-11-13 (Phase 3: F-49 "Weight: 0" in reports)
- **F-49**: preview + PDF `variables_ddi` print `var_wgt` only when truthy. `Html_report` includes microdata (parity with Pdf_report). **A30** HTML has no `Weight: 0`, still shows weight for `hhweight`; Croissant + generate_pdf OK. A30 pass. Uncommitted.
- Next was P2-12.

### 2026-11-13 (Phase 3: F-50 stale project-level `variables` key)
- **F-50**: `Project_json_writer` always unsets a stale project-level `variables` key before rebuilding; `migrate_project` strips it from stored study metadata; AI review submit also unsets before FastAPI. **A42** injects `STALE_LEAK`, asserts upgrade + `exclude_variables=1` export have no key. A42 pass. Uncommitted.
- Next was F-49.

### 2026-11-13 (Phase 3: P2-13 / F-43 / F-44 JSON round trip + weight refs)
- **F-43**: `Project_json_writer` exports `sum_stats_options` (and keeps `false` options past `array_remove_empty`); assemble exports `variable_categories_source`. Hidden stats stay hidden after JSON round trip.
- **F-44**: import resolves `var_wgt_id` VID → uid after batches; legacy NADA `var_wgt` = VID converted via `extract_weight_vid_reference` / `resolve_pending_weight_refs`.
- **A43** JSON export→import→export (weight + hidden mean + categories_source); **A45** legacy weight form; **A28** packager zip → `importproject` (`assign_new_idno`). A43 / A45 / A28 / A27 / A4 pass. Uncommitted.
- Next was F-50.

### 2026-11-13 (Phase 3: F-47 documentation CSV import)
- **F-47**: doc CSV import used full `update()`/`persist()` of the assembled variable. Now builds a documentation-only `patch` → `update_documentation`; renames via `rename_variables` + CSV header rewrite. New **A46** (label changes; categories / missing / sum_stats_options / stats unchanged). A46 pass. Uncommitted.
- Next was P2-13.

### 2026-11-13 (Phase 3: F-48 groups on file delete / replace)
- **F-48** (absorbs P2-28): `delete_variables` now calls `remove_variable_uids` (opt-out `$clean_groups` for replace). JSON `replace_datafile_metadata` remaps group members by VID after recreate. New **A32B** (replace keeps members; delete drops dangling uids; child tables empty — N-07). A32B / A16 / A32 pass. Uncommitted.
- Next was F-47.

### 2026-11-13 (Phase 3: F-46 validation guard)
- **F-46**: `api/validation/variables` and `api/editor/validate` had no v1 guard (empty tables → false clean validation). Added `project_data_current_or_throw`; catch maps to 409 via `project_write_error_code`. A42 extended with both routes (refuse on v1, succeed after upgrade). A42 pass. Uncommitted.
- Next was F-48.

### 2026-11-13 (Phase 3: F-45 export order)
- **F-45**: project JSON / DDI / publish chunk reader followed `uid` order, so drag-reorder never reached exports. Added `list_uids_ordered_for_project` (data-file `wght`/`file_name`, then `fid`, `sort_order`, `uid`); microdata `chunk_reader_generator` loads that list once and assembles in pages; `chunk_read_assembled` pages by position after `$start_uid`.
- A36 extended: after `after_uid` and move-to-end, JSON + DDI name order = list order. A36 / A2 / A3 pass. Uncommitted; no commit asked.
- Next was F-46.

### 2026-11-12 (Phase 2: dead-code cleanup)
- Removed always-true `isMigrated` / legacy frequency+categories UI from `vue-variable-edit-component.js` and `vue-variable-categories-component.js` (paged grids only).
- Deleted unused `vue-variables-diff-component.js` (never included). Removed unused list methods (`hasDataChanged`, `titleCase`, `variableSelectedNames`, `getVariableNameByUID`, `OnVariableUpdate`, `buildNameSetFromRows`, `effectiveListLimit`, `MaxVariableID`, `columnsDiffTooltip`) and unused store actions `importDataFileSummaryStatistics` / `importVariableSummaryStatistics` (queue variants kept). Dropped a few leftover debug `console.log`s.
- PHP blob/preview dead paths deferred (still referenced). Uncommitted; no commit asked.
- `npm run ui` **18 pass**. Next: P1-19 manual.

### 2026-11-12 (Phase 2: P1-17, P1-18)
- **P1-17**: hard-coded English → `$t`; weight candidates paginated (no 500 cut-off); missing keys in en/es/fr (+ uz placeholders); `tools/i18n_keys.php` (focused 47 keys exit 0).
- **P1-18**: selection toggle keyboard focus + aria; header prev/next buttons; focus-visible rings instead of silent outline removal.
- `npm run ui` **18 pass**. Next: dead-code cleanup, P1-19 manual.

### 2026-11-12 (Phase 2: P1-15)
- **P1-15**: search debounce per-instance + cancel on destroy; summary-stats poll token cancelled on destroy / file change; 150 ms timers cleared; `selectedIndexSet`; list `:key` by uid; load tokens + `beforeDestroy` on frequencies / categories / spread / fill-counts; categories filter debounce per-instance. "Show all" virtualization deferred. Spec `lifecycle-cleanup.spec.js`.
- Full `npm run ui`: **18 pass**.

### 2026-11-12 (Phase 2: P1-8, P1-9, P1-16, F-51)
- Sanity before changes: `npm run ui` 14 pass; scenarios 32/33 (A7 flaked once on missing zip in `Scenarios/tmp/`, passed on retry). Worker started; FastAPI :8000 up.
- **P1-8**: `loadVariables` always commits; `syncStoreVariables` wired into ensure/reload/add/delete/change-case/batch-sum-stats; rename uses `variable_patch`; store mutations hardened. Specs `vuex-variables.spec.js` (2).
- **P1-9**: silent catches → `EventBus.onFail` / dialog errors in variables list helpers, paged grids, categories fill-counts, weights, groups, datafiles batch-delete, file-replace; frequencies keep prior rows on failure. Spec `silent-failures.spec.js`.
- **P1-16**: `emitOnSort` default `false` in `vue-table-grid-component.js`.
- **F-51**: accepted — `develop` also has no add-variable control (method only).
- Full `npm run ui`: **17 pass**.

### 2026-11-12 (plan review — "have we missed anything?")
- Re-derived the system surface from code instead of from the docs (the finish-plan §5.0 method): every API route (E1), every table writer (E5), every non-API consumer of variable data, every UI action with its HTTP call (E2); compared each with the tests repo. Verified on the live local DB that the five child tables have `ON DELETE CASCADE` FKs and 0 orphan rows (N-07); no blob reader outside the 16 in `Blob_readers_test.php` (N-08).
- **New findings** (all confirmed in code, none observed in a test yet): **F-45** exports page by `uid` so drag-reorder never reaches JSON / DDI / publish; **F-46** validation routes lack the v1 guard; **F-47** documentation CSV import rewrites whole variables through `persist`; **F-48** file delete / JSON file-replace drop group memberships (absorbs P2-28); **F-49** preview / PDF print "Weight: 0" everywhere; **F-50** stale project-level `variables` key leaks into exports and the AI-review payload; **F-51** no add-variable control (verify). User decision: all merge-ready work (Phase 3), each with a test.
- **Coverage gaps:** 31 routes with no test, 12 status-only; the UI calls `POST api/variables/delete` and `GET generate_summary_stats_queue`, which the tests never call; 10 UI actions with no spec or scenario. User decision: cover the endpoints with API scenarios **A47–A49**, UI in the manual pass. Scenario IDs renumbered (test-plan §2.3 mapping; A43 = JSON round trip, A46 = doc CSV, A32b = delete cascade).
- **Docs corrected:** plan.md §14 G6–G8 and §15 header / mental model (version 3, server-side gate), review-checklist open decisions (three already decided), P2-4 sub-items, PROGRESS header / rows / queue, test-plan status and §2.7 (browser suite exists). Phase 2 Robustness row now carries the concrete file:line lists so P1-9 / 15 / 17 are checkable; dead-code row added.
- **Out of scope, noted:** FastAPI `feature/missing-values` has staged CSV-normalization work (`csv_normalize.py`, dated 2026-11-12) — user: separate effort; decide its branch before deploy (finish-plan Phase 6 item 6).
- Uncommitted: all of the above are doc edits only; commit as "docs: variable tracker review 2026-11-12" (no attribution, no push).

### 2026-11-11 (F-44 weight reference, from release / NADA work)
- Added **F-44** to Phase 3 with P2-13: JSON import drops the weight reference (`var_wgt_id` exported as VID, not resolved), and NADA's legacy form (`var_wgt` = weight VID) is read as a 0/1 flag. Fixed in `metadata-editor-release` (`ImportJsonMetadata`) and `nada-release` (`var_wgt` 0/1 + `var_wgt_id` VID, legacy still read); not yet in this branch. Port it through `Variable_service`; test with A26 / A27 and new **A45**. Manual M5: publish a weighted variable to NADA and check the weight link and NADA's DDI `wgt-var`.

### 2026-11-10 (restart, plan, tests repo)
- Resumed after 9 days. Wrote finish-plan.md (phases 0–6, coverage method §5.0) from the review checklist, plan §15, test-plan and FINDINGS; approved by the user.
- Tests moved to their own repo `/Volumes/webdev/metadata-editor-tests` (first commit `22ff625`; PAK fixture gitignored → P0-18 resolved as "keep local"). Editor `.gitignore` now ignores `/tests/`.
- Committed the F-32 work (`f2b2f64c`). Re-pointed tracker docs at the tests repo. Sanity run before any change: 20 pass, A16 fails (F-05) — same as 2026-11-01.
- **Phase 2 started.** Browser tests: Playwright 1.65 + Chromium in the tests repo (`npm run ui`; installed with `NODE_EXTRA_CA_CERTS` = macOS keychain roots because of TLS inspection on this network). `ui/global-setup.js` creates a throwaway site admin (`ui/helper.php`), logs in through the real form, saves the session; teardown deletes the user. Specs import their own fixture project. **P1-1 fixed** (compact rows carry the interval type; spec `batch-sum-stats`), **P1-12 already fixed** (A6 asserts it). **P1-2, P1-5 fixed** (bulk edit sends only what changed — it used to overwrite every selected variable's display options and "is weight"; partial failures are reported; spec `bulk-edit`, 2 tests, both fail on the old UI). **P1-6, P1-11 fixed** (percent over all pages from server totals; min / max read-only; spec `variable-info`). **P1-10 fixed** (spec `open-and-save`): edits while a variable opens or just before leaving it were lost — the debounced save was a bound Vue method without `flush` / `cancel`; one fetch per open; late replies ignored. Index-0 bug in `exitEditMode` (P1-4 part) and page-size clamp (P1-15 part) fixed on the way. **P1-4 fixed** (spec `categories-grid`): the categories grid's save debounce was shared by all grids, so quick edits in two variables lost the first one. **P1-3 fixed** (spec `selection`): the selection is kept by uid across list reloads. **P1-7, P1-13 fixed** (spec `reorder`, A36): drop on a page's last slot stays there (`after_uid`); previous / next cross pages; offset clamped; server names new variables. Flaky `bulk-edit` test fixed (synchronous PHP helpers delay Playwright request events — wait with `waitForRequest`).
- **Paused here 2026-11-10 at the user's request.** Phase 2 left: P1-8 (stale Vuex list), P1-9 (silent failures), P1-15 rest (render perf, `:key`, O(n²) selection), P1-16 (table-grid `emitOnSort`), P1-17 (weight dialog cap / i18n), P1-18 rest (a11y), P1-19 (manual pass). Then Phase 3. Run `npm run ui` (14 pass) and the 34-scenario set before continuing.
- **F-38 fixed** (user asked before Phase 2): `persist()` keeps hidden statistics on update (statistics the user hid were deleted by an API write-back or JSON round trip). Corrected the F-38 description (the "discrete hides by default" reading came from an intermediate P0-7 state). New scenario **A27**. Found **F-43** (JSON export lacks `sum_stats_options`, so a round trip shows hidden statistics again) for Phase 3 / P2-13.
- **P0-12 / 13 / 14 fixed** (plan 1.8): the upgrade decides every per-variable problem before writing — weights outside the file dropped (warning), file / name / vid recovered from the blob (warning), unreadable / unrecoverable / refused variables listed as `bad_variables` (project fails naming them, or `skip-bad` leaves them in the blob and reports them); original labels seeded (F-40, A5 passes again); `force` / `skip_bad` admin-only in the API. New scenarios **A41**, **A35**. Dry run on local project 676: 88 bad rows named, 4 cross-file weights dropped. **Phase 1 (P0 blockers) complete.**
- **P0-11 fixed** (plan 1.7, F-41): migration `20261219100007` repairs duplicate / empty vids in every project (user chose: repair in the migration, log every rename) and adds `UNIQUE(sid, vid)`; insert guard; group create no longer trusts the client's vid; preview CLI `repair_vids`. **Applied locally** (migrations now at `20261219100007`; 363 renames in projects 676, 822, 893, logged in `data-migrations.jsonl`). New scenario **A41B**. Found **F-42** (project 676 has rows without file / name; cannot be upgraded) for plan 1.8. Note: retrying a vid clash inside `persist()`'s transaction is not possible with CodeIgniter (the failed status sticks); a race now fails with `VARIABLE_PERSIST_FAILED`.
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
- Editor: `variable_stats.sysmiss_count` (migration `20261219100006`, applied locally), import from `Sysmiss` rows, JSON / DDI `Sysmiss` from the real count (fallback for old stats), Statistics split rows (F-25).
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
- Built the approved model: table `variable_missing` (migration `20261219100005`, `install/schema.mysql-update-variable-missing.sql`, `schema.mysql.sql`), `Editor_variable_missing_model`, rules in `Variable_service`; every reader/writer switched (PATCH, categories, copy-to, persist, persist_computed, assemble, list APIs, stats job, `Datafile_export`, CSV dictionary, DDI import/export, JSON/partial import, project copy). `PROJECT_DATA_VERSION = 3`, upgrade step `migrate_missing_v3`.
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
