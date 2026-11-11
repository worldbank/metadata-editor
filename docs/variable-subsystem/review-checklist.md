# Variable subsystem review checklist

Source: deep review of `develop-variables` (uncommitted work), 2026-10-20. Read-only review; findings were read from code, not exercised against a DB, FastAPI or the browser, so confirm each item before fixing.
Design reference: `docs/variable-subsystem/plan.md`.

Legend: `[ ]` open · `[x]` done · `[~]` decided not to fix / accepted (add a note).
Tags: **(C)** = confirmed by reading the code myself, **(R)** = reported by a reviewer, not independently re-read.
Add a test (scenario or unit) with each fix where the item says "test".

---

## P0 — Blockers (fix before merging to `develop`)

### Consumers not moved to the new tables
- [x] **P0-1 Missing codes never reach consumers (C).** *Fixed 2026-11-01 (FINDINGS F-01, F-06): `Variable_service::missing_codes_by_name` used by DataUtils (stats job + per-variable), Datafile_export (export + validation), Data_dictionary_csv; stale on change. Tests A15, A23. `duplicate_datafile` / `Project_versions` still copy `user_missings`, now unread for microdata.* Writers no longer write `editor_variables.user_missings` (only `missing_codes` + `is_missing` categories). Still reading `user_missings`: `DataUtils.php:787,825` (stats job), `Datafile_export.php:42,88` (Stata/SPSS export), `Data_dictionary_csv.php:131-150,337`; also copied stale by `duplicate_datafile` and `Project_versions`. Fix: one `Variable_service` helper that derives the missing list from `missing_codes` ∪ `is_missing` categories; use it in all readers. Also mark stats stale when missing codes change. Test: scenario A15 + recompute with 98/99 missing.
- [x] **P0-2 `duplicate_datafile` copies the blob (C).** **Done 2026-11-10** (F-05, A16; A31 / A32 for project copy / version). `Editor_datafile_model.php:~1475`. v2 projects have NULL blob → insert with null fid/vid/name, orphan row, request fails. Migrated projects copy stale labels; categories, frequencies, stats, doc, `show_*` never copied; weight uid points into the source file. Fix: `assemble()` + `persist()` per variable or `INSERT…SELECT` with a uid map. Test: duplicate file on a new v2 project and on a migrated one.
- [x] **P0-3 Partial metadata import reads the blob (R).** `Editor_partial_import.php:~232` → `Editor_variable_model::get_variable_by_filename` (`:1841`). v2: null metadata → `get_variable_core_fields` nulls fid/vid/name → persist throws. Migrated: stale blob overwrites post-migration edits. Fix: build from `assemble(uid)` or use patch semantics. **Done 2026-11-10** (F-36, scenario A26; also F-35).
- [x] **P0-4 `validate_datafile_export` reads the blob (R).** *Fixed 2026-11-01 (F-19); A23 checks Stata validation flags `q_num_miss`.* `Datafile_export.php:205-264`. Reports valid with nothing checked for v2. Fix: read categories via tables like `get_export_params`.
- [x] **P0-5 `by_name_post` and `Editor_model::variables()/variable()` still decode the blob (R).** `Variables.php:~250`, `Editor_variable_model::variables_by_name:1104`, `Editor_model.php:1654,1746`. Route through `Variable_service::assembleMany` or remove dead helpers. **Done 2026-11-10** (F-37, scenario A37, guard `Blob_readers_test.php`): microdata readers use the tables; `Editor_model::variables()` removed, `variable()` delegates; `populate_categry_labels` is a no-op for microdata and needs edit access.

