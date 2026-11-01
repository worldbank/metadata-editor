# Test catalogue

What tests exist for the editor and the FastAPI data service, what each kind covers, how to run it, and the gaps we know about. Status figures are from 17 Oct 2026.

Two repos are involved:

- **Editor** — this repo (`metadata-editor-feature`). PHP / CodeIgniter 3 plus Vue 2.
- **FastAPI** — `metadata-editor-fastapi`. Reads Stata / SPSS / CSV, computes the data dictionary (stats, frequencies), exports data files.

---

## 1. Kinds of tests at a glance

| Kind | Repo | Needs running services | Run |
|---|---|---|---|
| Python unit / fixture tests (pytest) | FastAPI | No | `.venv/bin/python -m pytest` |
| PHPUnit suite | Editor | No | `cd tests && ./vendor/bin/phpunit` |
| Standalone PHP test scripts | Editor | No (a few load CI files) | `php tests/<Name>_test.php` |
| Standalone JS tests | Editor | No | `node tests/<Name>_test.js` |
| API scenario tests (A1–A44) | Editor | Editor; A15 also FastAPI + job worker | `php tests/Scenarios/run.php` |
| Fixture generators | Both | No | see §5 |

---

## 2. FastAPI: pytest

Config: `pytest.ini` (`testpaths = tests`, `pythonpath = .`). Use the `.venv` interpreter; `venv313` does not have pytest installed.

```bash
cd metadata-editor-fastapi
.venv/bin/python -m pytest
.venv/bin/python -m pytest tests/test_missing_values_fixtures.py -rxX   # show expected failures
```

> **Note:** the FastAPI `.gitignore` ignores the whole `tests/` directory, so none of these files are in git today.

### By area

| File | Tests | Style | What it covers |
|---|---|---|---|
| `test_categorical_rule.py` | 28 | pure logic | Whether a variable gets a frequency list: label-surplus rule, auto/max limits, explicit `categorical`, SPSS measure, Stata label ⇒ discrete, `distinct_value_count` / `labelled_value_count`. |
| `test_category_value_key.py` | 11 | pure logic | Category value keys (`1` vs `"1"` vs `1.0` join; `"01"` stays distinct). Python twin of the editor's ValueKey. |
| `test_weights_data_dictionary_csv.py` | 11 | CSV written in the test | Weighted frequencies / mean / stdev, weight and field missings (letters `a`/`b`/`c`, `-1`), degenerate weights. |
| `test_stata_missing.py` | 13 | pure logic | `src/utils/stata_missing.py`: detecting `.a`–`.z` letters in mixed columns, leaving pure string columns alone, replacing declared + inferred missings. |
| `test_missing_values_fixtures.py` | 34 (6 xfail) | real `.dta` / `.sav` fixtures | Data dictionary and export on files with special missings. See §2.1. |
| `test_dta_reader.py` | 15 | real files + mocks | Stata reading: chunking, encoding fallbacks. BOL/IDN cases need `BOL_DTA_PATH` / `IDN_DTA_PATH` and skip otherwise; Brazil case uses `tests/data/Brazil-2025-full data.dta`. |
| `test_dta_chunked_stats.py` | 3 | in-memory | `ChunkedDictionaryStats` accumulates the same stats as a single read. |
| `test_sav_reader.py` | 10 | mocks | SPSS reader: chunk threshold, metadata reads. |
| `test_data_dictionary_sav.py` | 2 | mocks | SPSS path through the data dictionary. |
| `test_path_security.py` | 6 | pure logic | Path validation / traversal protection. |
| `test_timeseries_*.py` | 17 | pure logic | Timeseries DSD headers, time-period validation, chart year gaps. |
| `test_stata_underscore_export.py` | — | **not a test** | Top-level script; fails at collection (pyreadstat rejects `_my_var`). |

### 2.1 Special-missing fixture tests

`tests/test_missing_values_fixtures.py` runs the real `DataDictionary` and `ExportDatafile` on two generated files. Each variable in a fixture is one case, with fixed counts, so tests assert exact numbers.

