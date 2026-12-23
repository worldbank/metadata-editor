# Variable subsystem — test plan

Status: draft · 2026-10-31 · branch `develop-variables` (uncommitted). **2026-11-12:** scenario IDs in §2.3 renumbered to match `Scenarios/run.php` (see the mapping at the top of §2.3); current results live in PROGRESS.md, not in §0.
Companion to: `docs/variable-subsystem/plan.md` (design, §14 manual checklist), `docs/variable-subsystem/review-checklist.md` (P0–P3 findings), `TESTING.md` in the tests repo (how to run each kind of test).

> **Paths.** Since 2026-11-10 the tests live in `/Volumes/webdev/metadata-editor-tests` (own git repo). Every `tests/…` path below means a path inside that repo, and every `php tests/…` command is run from that folder without the `tests/` prefix (`php Scenarios/run.php …`).

This file answers one question: **what must pass before the variable storage rewrite is committed and released**. It lists the data shapes we must handle, the automated tests (existing and to write), the manual tests, and the release gate.

---

## 0. Baseline (2026-10-31, local)

| Suite | Result |
|---|---|
| `php tests/Variable_value_key_test.php` | pass |
| Scenarios A1 A2 A3 A4 A6 A7 A8 A9 A11 A12 A13 | **11 pass** |
| Scenario A16 (duplicate file → spread) | **FAIL** `duplicate F1 failed HTTP 400: fid / file_id is required` → review **P0-2** |
| A5, A10, A14 | not run (write to DB / site config directly — disposable DB only) |
| A15 (Stata `.a/.b/.c` upload) | not run; known failure → **P0-1** (`user_missings` no longer written, still read by export + stats job) |

**New scenarios (2026-10-31, FastAPI + worker running):** all fail, each on a real defect.

| Scenario | Result |
|---|---|
| A15 (rerun with worker) | import, stats and frequencies pass; fails at `export request missings.q_ext should be a/b/c, got null` (P0-1) |
| A22 whole-file recompute | everything kept **except** category description `txt` (wiped) — P0-8, narrower than the review feared |
| A22B per-variable recompute | **every** user edit lost: label, question, notes, `is_key`, weight, hide-mean, edited category label + `txt`, added code 7; deleted code 2 resurrected — P0-9 confirmed |
| A22C weight a var with `.a/.b/.c` | whole-file recompute fails: FastAPI `column 'q_ext' has dtype 'object', which is not numeric`. Likely the same root cause as P0-1 (editor does not send `missings`, so letters are never turned into NaN) |
| A23 missing values | 98/99 PATCH reaches `var_invalrng` ✓; but stats not marked stale, recompute ignores 98/99 (vald 200, mean 26.1), export request has no `missings` for `q_num_miss` or `q_ext` (P0-1); un-marking category 98 leaves it in `var_invalrng` (P2-10). Recompute keeps the user's missing codes ✓; deleting the `.a` label keeps `.a` missing ✓ |

**Found with the new DDI fixture** (`fixtures/ddi/edge_cases_ddi25.xml`; covered by **A24** / **A25** / A44):

- **Sysmiss double count.** `Project_json_writer` (≈ line 546) adds a `Sysmiss` category with freq = `invd`, even when `invd` is already made up of declared missing codes. `q_resp` (8 = 15, 9 = 5, invd 20) exports `Sysmiss = 20` → frequencies sum to 220 of 200 cases; `q_ext` exports `Sysmiss = 60` instead of 20. Goes into JSON and DDI `catStat`.
- **Missing range and `invalrng` items lost.** `<invalrng><range min="-9" max="-1"/><item VALUE="999"/>` imports as `var_invalrng = null`; only `catgry@missing="Y"` is read. DDI export writes no `<invalrng>` at all.
- **Weights pointing at another file or at nothing** (`wgt-var="V6"` from F2, `wgt-var="V99"`) are dropped silently. Probably right, but there is no import warning.
- Duplicate var IDs across files are prefixed at import (`F2_V1`), and export works (the import side of P0-11 is OK).

Open P0s that tests in this plan **will** fail on until fixed: P0-1 (missings to consumers), P0-2 (duplicate file), P0-3 (partial import), P0-4 (export validation), P0-6 (project lock), P0-8/P0-9 (recompute destroys user edits), P0-10 (v1 projects export zero variables). Write the test first, watch it fail, then fix.