### Write-path safety
- [x] **P0-6 Project lock not enforced on most variable writes (C).** *Fixed 2026-11-01: variable writes (F-16, test A33); groups and data-file endpoints (F-32, test A33B).* `check_project_editable` only in `Editor_variable_model` insert/update/rename. Missing: `index_patch`, categories write / from-frequencies / copy-to, `batch_write`, `move_post`, `order_post`, `change_case` labl, `Variable_service::update_documentation/patch_categories/copy_categories_to/batch_sum_stats_options`, `migrate_variables` endpoint, `Editor_variable_model::delete`. Test: write on locked project for every endpoint (plan G1).
- [x] **P0-7 `persist()` is non-atomic and can silently lose data (R).** `Variable_service.php:292-326`. `db_debug=false`, `stricton=FALSE` → failed `insert_batch` after DELETE is silent. Fix: wrap in a transaction; de-duplicate after `value_key` (`"1"`,`" 1"`,`"1.0"`); check `db->error()`; report/log dropped values (>255 bytes — use `mb_strlen` decision); missing `var_catgry` key must mean "leave untouched" (today `update()` strips it when `freq===false` and wipes categories/frequencies). **Done 2026-11-10** (F-39, scenario A38): one transaction with a status check after each write; partial payloads keep what they leave out (row columns too); identical duplicate codes merged, conflicting ones refused.
- [x] **P0-8 Recompute / re-import is destructive (R).** *Fixed 2026-11-01 (F-03): `persist_computed` writes stats/frequencies only. Test A22.* Path: `upsert_dictionary_chunk` → `update_summary_stats` → `persist`. Loses category `txt` and `is_missing`; replaces user `missing_codes` with file's; resurrects deleted labels from FastAPI `var_catgry`. Fix: recompute writes stats + frequencies only (dedicated `persist_stats` / `replace_frequencies`). Test: edit labels/notes/missing, recompute, assert unchanged (no scenario today).
- [x] **P0-9 `generate_summary_stats_variable_post` overwrites the whole variable (R).** *Fixed 2026-11-01 (F-02). Test A22B.* `Data.php:486-537` → `bulk_upsert` → `update()`/`persist`: resets `is_weight`, `is_key`, `var_wgt_id`, `show_*`, `sort_order`, doc, categories. Fix: same merge as the dictionary path, or stats-only persistence. (Vue action `importVariableSummaryStatistics` is dead code.)

### Upgrade / cutover
- [x] **P0-10 No server-side guard for un-upgraded (v1) projects (R).** Only `Projects::edit` is gated. JSON/DDI/ZIP/PDF/HTML/Croissant export and NADA publish emit zero variables. Fix: throw/409 `PROJECT_NEEDS_DATA_UPGRADE` in `Project_json_writer`, `Editor_DDI_Writer`, `PublishProjectJob`, report writers, validation. **Done 2026-11-10** (F-17, scenario A42): `Editor_model::check_project_data_current()` in the API paths, the export libraries and `Variable_service::assert_editable`. Croissant unaffected (column names only).
- [x] **P0-11 Duplicate VIDs hard-fail export/publish (R).** `ensure_unique_vids` → `assert_vids_unique` throws `DUPLICATE_VID`. Multi-file DDI imports reuse `V1` per file. Fix before cutover: duplicate-VID report (migrator or API) and a repair path (prefix/mint, explicit). Also: `Variable_groups::variable_create_post` accepts client `vid`; `mint_vid`/`get_max_vid` race with no `UNIQUE(sid,vid)`. **Done 2026-11-10** (F-41, scenario A41B): `UNIQUE(sid, vid)` via migration `20261110120000` after an automatic repair (decided by the user: repair in the migration, every rename logged); `Editor_variable_model::insert` and group variable create never store a used or empty vid; `DUPLICATE_VID` names the variables.
- [x] **P0-12 Migration fails permanently on legacy data (R).** Migrator prefers blob `var_wgt_id`; `assert_weight_same_file` throws for cross-file/deleted/stale-uid weights (weighted versions/duplicates from `main`); `force` doesn't help. Fix: prefer column over blob, null invalid weight with logged warning, remap stale uids. Also check null fid, empty name, `var_dcml`/`interval_type` values. **Done 2026-11-10** (A41): a weight outside the variable's file or project is dropped with a `weight_dropped` warning instead of failing the project (seen on local project 676).
- [x] **P0-13 One bad blob blocks the whole project and the editor (R).** `VARIABLES_BLOB_DECODE_FAILED` is all-or-nothing; gate shows "needs upgrade" forever. Fix: `--skip-bad` mode that migrates good variables and logs bad uids; consider letting the editor open study-level metadata. **Done 2026-11-10** (A41): unreadable blobs, rows without file / name and payloads persist() would refuse are listed as `bad_variables` before any write; the project fails naming them, or with `skip-bad` (CLI flag, admin-only API option) they stay in the blob and are reported. File / name / vid missing from the row are taken from the blob.
- [x] **P0-14 `force` migration is available to any project editor (R).** `Editor.php ~753`. Restrict to admin/CLI. Also: writes to v1 projects go to tables and later cause `tables_not_empty`; consider refusing writes while `data_version < 2`. **Done 2026-11-10** (A35): `force` and `skip_bad` on `POST api/editor/migrate_variables` need a site administrator (403 `ADMIN_REQUIRED`); the CLI is unchanged.

