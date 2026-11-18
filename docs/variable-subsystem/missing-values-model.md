# Missing values — data model review and proposal

Status: **approved 2026-11-01; slices 1, 2 and 3 done** · column drop pending — see §8
Goal: one clean place for missing-value declarations (codes, ranges, Stata extended missings), shown correctly in the UI and used correctly by stats and data export. No duplicate or half-filled fields.
Related: missing-values-review.md (behaviour by path), FINDINGS F-07, F-09, F-18, F-20…F-24, decisions D-04, D-06, D-07.

---

## 1. What exists today

### 1.1 Where "missing" is stored

| # | Field | Holds | Written by (microdata) | Read by | Problem |
|---|---|---|---|---|---|
| 1 | `editor_variables.user_missings` varchar(300) | comma list | nothing (since v2); legacy and v1 only | nothing for microdata since F-01; still copied by duplicate file / project versions | dead duplicate; 196 of 2,723 v2 rows still carry a stale value |
| 2 | `editor_variables.missing_codes` JSON | list of codes (ValueKey strings) | persist, PATCH `var_invalrng`, migrator | assemble, stats job, export, validation | no ranges; no kind (code vs Stata `.a`) |
| 3 | `variable_categories.is_missing` | flag per labelled code | category PATCH, copy-to, DDI / JSON import | assemble (∪ with #2), JSON writer, DDI writer | second owner of the same fact (F-07); only covers codes that have a label row; 0 rows set locally |
| 4 | `editor_variables.metadata` → `var_invalrng` | blob copy | v1 only | migrator | goes away with the blob (slice 10) |
| 5 | Exchange JSON `var_invalrng.values` | derived #2 ∪ #3 | assemble | UI, all exporters | no `ranges`; not in any schema |
| 6 | `variable_stats.sum_stats` → `invd` | count of all invalid cases (system + declared) | stats job | UI ("System missing" row), exports | UI labels it "System missing" (wrong once codes are declared) |
| 7 | `Sysmiss` pseudo-category | invented at export = `invd` | `Project_json_writer` | JSON / DDI / reports | double counts declared missings (F-09) |
| 8 | `show_missing`, `show_invd` | display options | UI | UI, export filter | both toggle the same "missing" row; meaning unclear |

Local database (2026-11-01): 2,723 v2 variables, 294 with `missing_codes`, 196 with a leftover `user_missings`, **0 categories flagged `is_missing`**; 294 declared codes have no category row (e.g. unlabelled `.c`).

### 1.2 Logic duplicated in code

The rule "missing = codes ∪ flagged categories" is re-implemented in `Variable_service::assemble`, `Variable_service::missing_codes_by_name`, `Variable_service::effective_missing_codes`, `Project_json_writer` (≈ line 421), `Editor_DDI_Writer` (≈ 457), `Editor_variable_model::variable_missing_codes`, and the Vue components (`VariableIsMissing`, `isMissingValue`). Each copy can drift.

### 1.3 UI today

| Place | Shows / edits | Problem |
|---|---|---|
| Info pane → "Missing" | `var_invalrng.values` as a list of text values | no ranges; no hint whether `a` means Stata `.a` |
| Categories grid (paged) | labels | **no missing column**: users cannot see or set which codes are missing |
| Statistics → frequencies | "missing" tag on rows | rows for missing codes absent after recompute (F-18) |
| Statistics → "System missing" row | `invd` | includes declared missings — mislabelled |
| Summary-stats options | `missing` and `invd` checkboxes | overlap |

---

## 2. Proposed model

### 2.1 One table owns declarations

```sql
CREATE TABLE variable_missing (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  variable_uid  INT NOT NULL,
  sid           INT NOT NULL,
  kind          ENUM('value','range','extended') NOT NULL,
  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL, -- ValueKey (kind=value); a–z (kind=extended)
  range_min     DOUBLE NULL,  -- kind=range; NULL = open (SPSS LO)
  range_max     DOUBLE NULL,  -- kind=range; NULL = open (SPSS HI)
  sort_order    INT NOT NULL DEFAULT 0,
  created       INT NULL,
  changed       INT NULL,
  UNIQUE KEY uq_missing_value (variable_uid, kind, value),
  KEY idx_missing_sid (sid),
  CONSTRAINT fk_missing_variable FOREIGN KEY (variable_uid)
    REFERENCES editor_variables (uid) ON DELETE CASCADE
);
```

| Kind | Meaning | Example | Source |
|---|---|---|---|
| `value` | a data value declared missing | `98`, `"NA"` (string var) | SPSS discrete, DDI `<item>` / `catgry@missing`, editor |
| `range` | inclusive numeric range, either end open | `-9 … -1`, `LO … 0` | SPSS, DDI `<range>`, editor |
| `extended` | Stata extended missing, stored as the bare lowercase letter | `a` (shown `.a`) | Stata file, DDI / JSON `.a`, editor |

Why a table rather than a JSON column: typed columns (no string parsing of ranges), constraints (no duplicates, cascade on delete), one query per file for exports and the stats job, same pattern as categories / frequencies / stats. Volume is tiny (a few rows per variable).

Why `extended` is its own kind: today code guesses ("single letter ⇒ Stata missing") in the editor (`is_valid_stata_missing_value`) and in FastAPI (`isalpha()` in the SPSS export, which also turns a legitimate string missing like `"NA"` into system missing). An explicit kind removes the guess and fixes F-22 (`a` vs `.a`): input `.a`, `.A`, `a` on a numeric variable all become `extended a`.

### 2.2 Everything else is derived, not stored

| Fact | Derived from | Replaces |
|---|---|---|
| Category is missing | its code is a `value`/`extended` row, or inside a `range` | `variable_categories.is_missing` (drop) |
| `var_invalrng` in exchange JSON | `{values: [...value, ".a"...], ranges: [{min, max}]}` | #2, #5 |
| Frequency row is missing | same rule, at read time | — |
| User-declared missing count | sum of frequencies of missing codes / range values | — |
| System missing count | **stored** `variable_stats.sysmiss_count` (new, from FastAPI) | `Sysmiss` invented from `invd` (#7) |

`invd` stays as DDI defines it (all invalid cases). `sysmiss_count` is stored because it cannot be derived when frequencies are skipped (limits).

One helper, `Variable_service::missing_declarations($uids)`, returns the rows; one function, `Variable_service::is_missing_value($value, $declarations)`, applies the rule. Every reader listed in §1.2 uses these two; the copies are deleted.

### 2.3 Fields removed

| Field | When |
|---|---|
| `editor_variables.missing_codes` | after the 2 → 3 upgrade (§4) |
| `variable_categories.is_missing` | after the 2 → 3 upgrade |
| `editor_variables.user_missings` | with the blob (`schema-drop-variable-metadata-later.sql`); stop copying it now |
| `show_missing` vs `show_invd` | keep one meaning each: `show_invd` = the invalid count in sumStat; `show_missing` = list missing codes/rows in frequency tables and reports |

---

## 3. Flows on the new model

### 3.1 Import

| Source | → `variable_missing` |
|---|---|
| Stata upload | FastAPI `var_invalrng.values` letters → `extended`; numeric codes → `value` |
| SPSS upload | `values` → `value`; `ranges` → `range` (F-20 done in FastAPI) |
| CSV upload | nothing declared (user adds) |
| DDI | `catgry@missing="Y"` and `<invalrng><item>` → `value` (`^\.[a-z]$` → `extended`); `<range min max>` → `range` (exclusive bounds: warn, treat inclusive); `Sysmiss` category → not a declaration, its catStat → `sysmiss_count` |
| Project JSON / ZIP | `var_invalrng.values` / `.ranges`, `catgry.is_missing` → as above |
| Partial import | same mapping; "missing codes" follows the categories option |
| Recompute | never writes declarations (persist_computed already leaves them) |

### 3.2 Editing (UI and API)

- **Info pane → Missing values**: two lists — values (text; Stata letters shown and entered as `.a`) and ranges (min / max, either may be blank = open). Validation: range only on numeric variables; `extended` only on numeric variables.
- **Categories grid**: new "Missing" checkbox per row = add / remove a `value` / `extended` declaration. Rows inside a declared range show "missing (range)" read-only. Declared codes without a label row are listed as "missing, no label" so users see `.c` and can label it.
- **API**: PATCH `var_invalrng: {values, ranges}` replaces declarations; category PATCH `is_missing` edits the same rows. Any change marks stats stale (already done for codes).

### 3.3 Statistics (FastAPI request / response)

- Request `missings`: `{name: [98, "a", {"lo": -9, "hi": -1}]}` — FastAPI already accepts this (F-20).
- Response must add: frequencies for declared missing codes (F-18: count before blanking, flagged missing) and `sysmiss_count`.

### 3.4 Display

| Where | Shows |
|---|---|
| Statistics tab | Valid N (`vald`), **System missing** (`sysmiss_count`), **Declared missing** (`invd − sysmiss_count`), frequency rows for missing codes tagged missing |
| Categories grid | Missing column (§3.2) |
| Info pane | values + ranges |
| PDF / HTML / preview | same as Statistics tab, plus the declaration list |

### 3.5 Export

| Target | Values | Ranges | Extended `.a` | Over limit / impossible |
|---|---|---|---|---|
| Stata `.dta` | not expressible | not expressible | written as `.a` | export validation lists the variables; data kept as values |
| SPSS `.sav` | numeric and string (≤ 3) | 1 range + 1 value | becomes sysmis | validation error when > 3 values or > 1 range (F-23) |
| CSV | data as is | — | letter | — |
| DDI 2.5 | `<invalrng><item>` + `catgry@missing="Y"` | `<invalrng><range min max>` | `catValu .a`, missing="Y" | — |
| Project JSON | `var_invalrng.values` | `var_invalrng.ranges` | `".a"` | — |
| Data dictionary CSV | "missing" column: `98; .a; -9..-1` | | | |
| NADA publish | via JSON (NADA ignores `invalrng`; categories carry `is_missing`) | | | |

---

## 4. Upgrade (data_version 2 → 3)

A new step in `Project_data_migrator` (same runner, log and lock as 1 → 2):

1. For each variable: `missing_codes` codes → `value` rows (letter on a numeric variable → `extended`); `variable_categories.is_missing = 1` codes → `value` rows (deduplicated).
2. Verify: assembled `var_invalrng.values` before and after are the same set (allowing `a` ↔ `.a` spelling).
3. Bump `data_version` to 3 in the same transaction.
4. When every project is ≥ 3: drop `missing_codes`, `variable_categories.is_missing`, and (with the blob) `user_missings`.

Ranges that were lost before F-20 cannot be recovered from the database. Offer "Re-read missing values from data file" per file (explicit, because it replaces user edits to declarations), which calls FastAPI on the stored source `.sav`.

---

## 5. What else must be fixed for "shown and exported correctly"

| Item | Where | Finding |
|---|---|---|
| Frequencies for missing codes | FastAPI | F-18 |
| `sysmiss_count` from FastAPI; drop invented `Sysmiss` | FastAPI + `Project_json_writer` | F-09 |
| UI "System missing" row uses `sysmiss_count` | Vue | F-25 (new) |
| Categories grid missing column | Vue | F-26 (new) |
| SPSS export: string user missings treated as Stata letters (`isalpha`) | FastAPI `prepare_data_for_spss_export` | F-27 (new) |
| SPSS export limits validated | editor `Datafile_export` | F-23 |
| CSV NA tokens | FastAPI | F-24 |
| Weighted variable with `.a` | editor `DataUtils` dtypes | F-04 |

## 6. Tests that prove it

| Test | Proves |
|---|---|
| Unit: `is_missing_value` (value, extended, open/closed range, string vs numeric) | one rule |
| Migrator 2 → 3 on a copy with codes, flagged categories, letters | no declaration lost; verify step |
| A17 (SPSS) passes fully: range survives recompute; `.sav` export has range + 999 | ranges end to end |
| A23: un-tick category 98 removes the declaration | single owner (F-07) |
| New A43: DDI with `.a` + Stata upload into same file → one category row, Stata export keeps `.a` labels | F-22 |
| New A44: DDI round trip with `<invalrng><item>` and `<range>` | DDI in / out |
| Baseline S2/S3 + S5 (export re-read) on all fixtures | display + export unchanged except intended |

## 8. Build status

| Slice | Scope | State |
|---|---|---|
| 1 Backend | table + migration `20261118000005_variable_missing_table`; `Editor_variable_missing_model`; `Variable_service` rules (`canonical_code`, `normalize_missing`, `missing_to_invalrng`, `is_missing_code`, `display_code`, `missing_for_data_api`); PATCH / categories / copy-to / persist / persist_computed / assemble / list APIs; stats job; data export + validation (`missings_for_format`); CSV dictionary; DDI import / export; JSON / partial import merge; project copy; upgrade step 2 → 3 (`migrate_missing_v3`, `PROJECT_DATA_VERSION = 3`) | **done 2026-11-01**. Tests: `tests/Variable_missing_test.php` (40 checks), A13 (updated), A15 (`.a`), A17 (passes fully), A23 (only F-18 left), A44 (new, DDI round trip). Local v2 projects upgraded: 1,865 variables, 294 declarations, 0 mismatches |
| 2 UI | Right column is one scrolling section (no split bar): **Categories** (value labels only; Value / Label column filters; drag disabled while filtered) → **Missing values** (codes as editable table rows + Add row; ranges as Min / Max table rows, empty = LO / HI, numeric only; no labels) → **Variable information** (no missing field). Statistics label "Missing (system and declared)" until slice 3. API: categories list `value_q`, `labl_q` (+ `missing` filter kept for API callers), `missing_by`; category save returns `var_invalrng`. Strings en / fr / es (uz English placeholders) | **done 2026-11-01** — built, adjusted after review, **verified in the UI by the user** |
| 3 FastAPI | `MissingTally` (`src/utils/declared_missings.py`): missing-code frequency rows + `sysmiss_count` on full, chunked and CSV reads; SPSS export keeps string-variable codes. Editor: `variable_stats.sysmiss_count` (migration `20261118000006`), import from `Sysmiss` rows, JSON / DDI `Sysmiss` from the real count, Statistics tab split rows | **done 2026-11-01**. FastAPI 161 tests pass (+7); editor 17 scenarios pass incl. A15 (sums to 200) and A23 |
| Later | drop `editor_variables.missing_codes`, `variable_categories.is_missing`, `user_missings` once all projects ≥ 3 | pending |

Ops: deploy FastAPI with the editor (slice 3 changes the stats response); `php index.php cli/migrate/latest` (creates `variable_missing`, adds `variable_stats.sysmiss_count`), then `php index.php cli/migrate_variables/all` (step 2 → 3) on every environment before users open projects.

## 7. Decisions (approved 2026-11-01 with the defaults below)

1. Table `variable_missing` (recommended) vs JSON column on `editor_variables`.
2. `extended` as its own kind, stored as bare letter, shown as `.a` (recommended).
3. Category `is_missing` becomes derived (recommended) — users mark missing via declarations; the grid checkbox edits them.
4. Store `sysmiss_count` (recommended) and stop inventing `Sysmiss`.
5. Meaning of `show_missing` vs `show_invd` (§2.3).
6. Whether to offer "Re-read missing values from data file" for projects that lost ranges.
