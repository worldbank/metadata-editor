# Missing values — review (2026-11-01)

> **Update 2026-11-01:** F-20 fixed in FastAPI (SPSS discrete codes and ranges read from the file, applied to stats, reported as `var_invalrng = {values, ranges}`). Rows below marked F-20 now work on upload; ranges still have no editor storage (F-21), so they are lost on recompute.

How the editor and FastAPI handle declared ("user") missings, system missing, Stata extended missings (`.a`–`.z`) and missing ranges, from import through storage, statistics and export. Evidence: scenarios A15 / A23, baseline snapshots B / A (`tests/Baselines/out/*/spss_user_missings`, `stata_extended_missings`, `ddi_edge_cases`), pyreadstat metadata checks, and code. IDs refer to FINDINGS.md.

## 1. Kinds of missing value

| Kind | Example | Where it comes from |
|---|---|---|
| System missing | Stata `.`, SPSS sysmis, empty CSV cell | every format |
| Stata extended missing | `.a`–`.z`, labelled or not | `.dta` |
| SPSS discrete user missing | `8`, `9` declared missing (max 3 per variable) | `.sav` |
| SPSS missing range | `-9 THRU -1`, `LO THRU 0`, plus one discrete | `.sav` |
| Numeric code declared in the editor | `98`, `99` in a Stata or CSV variable | editor UI / API |
| Missing category | `catgry@missing="Y"` | DDI, project JSON (`is_missing`) |
| `invalrng` items / ranges | `<invalrng><item VALUE="9"/><range min="-9" max="-1"/>` | DDI |

## 2. How it is stored now (data_version 2)

| Store | Holds | Notes |
|---|---|---|
| `editor_variables.missing_codes` (JSON) | discrete codes as ValueKey strings | **no ranges** |
| `variable_categories.is_missing` | per category flag | second owner of "missing" (F-07) |
| `variable_stats.sum_stats` | `vald` / `invd` | `invd` = system missing + all declared missings |
| `editor_variables.user_missings` | legacy comma list | no longer written or read for microdata (F-01 fix) |
| Exchange JSON `var_invalrng` | `{values: [...]}` = `missing_codes` ∪ `is_missing` categories | not in any schema; no `range` key |

Stata extended missings are stored as the bare letter (`a`) when they come from a data file, and as `.a` when they come from DDI / JSON metadata. ValueKey keeps them distinct (F-22).

## 3. Path by path

| Path | System missing | Stata `.a–.z` | SPSS discrete | SPSS range | Editor-declared numeric (98/99) |
|---|---|---|---|---|---|
| **Upload `.dta`** | ✅ invd | ✅ excluded from stats, stored as `a`, labelled ones become missing categories | — | — | — |
| **Upload `.sav`** | ✅ invd | — | ❌ **counted as valid** (F-20) | ❌ **counted as valid, lost** (F-20, F-21) | — |
| **Upload CSV** | ✅ empty cell; ⚠️ also `NA`, `N/A`, `NULL`, `None`, `nan`, `#N/A` (pandas defaults; real codes like `NA` lost — F-24, from code) | as letters in a numeric column: not declared, column read as text | — | — | — |
| **Import DDI** | `Sysmiss` category dropped / rebuilt from invd | `.a` kept as `.a` (F-22) | ✅ `catgry@missing="Y"` → `is_missing` | ❌ `<invalrng><range>` ignored (F-10) | `<invalrng><item>` ignored unless also a missing category (F-10) |
| **Import project JSON** | — | as given | `var_invalrng.values` → `missing_codes` | ❌ no range format | ✅ |
| **Edit in UI / API** | — | as typed | ✅ list of values (`repeated-field`) | ❌ cannot be entered | ✅ PATCH `var_invalrng.values`; marks stats stale (F-06 fixed) |
| **Recompute (whole file / one variable)** | ✅ | ✅ codes sent (F-01 fixed); ❌ weighted var with letters fails (F-04); `.a` from metadata does not match data `a` (F-22) | sends what is stored (nothing, after F-20) | ❌ cannot send a range | ✅ excluded (A23: vald 150, mean 2) |
| **Frequencies** | `Sysmiss` row added on export, double-counts declared missings (F-09) | ❌ no frequency rows for `.a/.b` (F-18) | — | — | ❌ 98/99 rows dropped after recompute (F-18) |
| **Percent** | denominator = sum of listed frequencies incl. missing codes (D-03) | | | | |
| **Export `.dta`** | ✅ | ✅ `a–z` sent; ❌ `.a` from metadata rejected → all missings **and** all value labels of that variable dropped (F-22) | — | — | dropped by design (Stata has no numeric user missings); export validation reports it |
| **Export `.sav`** | ✅ | letters turned into sysmis | ✅ discrete codes → SPSS missing values; ⚠️ >3 codes exceeds SPSS limit, not handled (F-23, from code) | ❌ no range written (F-21) | ✅ |
| **Export CSV** | empty | letters written as text | — | — | values written as data |
| **Export DDI** | `Sysmiss` catgry (F-09) | `catgry@missing="Y"` | `catgry@missing="Y"` only for codes with a category | ❌ no `<invalrng>` written (F-10) | only if a category exists |