**`tests/data/stata_extended_missings.dta`** (200 rows)

| Variable | Case |
|---|---|
| `q_ext` | Labelled 1/2, labelled `.a`/`.b`, unlabelled `.c`, system missing |
| `age_ext` | Continuous, unlabelled `.a`, no value labels |
| `q_num_miss` | Labelled 1–3 plus numeric missing codes 98/99 (labelled) |
| `income_lbl_missing` | Continuous; only `.a`/`.b` carry labels |
| `str_letters` | String of single letters `a`/`b`/`c` (real data) |
| `str_mixed` | String `"1"`, `"2"`, `"x"` (real data) |
| `code_lz` | String codes with leading zeros `01`/`02`/`10` |
| `int_date` | `%td` date |
| `wgt` | Weight with zeros and one system missing |

**`tests/data/spss_user_missings.sav`** (200 rows)

| Variable | Case |
|---|---|
| `q2` | Nominal, labelled, discrete user missings 8/9 |
| `sat` | Ordinal 1–5, labelled |
| `inc` | Scale with missing range −9..−1 plus 999 |
| `name` | String id |
| `dob` | Date |

What is asserted:

- Committed fixtures match the generator (regenerate and compare).
- Stata `.a/.b/.c` are excluded from stats (valid 140, invalid 60), reported in `var_invalrng`, and their labels kept in `var_catgry_labels`.
- With the editor's string missings (`["98","99"]`), codes are excluded from stats but **kept in frequencies with `is_missing=1`**. With int missings they vanish from frequencies (pinned so a change is noticed).
- Pure string columns of letters are data, not missings.
- Date detection (Stata `%td`, SPSS `DATE11`), SPSS measure levels, weighted frequencies excluding extended missings.
- Stata export keeps `.a/.b/.c`, their labels, string codes with leading zeros and date formats. SPSS export turns extended missings into system missing and declares numeric `missing_ranges`. CSV export writes the letters.
- Stata export with labels but no `missings`: fails, because the unlabelled `.c` is never declared.

### 2.2 Known gaps (xfail, strict)

These fail today. `strict=True` means a fix makes them XPASS and fail the run, so remove the marker with the fix.

| Test | Gap |
|---|---|
| `test_stata_string_with_digits_and_letter_keeps_letter` | In a Stata **string** column of digits plus a letter, the letter is treated as an extended missing and the column becomes numeric. |
| `test_stata_leading_zero_codes_preserved` | All-digit Stata string columns are coerced to numeric in the data dictionary, so `01`/`02` frequencies become `1`/`2`. |
| `test_spss_discrete_user_missings_from_file` | SPSS user missings live in `meta.missing_ranges`, which the data dictionary never reads; on first import 8/9 count as valid. |
| `test_spss_missing_range_from_file` | Same for ranges (−9..−1) and 999. |
| `test_stata_export_without_missings_keeps_numeric` | If the editor sends no `missings`, export does not fall back to the file's own `missing_user_values`; numeric variables with `.a` are written as **strings**. |
| `test_spss_export_keeps_user_missing_values` | `ExportDatafile` reads `.sav` without `user_missing=True`, so user-missing values (8/9) become system missing on export. |

### 2.3 Status

- 135 passed, 5 skipped, 6 xfailed.
- 1 failed, already failing before this work: `test_sav_reader.py::TestShouldUseChunkedSavRead::test_true_when_rows_exceed_threshold` expects `/tmp/test.sav` to exist.
- 2 files fail at collection:
  - `test_stata_underscore_export.py` (not a test)
  - `test_timeseries_chart_year_gaps.py` (imports `_chart_time_as_four_digit_year`, which no longer exists)

To run everything else, pass `--ignore` for those two files.

---

## 3. Editor: unit-level tests

### 3.1 PHPUnit

Isolated composer project in `tests/` (`composer.json`, `phpunit.xml`, `bootstrap.php`). PHPUnit 9.6, PHP 7.3 platform.