> Housekeeping: `.gitignore` has `docs/*` and `tests/*`, so this file, new `*_test.php` files and `tests/Scenarios/` stay untracked unless un-ignored (review P3-4).

---

## 1. Data-shape matrix (what the fixtures must contain)

Every automated test below draws from these cases. **Have** = a committed fixture already covers it.

### 1.1 Stata (`.dta`)

| ID | Case | Expect after import | Have |
|---|---|---|---|
| S1 | Labelled categorical, all values labelled (`urbrur` 1/2) | categories = labels; frequencies computed; `labelled_value_count` = distinct | MICRODATA_TEST_PROJECT |
| S2 | Labelled, **some** values unlabelled (`age` 100 distinct / 3 labels) | `frequencies_skipped_reason=labels_did_not_cover`; categories = 3 labels; ticking Frequencies + regenerate → 100 rows | frequency_limits_test.dta |
| S3 | Continuous, no labels | no frequencies, reason `not_labelled` (silent in UI); min/max/mean/stdev | frequency_limits_test.dta |
| S4 | Extended missings `.a/.b` **labelled**, `.c` unlabelled, plus sysmiss (`q_ext`) | stats exclude `.a/.b/.c`; `var_invalrng.values = [.a,.b,.c]`; `.a/.b` categories with `is_missing`; frequencies include `.a/.b/.c` rows | stata_extended_missings.dta |
| S5 | Continuous with only `.a` (`age_ext`) | stats exclude `.a`; no categories; missing code recorded | same |
| S6 | Numeric missing codes 98/99 labelled (`q_num_miss`) | 98/99 categories present; whether they are `is_missing` depends on declaration — record behaviour | same |
| S7 | Labels only on missing codes (`income_lbl_missing`) | **no** frequency table (plan slice 13); distinct/labelled counts shown | same |
| S8 | String of letters `a/b/c` (`str_letters`) | treated as data, **not** Stata missings | same |
| S9 | String `"1"`, `"2"`, `"x"` (`str_mixed`) | categories keyed as strings | same |
| S10 | Leading zeros `01/02/10` (`code_lz`) | `"01"` ≠ `"1"` everywhere (ValueKey) | same |
| S11 | `%td` date | date stats only (min/max), no mean | same |
| S12 | Weight with zeros + sysmiss (`wgt`) | weighted freqs/mean; zero/missing weights excluded | same |
| S13 | Over auto limit (7,000 distinct, 1 label) | `over_auto_limit`; tick → computed | frequency_limits_test.dta |
| S14 | Over max limit (11–12k distinct) | `over_max_limit`; tick → still refused; list never trimmed | same |
| S15 | Value label defined but **not attached** / shared label set across vars | each var gets its own categories | **to add** |
| S16 | Non-ASCII labels (UTF-8, Stata 13 latin-1 fallback) | labels intact through JSON + DDI | **to add** |
| S17 | Long variable label (> 255 chars) / long value label (> 32k Stata limit not needed; > 255) | no silent truncation, or a reported one | **to add** |
| S18 | Very wide file (3,000+ vars) and very long (1M rows) | import completes; list paged | generate (§2.6) |

### 1.2 SPSS (`.sav`)

| ID | Case | Expect | Have |
|---|---|---|---|
| P1 | Nominal labelled, discrete user missings 8/9 (`q2`) | 8/9 `is_missing`; excluded from valid stats; in `var_invalrng.values` | FastAPI `tests/data/spss_user_missings.sav` — **copy into editor fixtures** |
| P2 | Ordinal 1–5 labelled (`sat`) | measure → frequencies | same |
| P3 | Scale with missing **range** −9..−1 plus 999 (`inc`) | range survives import → stats → DDI `<invalrng><range>` → export. **Today** `Variable_service::payload_to_row` only stores `var_invalrng.values`; `DdiVariable` derives `invalrng` from `catgry@missing` only. Expect this to fail — decide behaviour | same |
| P4 | `LO THRU x` / `x THRU HI` open ranges | same as P3 | **to add** |
| P5 | String id (`name`) | no stats, no frequencies | same |
| P6 | Date (`dob`) | date stats | same |
| P7 | String variable with user missing `"NA"` | string missing recorded | **to add** |
| P8 | Measure = scale but labelled (SPSS often does this) | label-surplus rule decides, not measure alone | **to add** |
| P9 | Multiple response sets / long string (> 255) | no crash; long string read | **to add** |