### Release hygiene
- [ ] **P0-15 Revert local config in tracked `application/config/editor.php`.** `storage_path=/Volumes/webdev/editor/datafiles/editor` plus unrelated `mathjax_enabled`, `project_sharing`, job thresholds.
- [ ] **P0-16 Credential leaks.** Delete or rotate: `application/config/auth copy.php` (OIDC client secret), `auth copy 2.php`, `application.zip` (contains `database.php` + auth copies).
- [ ] **P0-17 Remove junk before commit.** `.tmp-pytest/`, `ddi_test/`, `install/__pycache__/`, `.claude/`, `.translation_cache_*.json`, all `*copy*` files, `check_jobs.php`, `test_jobs2/3.php`, `index.html*`, `logs/*.log`, `package*.json`, `pyrightconfig.json`, `.gitmessage_draft`, `git-release-message.md`, ad-hoc `*.MD` reviews, unrelated `install/schema-codelists-drop.sql`, `schema-prod-upgrade-global-registry.sql`, `microdata_ddi_25_es_v2.json(.zip)`, `video_form_template_es.json`.
- [x] **P0-18 Decide on 42 MB fixture** `tests/fixtures/microdata/PAK_2016-2022_BRSJMP_v01_M.json` (real export; licence/confidentiality, unreferenced) — drop or LFS. Remove `tests/fixtures/.DS_Store`. **Done 2026-11-10:** kept on disk only, gitignored in the tests repo; `.DS_Store` ignored there.

---

## P1 — UI regressions