```bash
cd tests && composer install && ./vendor/bin/phpunit
./vendor/bin/phpunit --testsuite VariableGroups
```

Suites in `phpunit.xml`:

| Suite | Files | What it covers |
|---|---|---|
| MetadataChangeLog | `MetadataChangeLog/*Test.php` | Change records, nested array diffs, normalization, reverse patches |
| Microdata | `Microdata/ImportJsonMetadataLargeFileTest.php` | Large JSON metadata import |
| ImportPackage | `ImportPackage_peek_test.php`, `ImportPackage_match_test.php` | Package peek / match on import |
| VariableGroups | `VariableGroups/*Test.php` | Variable group concepts, tree, round trip |
| Notifications | `Notification_service_test.php`, `User_notifications_render_test.php`, `Project_publish_ready_notify_test.php` | Notification service and rendering |
| Catalog | `Catalog_*_test.php`, `Publish_intake_test.php`, `Project_publications_intake_test.php` | NADA publish options/forms, intake |
| GIS | `Gis_bounding_box_test.php` | Bounding boxes |
| DDI | `Ddi_utils_prefix_vid_test.php` | DDI variable id prefixes |

Status: 128 tests, 1 failure, already failing before this work: `Catalog_publish_options_test::test_validate_nada_strict_submit_requires_repositoryid`.

Some `*_test.php` files extend `TestCase` but are not listed in `phpunit.xml`: `Editor_template_codelist_util_test.php`, `Editor_template_vocabulary_validate_test.php`, `Oidc_user_resolver_test.php`, `Template_import_uid_conflict_test.php`. Run them by path from `tests/`: `./vendor/bin/phpunit <file>`.

### 3.2 Standalone PHP scripts

Plain PHP files with their own asserts; exit non-zero on failure. No database unless noted.

```bash
php tests/Variable_value_key_test.php
```

Variable-subsystem related:

| File | What it covers |
|---|---|
| `Variable_value_key_test.php` | `ValueKey` normalization: `1`/`"1"`/`1.0` join, `"01"` stays distinct, missing letters, length limits |
| `Variable_missing_test.php` | Missing-value rules in `Variable_service` (no DB) |
| `Data_dictionary_csv_test.php` | `Data_dictionary_csv` helper |
| `Data_structure_csv_import_test.php` | Indicator DSD CSV import (not microdata variables) |

Others cover templates, schemas, SDMX, project status/validation, resources, worker heartbeat, and metadata assessment: `Editor_*`, `Schema_*`, `Sdmx_*`, `Project_*`, `Microdata_resource_*`, `Worker_heartbeat_test.php`, `Metadata_assessment_*`. Each file's header comment shows how to run it.

### 3.3 Standalone JS

```bash
node tests/Bounding_box_util_test.js
node tests/Field_validation_rules_util_test.js
node tests/Template_defaults_util_test.js
```

They load the Vue helper source from `application/views/metadata_editor/` and assert on it.

---

## 4. Editor: API scenario tests (black box)

`tests/Scenarios/run.php` drives a **running editor** through its public API, the same path as the UI and the R/Python clients. Each scenario creates throwaway projects and deletes them. Details and setup: `tests/Scenarios/README.md`.

```bash
cp tests/Scenarios/config.local.php.example tests/Scenarios/config.local.php   # base_url + api_key
php tests/Scenarios/run.php            # all
php tests/Scenarios/run.php A15        # one
php tests/Scenarios/run.php --record   # refresh A2 golden
```