## 4. What this means

1. **SPSS users lose their missing-value definitions on upload** (F-20). Because pyreadstat reports SPSS missings only in `meta.missing_ranges` (discrete codes appear as one-value ranges) and FastAPI reads `meta.missing_user_values` (empty for SPSS), declared missings are counted as valid data: wrong vald/invd/mean, and nothing to write back on export. Same in FastAPI `ac543ee`. Highest-impact missing-value bug.
2. **Ranges are not modelled at all** (F-21). Even after F-20, a range has nowhere to live (`missing_codes` is a list of values), no exchange format, no UI, and cannot be sent to stats or export. Needs a design decision (D-06).
3. **Two spellings of Stata extended missings** (F-22): `a` from data, `.a` from DDI/JSON. Any project that combines imported metadata with an uploaded Stata file mixes them, and Stata export then drops the variable's labels. Pick one canonical form at the ValueKey level.
4. **Missing codes lose their frequencies** (F-18) and **Sysmiss double-counts** (F-09), so frequency tables for variables with missings are wrong in both directions.
5. What works: Stata `.a–.z` from data files, editor-declared numeric codes (after F-01), DDI missing categories, stale marking.

## 5. Suggested fixes (order)

| Step | Fix | Where | Test |
|---|---|---|---|
| 1 | ✅ done 2026-11-01: read SPSS `meta.missing_ranges`; `var_invalrng.ranges`; `missings` accepts `{lo,hi}` | FastAPI `src/utils/declared_missings.py` | FastAPI tests; A17 (q2 vald 140, inc vald 180) |
| 2 | Decide range model (D-06), e.g. `missing_codes: {"values": [...], "ranges": [{"lo": -9, "hi": -1}]}`; same shape in `var_invalrng`; DDI `<range>` in and out; stats request; SPSS export `missing_ranges` | editor + FastAPI | A17, DDI round trip A24 |
| 3 | Canonical Stata extended missing: store `a`, accept `.a` / `.A` on input (ValueKey), write `.a` in DDI if wanted | `Variable_service::value_key` + DDI writer | unit test; DDI fixture + Stata upload into one project |
| 4 | Keep frequency rows for declared missing codes (count before blanking), flagged missing | FastAPI | A23 (F-18) |
| 5 | `Sysmiss` = invd − declared-missing frequencies (or omit when unknown) | `Project_json_writer` | DDI fixture `q_resp` sums to 200 |
| 6 | Declare numeric dtypes for the CSV recompute (F-04); SPSS export >3 codes → range or validation error (F-23); CSV `keep_default_na=False` + explicit NA list (F-24) | editor `DataUtils`; FastAPI | A22C; new CSV fixture with `NA` code |
| 7 | One owner for "missing" (D-04 / F-07) | `Variable_service` | A23 |