### 1.3 CSV and metadata-only inputs

| ID | Case | Expect | Have |
|---|---|---|---|
| C1 | CSV with Stata-style letter missings in a numeric column | not silently coerced to string unless declared | partial (FastAPI weight tests) |
| C2 | CSV replacing a `.dta` (plan F4) | labels unchanged; frequencies refresh | **to add** |
| D1 | DDI 2.5 with `catgry@missing="Y"`, `sumStat`, `catStat`, `wgt-var`, `<invalrng><item>` and `<range>` | round trip DDI → project → DDI | partial (fixture DDI) |
| D2 | Multi-file DDI where every file uses `V1..Vn` (duplicate VIDs) | import prefixes or reports; export must not throw `DUPLICATE_VID` (P0-11) | **to add** |
| D3 | DDI with categories that have labels but no `catStat` (codes not in data) | category kept, flagged "not in data" | **to add** |
| D4 | DDI with cross-file / dangling `wgt-var` | weight dropped with warning, import continues | **to add** |
| J1 | Project JSON with `var_catgry` + `var_catgry_labels` legacy layout | migrated on import | MICRODATA_TEST_PROJECT JSON |
| J2 | Project JSON from R/Python client with `vid` omitted / duplicate names | server mints `vid`; duplicate name refused | **to add** |

**Fixture actions**

1. ✅ Copied `spss_user_missings.sav` into `tests/fixtures/microdata/`. Still to do: add P4, P7–P9 to the FastAPI generator `tests/fixtures/make_missing_value_fixtures.py`.
2. Extend the Stata generator with S15–S17.
3. ✅ `tests/fixtures/ddi/edge_cases_ddi25.xml` — 2 files, 10 vars, D1–D4.
4. Remove or LFS the 42 MB `PAK_…json` (review P0-18); keep large data **generated**, not committed.

---

## 2. Automated tests

### 2.1 Unit tests, no DB (`php tests/<Name>_test.php`)

Fast, run on every change. Target pure functions in `Variable_service` (make them `static` / injectable where they are not).

| Test | Cases |
|---|---|
| `Variable_value_key_test.php` (have) | add: `-0`, `-0.0`, `1e3`, `0.1+0.2` float, NBSP, multibyte 255 chars vs bytes, `.a`, `.A`, `"."` (P2-9) |
| `Variable_payload_mapping_test.php` (new) | `payload_to_row` / `payload_to_categories` / `payload_to_frequencies` / `payload_to_doc`: missings from `var_invalrng.values` **and** from `is_missing` categories; duplicate keys after normalisation (`"1"`, `" 1"`, `"1.0"`) collapse with one reported drop; frequency-only rows keep **string** `value` (P2-7); computed fields not leaked into `doc` (P2-8); absent `var_catgry` key = "leave untouched" (P0-7) |
| `Variable_assemble_test.php` (new) | `assemble_from_parts`: labels ∪ frequencies join on ValueKey; codes with label only / freq only; percent denominator (decide valid vs total, P2-6); weighted vs unweighted; `var_invalrng` rebuilt; `show_*` filter; min/max precision kept (P2-5) |
| `Variable_show_freq_test.php` (new) | `resolve_show_freq` and limit helper (`variable_limits_helper.php`): explicit untick stays off (P2-12); auto ≤ labels; auto > max refused; `auto > max` config rejected |
| `Variable_missing_codes_test.php` (new) | the single helper that derives missings for consumers (P0-1 fix): `missing_codes` ∪ `is_missing`; Stata letters vs numeric; ranges (once P3 is decided) |
| JS: `node tests/Paged_grid_util_test.js` (new) | if grid helpers are extracted: percent across pages uses server total (P1-6); `buildDocumentationPatch` sends only changed keys (P1-2, P1-11) |

### 2.2 API scenarios, existing (`php tests/Scenarios/run.php`)