| ID | Purpose | Needs FastAPI |
|---|---|---|
| A1 | Empty microdata project; JSON and DDI export | No |
| A2 | Import fixture package; 49 vars, spot-checked freqs/sumstats on five vars, weights, unique DDI ids; optional `--record` golden | No |
| A3 | Migrate; change one label; categories/frequencies unchanged | No |
| A4 | Export JSON → import into new project → exports match | No |
| A5 | Legacy (v1) → v2 upgrade via CLI: dry-run, write, JSONL log, idempotent, conflict + `force`; export unchanged | No |
| A6 | Compact list API after migrate; `offset`/`limit`/`q` | No |
| A7 / A7b | Documentation save ignores `var_catgry`; label case change keeps freqs | No |
| A8 | Categories / frequencies / stats endpoints; PATCH label keeps freqs | No |
| A9 | Batch docs, categories copy-to, batch sum-stats | No |
| A10–A13 | Further table-backed save / frequency-limit cases (see `run.php`) | No |
| A14 | Over-max frequency list refused whole; `freq` forced off; refresh leaves skip state | No |
| A15 | Upload a `.dta` with Stata `.a/.b/.c` → import job → stats, `var_invalrng` (`.a/.b/.c`), freqs incl. missing rows and Sysmiss (sum = 200) → Stata export request carries `missings` and the `.a` label → export job finishes | **Yes**, plus job worker |
| A17 | SPSS user missings (8/9, range −9..−1, 999) through upload, recompute, `.sav` export; slim single response carries `var_invalrng` | Yes + worker |
| A22 / A22B | Whole-file / per-variable recompute keep every user edit | Yes + worker |
| A22C | Weighted variable with `.a–.z` recomputes; unweighted stats unchanged by recompute | Yes + worker |
| A23 | Editor-declared 98/99: stale, recompute, frequencies, `.dta`/`.sav` export requests, export validation, one owner of "missing" | Yes + worker |
| A33 | Locked project refuses 16 variable writes; unlocked they succeed | Yes (recompute step) |
| A44 | DDI `<invalrng>` items / ranges round trip | No |

A15 prints `SKIP` (it does not fail) when FastAPI is unreachable or the import job sits pending for 30 s because no worker is running. To run it:

```bash
# FastAPI repo
.venv/bin/python -m uvicorn main:app --host 127.0.0.1 --port 8000
# editor repo
php index.php cli/worker/run --max-jobs=1 --poll-interval=2
php tests/Scenarios/run.php A15
```

> Status 2026-11-01: all scenarios pass except A16 (duplicate data file, FINDINGS F-05). Current results and next steps: `docs/variable-subsystem/PROGRESS.md`.

---

## 5. Fixtures and generators

| Fixture | Repo | Made by | Used by |
|---|---|---|---|
| `tests/fixtures/MICRODATA_TEST_PROJECT/` (JSON, DDI, `.dta` 8000×49, CSV) | Editor | Packager export | A2–A14 |
| `tests/fixtures/microdata/frequency_limits_test.dta` (12,000 rows) | Editor | `tests/fixtures/make_frequency_limits_fixture.py` | Frequency-limit checks |
| `tests/fixtures/microdata/stata_extended_missings.dta` | Editor | Copy of the FastAPI fixture | A15 |
| `tests/fixtures/microdata/PAK_2016-2022_BRSJMP_v01_M.json` (42 MB) | Editor | Real project export | Large-import checks |
| `tests/data/stata_extended_missings.dta`, `tests/data/spss_user_missings.sav` | FastAPI | `tests/fixtures/make_missing_value_fixtures.py` | `test_missing_values_fixtures.py` |
| `tests/data/Brazil-2025-full data.dta` | FastAPI | Real file (no extended missings) | `test_dta_reader.py` |

Generators use pandas + pyreadstat; run them with the FastAPI interpreter:

```bash
cd metadata-editor-fastapi
.venv/bin/python tests/fixtures/make_missing_value_fixtures.py
cp tests/data/stata_extended_missings.dta ../metadata-editor-feature/tests/fixtures/microdata/
```

---

## 6. What is still not covered

- SPSS upload through the editor (an A15 equivalent for `.sav`), blocked on the SPSS `missing_ranges` gap above.
- Partial import (`Editor_partial_import`) and `duplicate_datafile` after migration.
- Concurrent edits / project lock on the new variable write paths.
- Recompute (refresh summary stats) keeping user-entered labels on empty-label categories.
- The CSV-upload path in FastAPI with Stata-style letter missings beyond the weight tests.
- UI behaviour: manual checklist in `docs/variable-subsystem/plan.md` §14.