- [x] **P1-1 Batch sum-stats dialog can't apply (C).** `vue-dialog-batch-sum-stats-options-component.js:38-47,100` counts `var_intrvl||interval_type`; compact rows (`list_rows`, `Variable_service::list`) have neither. Add `interval_type` (emit `var_intrvl`) or use server counts; dialog shouldn't fetch all rows. **Done 2026-11-10**: compact list rows carry `interval_type` / `var_intrvl`; browser spec `ui/specs/batch-sum-stats.spec.js` (counts > 0, Apply works; fails on the old code with 0). The dialog still loads every compact row of the file (fine up to a few thousand; server counts are a P2 follow-up).
- [ ] **P1-2 Bulk edit overwrites `sum_stats_options` on unopened rows (R).** `initializeMultiVariable` / `saveMultiSelectedVariables`. Hydrate selected rows or send only changed keys and merge server-side.
- [ ] **P1-3 Selection is index-based and survives list reloads (R).** `loadListPage` doesn't reset `edit_items`; edits to un-hydrated rows are silently dropped; delete/weight actions can hit the wrong row. Key by uid or clear selection on any list replacement.
- [ ] **P1-4 Paged categories grid can write to the wrong variable (R).** `exitEditMode` treats `edit_items[0]===0` as "none"; 500 ms debounce fires against new uid. Cancel/flush debounce on uid change, clear rows before fetch, fix index-0 check.
- [ ] **P1-5 Bulk save reports success on partial failure (R).** Server returns 200 + `{errors:[]}`; UI ignores it (also spread-metadata batch).
- [ ] **P1-6 Frequency % wrong across pages (R).** Divide by variable's valid-case total from server, not page sum. First page uses `block.frequencies` (limit 500) not `pageLimit` → misleading row numbers.
- [ ] **P1-7 Drag to last slot of a non-last page moves to end of file (R).** `before_uid:null` = append. Send `after_uid` or disable at page boundary. Also `move_variable_in_file` does N UPDATEs (see P2-5).
- [ ] **P1-8 Stale Vuex copy of variable list (R).** Group picker, spread-metadata, validation read `state.variables[fid]`; `variable_add/remove` never committed; `loadVariables` skips empty lists. Refresh/invalidate on add, delete, rename, import, change case. Spread metadata also throws when `var_format` missing — guard `(v.var_format||{}).type`.
- [ ] **P1-9 Silent failures (R).** `editVariable`, `loadListPage`, `fetchDuplicateNames`, categories/frequencies `loadPage` only console.log; no empty/error state; failed list looks like "no variables".
- [ ] **P1-10 Race / save issues (R).** No sequence token on detail fetch (out-of-order responses, flicker); `cancelPendingVariableSave()` on navigation drops edits (flush instead); `variable_copy` baseline includes in-flight edits.
- [ ] **P1-11 Min/max/decimals edits in info pane don't persist (R).** `buildDocumentationPatch` skips `var_valrng`; server ignores it. Make read-only or persist.
- [x] **P1-12 Search strips `_` (C).** `Editor_variable_model.php:1962` — remove the `str_replace` (CI `like()` already escapes). **Already fixed** (verified 2026-11-10): the `str_replace` is gone, CI `like()` escapes `_`; A6 asserts `_nat` → quint_nat only and `quintnat` → nothing.
- [ ] **P1-13 Navigation/page boundaries (R).** Prev/next only within page; first/last buttons removed; offset not clamped after deleting last page; `addVariable` full-file scan for unique name (move to server) and clears search triggering reload.
- [x] **P1-14 >5000 categories shows no grid (R).** Paged grid is shown at any count. `isMigrated` hard-coded true (dead branch) remains.
- [ ] **P1-15 Rendering/perf (R).** "Show all" no virtualization/`:key`, O(n²) selection `includes`, localStorage page size unvalidated (>500), 2 s `setTimeout(editVariable(0))` not cancelled, no `beforeDestroy`.
- [ ] **P1-16 `table-grid-component` emits `input` on sort/drag by default (R).** Used by template forms elsewhere — default `emitOnSort` should likely be false; check consumers.
- [ ] **P1-17 Weight dialog capped at 500 (R)** without message; check i18n keys in es/fr/uz for new strings.
- [ ] **P1-18 Accessibility (R).** Selection toggle `tabindex=-1`, footer nav buttons lack labels, outline removal.
- [ ] **P1-19 Unverified by reviewers — manual regression pass.** Variable duplicate/copy and change-data-file actions (any hook left?), group membership after rename/delete/add, validation/diff components with compact rows, project preview/PDF views using assembled data, other templates' nested edits that bypass `documentation-changed`, concurrent editors, small-width layout, 335 lines of new CSS.

---

## P2 — API compatibility, fidelity, performance

### API / compatibility
- [ ] **P2-1 List default 200/max 500, `detailed=1` ignored (R).** Silent truncation for R/Python clients. Honour `detailed=1` (paged assembled) or 400; return `has_more`. `single_get` shape changed for all microdata projects; fix `docs/variable-subsystem/background/variable-api-r-python.md` ("unmigrated unchanged" is false). Update `openapi.yaml`.
- [ ] **P2-2 Error codes (R).** Everything maps to 400; use 403/404/409 as appropriate.
- [ ] **P2-3 Route docblocks** say `/duplicate-names/{sid}/{fid}`, `/move/{sid}/{fid}`; real routes are `{sid}/{fid}/duplicate-names|move`.
- [ ] **P2-4 Misc API (R).** `user_has_project_access(...)` without `$this->api_user` in `index_delete`, `order_post`, `variable_create_post`; `generate_summary_stats_variable_post` leaks project existence before ACL; `populate_category_labels_get` is a GET that writes; no item-count cap on batch/copy-to/patch; `include=all` and `/full` ignore 500 cap.