Keep A1–A16 green. Known red: A15 (P0-1), A16 (P0-2), A2 golden (P2-5 precision/`range.count` loss — fix, don't just `--record`).

### 2.3 API scenarios, new (A17+)

Each creates a throwaway project, asserts, deletes. Grouped by risk.

> **ID mapping (2026-11-12).** The runner took some IDs for other scenarios than the tables below planned. Written and in the runner: A17, A22 / A22B / A22C, A23, **A26 = partial DDI import** (planned "A27"), **A27 = hidden statistics write-back** (F-38), A31 copy project, A32 new version, A33 / A33B lock, A34 permissions, A35, **A36 = move / `after_uid` / `name_auto`** (planned "A38"), A37 by-name readers, A38 atomic persist, A41 / A41B upgrade, A42 v1 gate, A44 DDI `<invalrng>`. Renumbered for the unwritten ones: JSON round trip (planned "A26") → **A43**; dictionary CSV round trip (planned "A28") → **A46**; delete cascade + groups (planned "A32") → **A32b**; "A36 list paging 2,000 vars" and "A37 20,000 frequency rows" → fold into the §2.6 benchmarks; "A38 move" → A36; "A40 batch bad item" → covered by the `bulk-edit` browser spec and A9; new **A47 / A48 / A49** = untested routes (finish-plan §5.0). Read the tables below with this mapping.

**Import from data files (needs FastAPI + worker)**

| ID | Steps | Assert |
|---|---|---|
| A17 | Upload `spss_user_missings.sav` (A15 twin) | P1–P6 table above; export SPSS → re-read with FastAPI → user missings and range preserved |
| A18 | Upload `frequency_limits_test.dta` | each var gets the reason in the generator header; tick Frequencies on `age`, `income`, `hhid` + regenerate → computed / computed / refused; refused list is empty, never trimmed |
| A19 | Upload S15–S17 fixture | shared label sets, UTF-8, long labels survive JSON + DDI export |
| A20 | Replace `.dta` with a version that adds a variable, drops one, renames one, changes labels | new var added, dropped var reported/stale, `data_changed` / `is_stale` set (P2-14); label choice follows plan F3 |
| A21 | Replace `.dta` with CSV (F4) | labels unchanged, frequencies refreshed |

**Recompute must not destroy user work (P0-8, P0-9) — highest value new test** — ✅ written as A22 (whole file), A22B (per variable), A22C (weighted var with `.a/.b/.c`); edits are made on `q_num_miss`

| ID | Steps | Assert |
|---|---|---|
| A22 | Import fixture; edit label text, add a category description, mark 99 `is_missing`, delete one label, add a code not in data, set `show_mean=0`, set weight, set `is_key`, add notes | snapshot via `full` |
| | Regenerate stats for one variable (`generate_summary_stats_variable`) | everything above unchanged; only `var_sumstat`, frequencies, counts changed |
| | Regenerate whole file (dictionary import path) | same |
| | Change weight → `is_stale`; recompute → weighted stats present, stale cleared | |

**Missing values end to end (P0-1, P2-10)**

| ID | Steps | Assert |
|---|---|---|
| A23 | On imported `stata_extended_missings.dta`: add 98 as missing on `q_num_miss` via PATCH | `var_invalrng` includes 98; stats marked stale; recompute excludes 98 from mean |
| | Export Stata / SPSS / CSV | export request carries the missing list (inspect job params); re-read file: `.a/.b` stay extended missings in Stata, 98 is user-missing in SPSS |
| | Un-mark `is_missing` on 98 | removed from `var_invalrng` too (single owner) |
| | Delete the `.a` category | `.a` still a missing code (or documented as removed) |

**Exchange round trips**

| ID | Steps | Assert |
|---|---|---|
| A24 ✅ | DDI fixture D1 → import → export DDI → import into new project → export | fingerprint equal (cats/missings/sumstats/weights); DDI markup `catgry@missing`, `catStat`, `sumStat`, `invalrng`, `wgt` |
| A25 ✅ | D2 multi-file duplicate VIDs → import → export DDI/JSON | no `DUPLICATE_VID`; IDs unique; cross-file/dangling weights dropped; same-file kept (P0-11, P2-13) |
| A26 | JSON export → import: weights resolved by VID; `sum_stats_options` kept; no internal keys (`sort_order`, `distinct_value_count`…) in NADA payload (P2-13) | |
| A45 | Import JSON in NADA's legacy weight form: `age` has `var_wgt: "V12"`, `var_is_wgt: "not-wgt"`; `wt` (V12) has `var_is_wgt: "wgt"`; also put the weight variable after the variables that use it (later batch) and add a second file with its own `V12` | `age` weighted by `wt` in the same file (uid stored, export writes `var_wgt_id: "V12"`); `age.var_wgt` = 0, `wt.var_wgt` = 1; the other file's `V12` not used; DDI export: `wgt-var="V12"` on `age`, `wgt="wgt"` on `wt` (F-44, P2-13) |
| A27 | Partial import (categories on/off, match by file + var name) onto a v2 project with edits | edits not overwritten by stale blob; categories honour option (P0-3) |
| A28 | Data dictionary CSV export → edit → import (V18) | names/labels/docs round trip; missings column populated from tables |
| A29 | `validate_datafile_export` on a project with an invalid Stata label (e.g. non-integer code) | reports invalid (P0-4) |
| A30 | PDF / HTML / Croissant / project preview endpoints | 200; variable count > 0; one category with freq + % present |

**Copy / version / delete**

| ID | Steps | Assert |
|---|---|---|
| A16 (fix) | duplicate file | categories, frequencies, stats, doc, `show_*`, weight remapped to the copy |
| A31 | Duplicate project; create version | per-variable `full` equal (uids mapped); weights inside copy; `data_version` = current (P2-23) |
| A32 | Delete variable / file / project | child tables empty for those uids; group membership cleaned (P2-28); weight-referenced var delete refused (V7) |

**Authorisation and lock (P0-6, P2-4)** — table-driven, one row per write endpoint

| ID | Steps | Assert |
|---|---|---|
| A33 | Lock project; call every write route in `routes.php` / `Variables.php` (`index_post/patch/delete`, `move`, `order`, `change_case`, `rename`, `batch_*`, `categories_*`, `spread`, `import_documentation_csv`, data stats, `migrate_variables`) | all refused (403/409), DB unchanged |
| A34 | Same list with a view-only API key and with a user without project access | all refused; GETs for no-access user return 403/404 without leaking existence |
| A35 | `force` migrate as non-admin | refused (P0-14) |

**API contract / paging**

| ID | Steps | Assert |
|---|---|---|
| A36 | Project with 2,000 vars: page through list with `offset/limit`, `q` with `_` and `%` | every var exactly once; `_` search works (P1-12); `has_more` / no phantom page (P2-17) |
| A37 | Variable with 20,000 frequency rows and tied counts: cursor-page frequencies and categories, sorted both ways | no duplicates / gaps across pages; totals equal `frequency_count` |
| A38 | `move` to first, middle, last-of-page, last-of-file; concurrent moves | `sort_order` contiguous and unique; export order matches (P1-7, P2-25) |
| A39 | R/Python style: `index_post` full body with no `var_catgry` | existing categories/frequencies **not** wiped (G12) |
| A40 | Batch with one bad item | response lists the error; other items applied; status ≠ silent 200 (P1-5) |

**Upgrade (1 → 2)** — disposable DB only

| ID | Steps | Assert |
|---|---|---|
| A5, A10 (have) | | |
| A41 | Legacy blobs with: cross-file weight, dangling weight uid, null fid, empty name, truncated blob, `var_dcml=''` | migrator migrates good vars, logs bad ones, does not block the whole project (P0-12, P0-13) |
| A42 | v1 project, no upgrade: call JSON/DDI/PDF export and publish | `PROJECT_NEEDS_DATA_UPGRADE` error, **not** a valid file with zero variables (P0-10) |

### 2.4 FastAPI (`.venv/bin/python -m pytest`)

Already strong (`test_missing_values_fixtures.py`, `test_categorical_rule.py`, `test_category_value_key.py`). Add:

- the 6 current `xfail`s become pass or documented won't-fix (esp. `test_stata_export_without_missings_keeps_numeric`, SPSS `missing_ranges`);
- P4, P7–P9 cases;
- contract test: a JSON schema of the dictionary response that the editor's `DataUtils` consumes, used on both sides (stops silent drift — P2-27);
- un-ignore `tests/` in the FastAPI `.gitignore` so these are versioned.

### 2.5 Migration rehearsal on a copy of production (scripted)

The single most important pre-release test. Scripted, not manual.

```bash
# 1. restore prod dump into a scratch DB; point a scratch editor at it
# 2. for every microdata sid: export JSON + DDI  → before/{sid}.json|xml
php index.php cli/migrate_variables/all dry-run
php index.php cli/migrate_variables/all
php index.php cli/migrate_variables/failed
# 3. export again → after/{sid}.*; normalise (drop uid/timestamps, sort vars/cats) and diff
```

Pass when: `pending` = 0; every `failed` row has a known reason and a fix path; the only diffs are documented intentional ones (e.g. label-only categories now separate from frequencies). Record runtime and peak memory of the biggest project (P2-20). Needs a small `tests/Scenarios/export_all.php` helper (reuse `lib.php` normaliser).

### 2.6 Performance benchmarks (scripted, numbers recorded per run)

Generate synthetic projects (Python + pyreadstat, same style as `make_frequency_limits_fixture.py`):

| Shape | Measure | Target (agree before release) |
|---|---|---|
| 5,000 vars × 10k rows | import job time; list page (100) API time; open-variable API time; doc PATCH time | list < 300 ms, open < 500 ms, PATCH < 200 ms |
| 1 var with 50k categories | categories/frequencies page time; full DDI export time + memory | page < 300 ms |
| 200 projects × 500 vars in DB | list query time (P2-18 unscoped aggregate) with `EXPLAIN` | no full scan of `variable_*` |
| 1M rows × 50 vars | stats job wall time + FastAPI memory | — |

Run with `curl -w '%{time_total}'` loops or a tiny PHP timer in `tests/Scenarios/bench.php`; store results in `tests/Scenarios/bench-results.md` so regressions are visible.

### 2.7 Browser tests (Playwright, since 2026-11-10)

`npm run ui` in the tests repo (`ui/playwright.config.js`, Chromium; `ui/global-setup.js` creates a throwaway site admin through `ui/helper.php`, logs in through the real form; each spec imports its own fixture project). Specs: `batch-sum-stats` (P1-1), `bulk-edit` (P1-2, P1-5), `variable-info` (P1-6, P1-11), `open-and-save` (P1-10), `categories-grid` (P1-4), `selection` (P1-3), `reorder` (P1-7, P1-13) — 14 tests. Each fails on the old UI. Decision 2026-11-12: UI actions without a spec get their **endpoints** covered by API scenarios (A47–A49) and the interaction by the manual pass (P1-19); no further specs are required before merge.

---

## 3. Manual tests

Use `docs/variable-subsystem/plan.md` §14 (F*, V*, C*, X*, G*) as the master checklist. Below are **focused sessions** that cover what automation can't see (rendering, interaction, perceived performance) plus UI regressions from review P1. Use the fixtures from §1 so the expected values are known.

### M1 — Variables list at scale (≈30 min)

Project: synthetic 5,000-var file.
- Page sizes 25/100/500/"show all"; scroll and time it; no frozen tab (P1-15).
- Search by name with `_`, by label, clear search (P1-12, P1-13).
- Select rows on page 1, change page → selection cleared or kept by uid, never applied to wrong rows (P1-3).
- Delete the last var on the last page → page clamps (P1-13).
- Drag-reorder within page, to last slot of a non-last page (P1-7); reload; export order matches.
- Prev/next in doc pane at page boundaries.
- Weight dialog when > 500 numeric vars (P1-17).

### M2 — Variable editing & save safety (≈30 min)

Project: MICRODATA_TEST_PROJECT.
- Edit label, question, universe, notes; switch variable fast before autosave → edit is saved on the right variable (P1-10).
- Info pane min/max/decimals edits persist or are read-only (P1-11).
- Two browsers, same variable, edit different fields → both survive or a conflict is shown (G9).
- Bulk edit 10 selected vars, some never opened → only the changed field is written (P1-2).
- Spread metadata to selected vars; then reload → categories/frequencies of targets unchanged unless chosen (V13).
- Network tab: a label edit sends a small PATCH, not the whole variable.

### M3 — Categories, frequencies, missings (≈45 min)

Project: import `stata_extended_missings.dta` and `spss_user_missings.sav`.
- `q_ext`: Categories tab shows `.a/.b` labelled + missing flag; Statistics tab shows `.a/.b/.c` frequencies and stats excluding them.
- `code_lz`: `01` and `1` never merged in any view (grid, PDF, DDI).
- `str_letters`: `a/b/c` are data, not missings.
- `income_lbl_missing`: no frequency table, counts shown, skip banner rules (S7).
- `inc` (SPSS range): how the range is shown and exported — record vs expected.
- Edit a label in the paged grid, switch variable within 500 ms → no write to the new variable (P1-4).
- Add a code not in data; remove a label for an observed value; clear all; "create categories from frequencies" (C2–C6).
- Frequency % on page 2 equals % in DDI/PDF (P1-6).
- Mark/unmark missing; recompute; numbers move as expected (A23 by hand).
- 50k-category variable: grid usable, search works.

### M4 — Recompute and replace data (≈30 min)

- Do all edits in A22, then "Regenerate stats" for one var and for the file → nothing user-authored lost (P0-8/9).
- Replace data with a modified `.dta`, then with CSV (F3, F4): label prompt/behaviour, stale indicators, added/removed vars visible.
- Frequency limits: on `frequency_limits_test.dta`, skip banner text and tick-then-regenerate flow for every reason.

### M5 — Import / export / publish (≈45 min)

- Import DDI D1/D2, project JSON, partial import (categories on/off) (X1–X4).
- Export DDI 2.5, JSON, ZIP, PDF, HTML, preview, Croissant; open each, spot-check `q_ext`, `hhweight`, `urbrur` (X5–X9).
- Export data as Stata/SPSS/CSV; open in Stata/SPSS (or R `haven`): value labels, `.a` missings, SPSS user-missing ranges (F6).
- Publish to a test NADA; check variable count, categories, weights on the NADA page (X7). Weights (F-44): the weight variable shows "Weighted: Yes", a weighted variable links to its weight variable, and NADA's DDI export has `wgt` / `wgt-var`.
- Duplicate file, duplicate project, create version; open the copy and compare a few vars (F12, X10, X11).

### M6 — Upgrade & cutover (≈30 min, staging)

- Open a v1 project before upgrade → blocked page with CLI command (plan §1.3); try export via API → error, not empty file (G6, P0-10).
- Run upgrade; open; compare a few vars with pre-upgrade export (G7); re-run → skipped (G8).
- A project with a bad blob → logged, rest of the site fine (P0-13).

### M7 — Permissions, lock, i18n, accessibility (≈20 min)

- Lock project, try every editing action in UI (G1); view-only user (G2).
- Switch UI language (es/fr/uz) on new screens: no raw keys (P1-17).
- Keyboard-only through the grids; screen-reader labels on footer nav (P1-18); narrow window layout.

---

## 4. Release gate

Commit to `develop` when:

1. P0-1 … P0-14 fixed, each with its test from §2 (P0-15 … P0-18 hygiene done before the first commit).
2. All unit tests (§2.1) and scenarios A1–A42 green on a **disposable** DB, with FastAPI + worker running (no SKIPs).
3. FastAPI pytest green; `xfail`s resolved or accepted in writing.
4. Manual sessions M1–M5 done on the fixtures; findings filed.

Release to production when additionally:

5. Migration rehearsal (§2.5) on a prod copy: `pending` = 0, diffs reviewed, runtime known for the maintenance window.
6. Benchmarks (§2.6) meet the agreed targets.
7. M6–M7 done on staging; FastAPI version pinned in release notes.

## 5. Suggested order of work

1. Fixtures (§1 actions) — half a day; unblocks everything.
2. A22 (recompute preserves edits) and A23 (missings end to end) — they guard the two worst data-loss paths, and fail today.
3. A33/A34 (lock + ACL table) — cheap, table-driven, covers many endpoints at once.
4. Unit tests §2.1 alongside each P0 fix.
5. Round trips A24–A28, copy/delete A31–A32, upgrade A41–A42.
6. Paging/contract A36–A40, then benchmarks and the prod-copy rehearsal.
7. Manual sessions M1–M7 once the P0s are closed (earlier passes find bugs we already know about).