### Data fidelity
- [ ] **P2-5 Min/max precision (R).** `(string)$float` truncates (156.66755315036724 → 156.66755315037). Store full precision; A2 golden also shows `range.count`/`UNITS` dropped on 48 variables — real loss, not just drift.
- [ ] **P2-6 Percent denominator includes missing codes (R).** Docs say valid cases. Decide and fix `assemble_from_parts` / `frequency_total`.
- [ ] **P2-7 Frequency-only rows have int `value` (R).** Numeric string array keys → int. Cast `(string)`.
- [ ] **P2-8 `doc` pollution (R).** Add `distinct_value_count`, `labelled_value_count`, `frequencies_skipped_reason`, `category_count`, `frequency_count`, `is_stale`, etc. to `payload_to_doc` skip list.
- [ ] **P2-9 `value_key` edge cases (R).** bytes vs chars (255), `-0`/`-0.0`, float precision/sci-notation, NBSP, null vs empty; silent drops should be reported.
- [x] **P2-10 Missing codes ownership (R).** *Fixed 2026-11-01: single owner `variable_missing` (missing-values-model.md); tests A23, `Variable_missing_test.php`.* Un-marking `is_missing` doesn't clear `missing_codes`; deleting a category loses a missing designation. Pick one owner.
- [ ] **P2-11 Stats semantics (R).** `payload_to_stats` always sets `source='imported'`, always sets `is_stale` from `update_required`, omitted keys keep old values (stale skip reason/banner), `varchar(100)` truncation, `show_mean_wgt/show_stdev_wgt` unused, `filter_sum_stats` drops all stats when all `show_*`=0.
- [ ] **P2-12 Frequencies untick not durable; `resolve_show_freq` overrides explicit intent; dead branches (R).** `Variable_service.php:342-395`; `variable_frequency_skip_reason()` unused.
- [ ] **P2-13 ZIP/JSON round trip (R).** `var_wgt_id` exported as VID but import doesn't resolve → weight lost (numeric VID can attach wrong weight); `sum_stats_options` stripped on export; `variable_categories_source` not exported/imported; extra keys (`sort_order`, `distinct_value_count`…) leak into project JSON/NADA payload (check NADA tolerance).
- [ ] **P2-14 Staleness not implemented (R).** `data_changed` and `computed_weight_uid` never written; replace data doesn't mark stale; only weight change sets `is_stale`; removed/renamed variables on re-import not reconciled. `categories_source` written only by migrator.
- [ ] **P2-15 Name handling (R).** `update_documentation` accepts `name` with no uniqueness check/CSV header rewrite; `name` not `utf8mb4_bin`; `var_dcml ''` → 0 under non-strict mode; silent truncation of `labl`/`name`; no length validation.
- [ ] **P2-16 Sort order (R).** New categories default to batch index; `insert_categories_from_frequencies` starts at `COUNT(*)`; use `MAX(sort_order)+1`. `created/created_by/changed_by` never populated.
- [ ] **P2-17 Minor (R).** `list()` loop var overwrites `$is_weight`; `truncated/next_cursor` phantom page when rows == limit (fetch limit+1); client cursor value not validated; `assert_weight_same_file` doesn't check self-reference / `is_weight` / numeric type; dead code (`dual_write_blob_*`, `drift_counts`, unreachable insert branch); PHP 8.4 implicit-nullable deprecation `Variable_service.php:342`, `Editor_model.php:745`.

### Performance / scale
- [ ] **P2-18 `list_rows` unscoped aggregates (C).** `Editor_variable_model.php:1978-1979` group over every project's rows. Use correlated subqueries / page uids / stored counts; EXPLAIN on large data.
- [ ] **P2-19 Full assemble on every small save (R).** `update_documentation`, `batch_update`, `batch_sum_stats_options` and PATCH response assemble all categories/frequencies. Return `assemble_summary`.
- [ ] **P2-20 Migrator memory/transaction (R).** Loads all blobs, one transaction, verify assembles everything; read happens outside the transaction (lost-update window); web endpoint has no time/memory limit and holds the global lock; `Throwable` not caught in `all`; `repersist_project` bypasses lock and discards post-upgrade edits; `cleanup_blank_categories` with no arg runs DB-wide live. Chunk it; per-chunk verify; version bump last.
- [ ] **P2-21 Dictionary import memory (R).** `begin_dictionary_import` / `variables_for_file_indexed` assemble every variable of the file and hold it; per-variable re-assemble; `ImportMicrodataJob` no memory raise, one giant chunk; status poll decodes big JSON before memory raise, 60 s timeout.
- [ ] **P2-22 Dictionary import driven by status poll (R).** Concurrent polls race on NDJSON cache and insert duplicates; no poll = no import; job id not bound to project. Import in the worker only.
- [ ] **P2-23 Project copy/version scale (R).** Per-variable weight-remap UPDATEs on unindexed `var_wgt_id` (O(N²)) → one UPDATE JOIN; child tables loaded into PHP and inserted per row with unchecked results → `INSERT…SELECT`; `variable_uid_map` joins on fid/vid/name/sort_order (ambiguous for duplicates); legacy blob weights not remapped; `empty_uid_map` early-return skips `set_data_version`.
- [ ] **P2-25 `move_variable_in_file` / `apply_sort_order_to_uids` (R).** N UPDATEs, no transaction; concurrent moves create duplicate sort_order. Use gap/step ordering or a single CASE update.
- [ ] **P2-26 Others (R).** `upsert_categories` N+1 + race; `get_max_vid` full scan per mint; CSV/PDF/HTML reports assemble a whole file (`select_all_assembled`); `assembleMany` 2 queries/variable; 18 separate `ALTER`s on blob table; FK creation fails if `editor_variables` is MyISAM (add engine preflight, 1215 not in safe-skip list); `config/migration.php` version stale; no boot-time check when code deployed before `migrate/latest`; `Editor_model::create_project` sets `data_version` only if column exists.
- [ ] **P2-27 FastAPI contract (R).** Version handshake not built; older FastAPI ignores limits / omits skip-reason fields; `variable_frequency_auto_limit > max` not validated; `DataUtils::get_job_status` logs 200 KB per poll.
- [ ] **P2-28 Deleting a data file doesn't clean variable-group membership (R).** `Editor_datafile_model::delete_variables` vs `Editor_variable_model::delete`.

---

## P3 — Tests

- [ ] **P3-1 Fix/refresh known failures.** A2 golden (stale; note P2-5 real loss), A13 (premise wrong: fixtures start at v2 so the migrator isn't exercised), A14, A15 (root cause P0-1).
- [ ] **P3-2 New scenarios / unit tests.** Recompute/re-import preserves user edits; missings → FastAPI and export; `validate_export` on tables; weighted frequencies end to end; replace-data (removed/renamed variables, staleness); `duplicate_datafile`, project copy/version, partial import after migration; delete cascade (file/project) + group cleanup; locked/view-only on every write endpoint; cursor ties and 100k-row paging; export round trip with categories/frequencies/stats; job failure/partial state; older/newer FastAPI; SPSS/CSV import; concurrency.
- [ ] **P3-3 Unit tests (no DB).** `resolve_show_freq`, `payload_to_categories/frequencies`, `assemble_from_parts`, `value_key` collisions, limits helper.
- [ ] **P3-4 Housekeeping.** (Tests now in `/Volumes/webdev/metadata-editor-tests`, committed 2026-11-10 — the `.gitignore` part is done.) `Scenarios/README.md` and `README.md` there stale (A1–A8 vs 25 scenarios); un-ignore the docs the plan links to (`docs/variable-subsystem/background/variable-metadata-schema-v2.md`, `docs/variable-subsystem/background/variable-metadata-migration-steps.md`, `docs/variable-subsystem/background/variable-api-r-python.md`); note A14/A5/A10 write to live DB/site config — only run on disposable DB.

---

## Open product decisions
- [x] Categories > 5000: always use the paged grid.
- [ ] `variable_categories_source` role in import/export/restore (plan: undecided).
- [ ] VID duplicate repair: automatic prefix on migrate vs explicit tool; add `UNIQUE(sid,vid)`?
- [ ] Gate variable APIs for `data_version < 2` (currently deliberately ungated).
- [ ] Which missing-value representation is canonical (`missing_codes` vs `is_missing` categories vs `user_missings`).

## Suggested order
P0-1 → P0-2/3/4/5 → P0-6 → P0-7 → P0-8/9 → P0-10..14 (cutover) → P0-15..18 (hygiene, before any commit) → P1 → P2 → P3 (write the test with each fix, don't leave to the end).
