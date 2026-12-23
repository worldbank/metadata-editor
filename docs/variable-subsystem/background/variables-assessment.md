# Microdata Variables — Data Model & UI Assessment

## 1. Database Schema: `editor_variables`

### Column Structure

```
uid           int, AUTO_INCREMENT, PRIMARY KEY
sid           int NOT NULL         — project/study ID
fid           varchar(45)          — file identifier (e.g. F1, F2)
vid           varchar(45)          — variable identifier (e.g. V1, V2)
name          varchar(100)         — variable name
labl          varchar(255)         — variable label
metadata      mediumtext           — base64 + PHP serialize blob
sort_order    int default 0
user_missings varchar(300)         — comma-separated missing value codes
is_weight     int default 0
field_dtype   varchar(30)
field_format  varchar(50)
var_wgt_id    int                  — FK to uid of weight variable (unenforced)
is_key        int
interval_type enum('discrete','contin')
```

**Only one index:** `idx_sid_fid_name` on `(sid, fid, name)`

---

## 2. Data Model Issues

### 2.1 Missing Foreign Key Constraints — HIGH RISK

None of the relationships are enforced at the database level:

| Column | Should Reference | Constraint |
|--------|-----------------|-----------|
| `sid` | `editor_projects.id` | None |
| `fid` | `editor_data_files.file_id` | None |
| `var_wgt_id` | `editor_variables.uid` | None |

Orphaned variables accumulate silently when projects or data files are deleted. Cascade delete is delegated to application code — if a controller fails or is bypassed (e.g. direct API call), orphans are permanent with no way to detect them.

### 2.2 No Transaction Support — HIGH RISK

Bulk operations (`bulk_upsert`, `set_sort_order`, variable rename) perform multiple sequential DB statements with no transaction wrapping. The rename flow is particularly dangerous:

1. `UPDATE editor_variables SET name=...` — succeeds
2. `Editor_datafile_model->rewrite_csv_header()` — may fail

If step 2 fails, the database says one variable name but the CSV data file has another. There is no rollback. This is a live data consistency bug.

### 2.3 The Metadata Blob — MEDIUM RISK

The `metadata` column stores the entire variable's structured metadata as `base64(serialize($php_array))`. This includes nested structures like `var_catgry`, `var_sumstat`, `var_invalrng`, `var_format`, etc.

Problems this creates:
- **You cannot query metadata fields** — no SQL `WHERE var_catgry = ...` possible
- **Normalization runs on every read** — `normalize_variable_metadata()` is called on every detailed read to fix invalid stored values, but fixes are never persisted
- **No schema validation** — structure is only validated at runtime; corrupt metadata fails silently
- **PHP-specific format** — ties persistence to PHP; migration to another runtime requires deserialization first

### 2.4 Data Duplication Between Columns and Metadata Blob — MEDIUM RISK

Several fields exist in both the table columns and inside the metadata blob:

| Column | Metadata Equivalent |
|--------|-------------------|
| `is_weight` | `var_wgt` inside metadata |
| `var_wgt_id` | `var_wgt_id` inside metadata |
| `interval_type` | `var_intrvl` inside metadata |
| `field_dtype` | `var_format.type` inside metadata |

Synchronization logic lives in `get_variable_core_fields()` and `normalize_variable_metadata()`. These run on read and write, but the logic diverges — for example, `var_wgt_id` is removed from metadata when `dtype='character'`, but the column may not be cleared consistently. Any missed sync path creates silent inconsistency.

### 2.5 Inadequate Indexing — MEDIUM RISK

The single composite index `(sid, fid, name)` only benefits name-based lookups. Frequently executed queries are unindexed:

| Query | Missing Index |
|-------|-------------|
| `key_variables()` — `WHERE sid=? AND is_key=1` | `(sid, is_key)` |
| `select_all()` ordered by `sort_order` | `(sid, fid, sort_order)` |
| `count_all()` — `WHERE sid=?` | `(sid)` |
| `check_weight_variable_usage()` — `WHERE sid=? AND var_wgt_id=?` | `(sid, var_wgt_id)` |

On large surveys (thousands of variables), these will degrade noticeably.

### 2.6 No Unique Constraints — MEDIUM RISK

There is no database-level uniqueness on:
- `(sid, fid, vid)` — duplicate VIDs can be created
- `(sid, fid, name)` — duplicate variable names can coexist in same file

Both are prevented at the application layer only. A concurrent request, a bulk import edge case, or a direct DB write can bypass this. Variable name uniqueness is required by DDI and downstream consumers.

### 2.7 VID Assignment Logic — LOW-MEDIUM RISK

When creating a new variable, the code finds the maximum existing `V{n}` VID across the entire project, then uses `V{max+1}`. This:
- Scans all variables on every insert
- Relies on a naming convention with no enforcement
- Has no uniqueness constraint to back it up
- Can collide if a VID was manually set outside the convention

### 2.8 No Concurrency Control — LOW-MEDIUM RISK

There is no `updated_at` timestamp, no `version` column, and no optimistic locking on `editor_variables`. In a multi-user environment, two users editing the same variable will silently overwrite each other. The last write wins with no indication that data was lost.

### 2.9 Missing Value Sync Logic — LOW RISK (design smell)

`sync_invalrng_and_is_missing()` performs a one-way sync: if categories have `is_missing=1`, it extracts values to `var_invalrng.values` and then removes `is_missing` from all categories. This means:

- The canonical source of missing-value info shifts between reads and writes
- Re-importing the same data twice produces different results
- The logic is non-reversible

### Summary Table

| Issue | Risk | Impact |
|-------|------|--------|
| No foreign key constraints | HIGH | Orphaned records, silent data loss |
| No transactions on bulk ops | HIGH | Inconsistent DB/file state after partial failure |
| Metadata as serialized blob | MEDIUM | Unqueryable, fragile, PHP-locked |
| Column/metadata duplication | MEDIUM | Silent inconsistency on missed sync |
| Missing indexes | MEDIUM | Performance degradation on large datasets |
| No unique constraints on vid/name | MEDIUM | Duplicate variables possible |
| No concurrency control | MEDIUM | Silent overwrites in multi-user use |
| VID auto-assignment | LOW | Fragile at scale |
| Missing value sync side effects | LOW | Non-idempotent behavior |

---

## 3. UI Components

There are 12 Vue.js components covering variable management:

| Component | Purpose |
|-----------|---------|
| `vue-variables-component.js` | Main list view, search, selection |
| `vue-variable-edit-component.js` | Full detail editor with tabs |
| `vue-variable-categories-component.js` | Value labels + frequencies |
| `vue-variable-weights-component.js` | Weight assignment |
| `vue-variable-groups-component.js` | Grouping/organization tree |
| `vue-dialog-variable-selection-component.js` | Variable picker (all files, virtual scroll) |

---

## 4. What the List View Actually Displays

The list is intentionally lean. It only needs:

```
uid, vid, name, labl, sort_order, field_dtype, is_weight, is_key, fid
```

This is a critical insight: loading full metadata for every variable in the list is wasteful. The current API has a `detailed=1` flag but the list view loads all variables per-file without pagination, which means for a 5,000-variable survey, every variable's full serialized metadata blob gets deserialized and sent to the browser.

---

## 5. Loading Strategy

1. **Per-file, on-demand** — variables are loaded when a file tab is first opened, cached in Vuex by `fid`. This is good.
2. **"Load all" mode** — two operations bypass this: the **variable groups editor** and **spread metadata** both call `loadAllVariables()`, pulling all files simultaneously. With thousands of variables, this is expensive.
3. **No pagination in the UI** — the backend supports `offset/limit` but no UI component uses it. The entire file's variable set is loaded at once.
4. **Weight picker dialog** — uses virtual scrolling (400px viewport, 40px rows) but still loads all variables from all files into memory first.

---

## 6. Variable Metadata Structure (What's in the Blob)

The full metadata object sent on every save includes:

```
Core fields:    vid, name, labl, var_intrvl, var_dcml, var_wgt, var_wgt_id
Format:         var_format { type, schema, category, URI }
Location:       loc_start_pos, loc_end_pos, loc_width, loc_rec_seg_no
Categories:     var_catgry [ { value, labl, stats: {freq,wfreq,pct,vpct}, is_missing } ]
Cat labels:     var_catgry_labels [ { value, labl } ]
Value ranges:   var_valrng { range: { min, max } }
Invalid ranges: var_invalrng { values: [] }
Summary stats:  var_sumstat [ { type, value } ]
Stats options:  sum_stats_options { wgt, freq, missing, vald, min, max, mean, ... }
Text/docs:      var_txt, var_universe, var_concept, var_codinstr, var_imputation
Questions:      var_qstn_preqtxt, var_qstn_qstnlit, var_qstn_postqtxt, var_qstn_ivuinstr
Coverage:       var_resp_unit, var_std_catgry
```

`var_catgry` is the largest part — it contains one record per value label **with frequency statistics**. A variable with 1,000 coded values has 1,000 category entries, each with up to 4 stat values. This dominates payload size.

The UI **caps category display at 500** and shows a warning above 5,000. This is a workaround for a fundamentally large data structure.

---

## 7. Write Patterns

| Operation | Frequency | Scope | Notes |
|-----------|-----------|-------|-------|
| Single variable save | Very high | 1 variable | 500ms debounce on every keypress |
| Rename | Occasional | File-wide | Must rewrite CSV header atomically |
| Reorder | Occasional | File-wide | Sends full sorted UID array |
| Batch sum stats | Occasional | File, by interval type | One API call |
| Change case | Rare | File-wide | Name + label transformation |
| Delete | Occasional | Array of UIDs | Checks weight usage first |
| Bulk upsert (import) | Import-time | Full file | DDI import, CSV import |

The single-variable save is the hottest write path — every edit is debounced and sent in full, including the entire metadata blob.

---

## 8. Multi-Variable Editing

When multiple variables are selected (shift-click or ctrl-click), only 13 fields are editable:

```
var_txt, var_universe, var_concept,
var_qstn_preqtxt, var_qstn_qstnlit, var_qstn_postqtxt,
var_codinstr, var_imputation, var_qstn_ivuinstr,
var_resp_unit, sum_stats_options, var_wgt_id, var_wgt
```

Fields that differ across selected variables show as blank (indeterminate). On save, only non-null fields are applied to each selected variable. This is effectively a patch operation — not a full replacement — and the current model doesn't represent that distinction cleanly.

---

## 9. CSV Synchronization Dependency

Variable `name` is the join key between the metadata DB and the actual CSV data file. Every rename operation must:

1. Update `editor_variables.name` in DB
2. Call `rewrite_csv_header()` to update the physical CSV file

These two operations are **not transactional**. The UI calls them sequentially. If step 2 fails, the metadata and CSV are permanently out of sync. The "columns diff" check (`/api/datafiles/columns_diff`) exists specifically to detect this broken state.

---

## 10. Performance Observations

| Scenario | Current Behavior | Problem |
|----------|-----------------|---------|
| Open file tab (1,000 vars) | Load all, decode all metadata | Full blob deserialization × 1,000 |
| Variable groups view | Load all vars, all files | Worst case: 10 files × 1,000 vars |
| Weight picker | Load all vars, all files, virtual scroll | All in memory even with virtual scroll |
| Single variable save | Send full metadata blob | Includes unchanged categories |
| Batch rename | Per-variable DB update loop + CSV rewrite | No transaction |
| Count query | Full `COUNT(*)` per file, no index | Scans without index on `(sid, fid)` |
| Key variables | `WHERE is_key=1`, no index | Full scan |

---

## 11. Access Pattern Tiers

From the UI analysis, the access patterns fall into four tiers:

### Tier 1 — List (hot, read-heavy)
Fields needed: `uid, vid, name, labl, sort_order, field_dtype, interval_type, is_weight, is_key, fid`
- Frequency: Every time a file tab is opened; refreshed after edits
- Volume: Up to 10,000 rows per file
- No metadata blob needed

### Tier 2 — Single Variable Detail (frequent reads/writes)
Fields needed: All core fields + question text + documentation + value/invalid ranges + stats options
- Frequency: Every variable click + every debounced keystroke (500ms)
- Volume: 1 row at a time
- Categories NOT needed unless the Categories tab is open

### Tier 3 — Categories (large, occasionally accessed)
Fields needed: `{ value, labl, stats: {freq, wfreq, pct, vpct}, is_missing }` per category
- Frequency: Only when the categories tab is open for a specific variable
- Volume: Up to 5,000+ rows per variable — often larger than the variable record itself
- UI already treats this as a separate concern with its own cap logic (500 display, 5,000 warning)

### Tier 4 — Bulk/Batch (occasional, file-wide)
Fields needed: Efficient filter by `(sid, fid)` + `interval_type` or `is_key` or `var_wgt_id`
- Frequency: Import, rename, stats update, reorder
- Volume: Entire file in one operation

---

## 12. Category Data: Detailed Assessment

### 12.1 The Two Structures

There are two separate arrays stored inside the metadata blob for every variable:

**`var_catgry`** — mixed: value codes + user labels + computed statistics
```json
[
  {
    "value": "1",
    "labl": "Male",
    "stats": [
      { "type": "freq",  "value": "4532", "wgtd": "" },
      { "type": "freq",  "value": "4891", "wgtd": "wgtd" },
      { "type": "pct",   "value": "48.3", "wgtd": "" },
      { "type": "vpct",  "value": "49.1", "wgtd": "" }
    ],
    "is_missing": null
  }
]
```

**`var_catgry_labels`** — labels only, no statistics
```json
[
  { "value": "1", "labl": "Male" },
  { "value": "2", "labl": "Female" }
]
```

Missing value codes have a third home:
```json
"var_invalrng": { "values": ["99", "98"] }
```

### 12.2 Why Two Arrays Exist

`var_catgry_labels` exists specifically to **survive statistics recomputation**. When frequency stats are recomputed from data, `var_catgry` is overwritten. Without a separate store, user-entered labels would be lost. This was added as a protective workaround, not an intentional design decision.

The UI reflects this split: the **Categories tab** binds directly to `var_catgry_labels` for editing. The **frequencies table** merges both at render time via a computed property:

```javascript
// 1. Take statistics from var_catgry (up to 500 rows)
// 2. Build lookup map from var_catgry_labels
// 3. Override labl on each row using the lookup
```

`var_catgry_labels` is authoritative for labels; `var_catgry` is authoritative for statistics.

### 12.3 The `var_catgry.labl` Dead Field

`var_catgry` has its own `labl` field per row. It is populated at import time but never updated again — the UI edits `var_catgry_labels` instead, and the export ignores `var_catgry[n].labl` in favour of `var_catgry_labels`. This means:

- `var_catgry[n].labl` is stale from the moment the user edits any label
- It can silently diverge from `var_catgry_labels` with no warning
- It is stored in the blob on every save — wasting space for data that is never read

### 12.4 The `is_missing` Lifecycle

`is_missing` exists on category rows **during DDI import only** — it is a transit field, not a stored field:

```
DDI XML: <catgry missing="Y"><catValu>99</catValu>
    ↓
Parser sets: var_catgry[n].is_missing = "1"
    ↓
sync_invalrng_and_is_missing() runs on save:
  - Extracts values where is_missing=1 → writes to var_invalrng.values
  - Deletes is_missing from all category rows
    ↓
On export (Project_json_writer.php):
  - Reads var_invalrng.values
  - Reconstructs is_missing=1 on matching category rows for output
```

The canonical store is `var_invalrng.values`. However, this sync only runs at import time — manually editing `var_invalrng.values` in the UI does not propagate back to category rows until the next export reconstruction. The two representations can diverge in the interim.

### 12.5 `sum_stats_options.freq` and Category Destruction

`sum_stats_options` is a per-variable object with 10 boolean flags:

| Flag | Meaning |
|------|---------|
| `freq` | Frequency table (`var_catgry`) |
| `wgt` | Weighted statistics |
| `missing` | Missing value counts |
| `vald` | Valid count |
| `min/max/mean/stdev` | Numeric summary stats |

Default values by data type:

| Type | freq | wgt | min/max/mean/stdev |
|------|------|-----|-------------------|
| numeric, discrete | ✓ | ✓ | ✓ |
| numeric, continuous | ✗ | ✓ | ✓ |
| character/fixed | ✗ | ✗ | ✗ |
| date, discrete | ✓ | ✗ | ✓ |

When `freq` is set to `false`, the model **deletes `var_catgry` entirely**:

```php
if ($variable['sum_stats_options']['freq'] === false) {
    unset($variable['var_catgry']);  // ALL statistics removed
}
// var_catgry_labels is left intact
```

When `freq` is re-enabled and statistics are recomputed, `var_catgry` is rebuilt from data and user labels are restored from `var_catgry_labels`. This only works safely if `var_catgry_labels` was populated before `freq` was disabled. If it was not, labels are permanently lost with no warning.

### 12.6 Export Reconstruction

The export path in `Project_json_writer.php` reveals the intended canonical structure. It does **not** export `var_catgry` as stored — it rebuilds it:

```php
// var_catgry_labels is the primary source
foreach ($var_catgry_labels as $label_item) {
    $value = $label_item['value'];
    $stats = $catgry_by_value[$value]['stats'];        // look up from var_catgry
    $is_missing = in_array($value, $var_invalrng_values);
    $export_catgry[] = [
        'value'      => $value,
        'labl'       => $label_item['labl'],
        'stats'      => $stats,
        'is_missing' => $is_missing
    ];
}
```

**Any value in `var_catgry` that has no matching entry in `var_catgry_labels` is silently dropped from export.** If a data file has 5,000 distinct values but the user only labeled 200, the exported DDI contains only 200 categories. There is no warning.

### 12.7 Data Loss Risks

| Scenario | What Happens | Severity |
|----------|-------------|----------|
| `freq=false` set before labels are extracted | `var_catgry` deleted, `var_catgry_labels` empty | HIGH — labels permanently lost |
| Variable has 5,000 values, user labeled 200 | Export contains only 200 rows | HIGH — 4,800 values silently dropped |
| Statistics recomputed (data re-analysed) | `var_catgry` overwritten | MEDIUM — labels safe only if in `var_catgry_labels` |
| User edits label, stats not yet recomputed | Old stats exported alongside new label | MEDIUM — stale stats, no indication |
| `var_catgry.labl` and `var_catgry_labels.labl` diverge | Export uses `var_catgry_labels` version | LOW — dead data, not harmful |
| `var_invalrng.values` edited in UI | `is_missing` not updated until next export | LOW — interim divergence |

### 12.8 Scale Problem

For a variable with 5,000 distinct coded values:

| Structure | Rows | Fields per row | Approx serialized size |
|-----------|------|---------------|------------------------|
| `var_catgry` | 5,000 | value, labl, stats (4 entries) | ~500 KB |
| `var_catgry_labels` | 5,000 | value, labl | ~150 KB |
| Combined in one blob | — | — | ~650 KB per variable |

This entire blob is deserialized on every variable read, even when the caller only needs `name` and `labl` for a list view. A file with 1,000 variables where 200 have large category sets can return and deserialize hundreds of megabytes for a simple list load.

### 12.9 Root Cause Summary

Three logically distinct concerns are stored in two overlapping arrays with no clean separation:

| Concern | Nature | Current Home |
|---------|--------|-------------|
| Value labels | User-authored, permanent | `var_catgry[n].labl` AND `var_catgry_labels` (duplicated) |
| Frequency statistics | Computed, replaceable | `var_catgry[n].stats` |
| Missing value markers | Metadata, derived | `var_invalrng.values` (canonical) + `var_catgry[n].is_missing` (transit) |

There is no single source of truth for any of the three. Labels exist in two places and can diverge. Statistics are destroyed and rebuilt on recomputation. Missing value markers are written during import, removed, then reconstructed on export.

---

## 13. Proposed New Data Model

### 13.1 Tables

| Table | Action | Purpose |
|-------|--------|---------|
| `editor_variables` | Restructured | Blob → `detail` JSON + dedicated columns; proper indexes and FKs |
| `editor_variable_value_labels` | New | Single source of truth for user-authored value labels |
| `editor_variable_cat_stats` | New | Per-value frequency/other statistics, open stat type set |
| `editor_variable_groups` | Serialization only | PHP serialize → JSON; no structural change |
| `editor_variables_sort_tmp` | Drop | Replaced by transactional batch UPDATE |

### 13.2 Key Changes to `editor_variables`

**Removed**: `metadata` blob, `user_missings VARCHAR(300)`

**Added**:

`missing_values JSON` — array of missing value codes, e.g. `["99","98"]`. This is a direct replacement for `user_missings` but with important differences in role and format:

| | `user_missings` (removed) | `missing_values` (new) |
|--|--------------------------|------------------------|
| Type | `VARCHAR(300)` | `JSON` |
| Format | Comma-separated string: `"99,98,-1"` | JSON array: `["99","98","-1"]` |
| Length cap | ~10–15 codes before truncation | No practical limit |
| Role | Derived cache — `var_invalrng.values` in blob is canonical | Canonical source — blob no longer stores `var_invalrng` |
| Comma-in-value bug | Silent split on `explode(',', ...)` | No ambiguity |
| SQL queryable | Only with unreliable `LIKE '%99%'` | `JSON_CONTAINS(missing_values, '"99"')` |

Single source of truth. Available on the variable row with no extra query.

`stat_opt_freq`, `stat_opt_wgt`, `stat_opt_missing`, `stat_opt_vald`, `stat_opt_min`, `stat_opt_max`, `stat_opt_mean`, `stat_opt_mean_wgt`, `stat_opt_stdev`, `stat_opt_stdev_wgt` — TINYINT(1) columns replacing the `sum_stats_options` object in the blob. Dedicated columns allow a single `UPDATE ... WHERE sid=? AND fid=? AND interval_type=?` for batch operations. Previously required deserializing every variable's blob.

`detail JSON` — Tier 2 narrative/technical fields only. No category data, no scalar fields. Contents:
```
var_txt, var_universe, var_concept, var_codinstr, var_imputation,
var_resp_unit, var_std_catgry, var_dcml, var_format,
loc_start_pos, loc_end_pos, loc_width, loc_rec_seg_no,
var_valrng, var_sumstat, var_qstn_preqtxt, var_qstn_qstnlit,
var_qstn_postqtxt, var_qstn_ivuinstr
```

`schema_version TINYINT NOT NULL DEFAULT 0` — tracks migration state per row, enabling gradual migration without a flag day:

| Value | Meaning |
|-------|---------|
| `0` | Original — `metadata` blob only, no new columns populated |
| `1` | Columns migrated — `detail` JSON, `missing_values`, `stat_opt_*` populated; blob still present |
| `2` | Fully migrated — child tables populated; blob can be dropped |

The application branches on this value to decide which read/write path to use. The migration script sets it only after successfully completing each phase for a given row, making the migration restartable. A simple `SELECT schema_version, COUNT(*) FROM editor_variables GROUP BY schema_version` shows migration progress at any time.

**Indexes added**:
- `idx_list (sid, fid, sort_order, uid)` — covering index for Tier 1 list queries
- `UNIQUE (sid, fid, name)` — enforces name uniqueness at DB level
- `UNIQUE (sid, vid)` — enforces VID uniqueness at DB level
- `idx_var_wgt_id (var_wgt_id)` — weight resolution lookups

**FK constraints added**: `sid → editor_projects.id`, `(sid, fid) → editor_data_files(sid, file_id)`, `var_wgt_id → editor_variables.uid` — all with CASCADE DELETE or SET NULL.

### 13.3 `editor_variable_value_labels`

One row per value per variable. Replaces `var_catgry_labels` from the blob.

| Column | Purpose |
|--------|---------|
| `var_uid` | FK → `editor_variables.uid` CASCADE DELETE |
| `sid` | Denormalized for project-wide operations |
| `value` | The coded value (e.g. "1", "99") |
| `labl` | User-authored label |
| `is_missing` | Derived from `editor_variables.missing_values`; materialized for fast Tier 3 reads |
| `sort_order` | Display order |

### 13.4 `editor_variable_cat_stats`

One row per value + stat type + weighted flag. Replaces the `stats` array inside `var_catgry` from the blob.

| Column | Purpose |
|--------|---------|
| `var_uid` | FK → `editor_variables.uid` CASCADE DELETE |
| `value` | The coded value; logical join to `editor_variable_value_labels` |
| `stat_type` | Open set: `freq`, `pct`, `vpct`, `cumFreq`, etc. — whatever the DDI source provides |
| `stat_value` | DECIMAL(20,6) |
| `is_weighted` | 1 when `wgtd='wgtd'` in DDI source |

Stat types are **not constrained** — the DDI parser and writer are type-agnostic and pass through whatever `type` attribute appears in `<catStat>` elements. Fixed columns were rejected as they would silently drop non-standard stat types from externally imported DDI.

Write pattern: DELETE all rows for `var_uid`, then bulk INSERT. Matches the replace-on-recompute semantics of the current system.

### 13.5 How the Four Tiers Map to the New Schema

| Tier | Query | Tables hit |
|------|-------|-----------|
| 1 — List | `SELECT uid,vid,name,labl,sort_order,field_dtype,interval_type,is_weight,is_key FROM editor_variables WHERE sid=? AND fid=? ORDER BY sort_order` | `editor_variables` only — index-only read |
| 2 — Detail | `SELECT *, detail FROM editor_variables WHERE uid=?` | `editor_variables` only |
| 3 — Categories | Separate queries for labels + stats | `editor_variable_value_labels`, `editor_variable_cat_stats` |
| 4 — Bulk/batch | `UPDATE ... WHERE sid=? AND fid=? AND interval_type=?` | `editor_variables` only, all indexed |

---

## 14. Proposed Schema Field Outline

### `editor_variables`

```
uid                  INT AUTO_INCREMENT PK
sid                  INT NOT NULL              → editor_projects.id
fid                  VARCHAR(100) NOT NULL     → editor_data_files(sid, file_id)
vid                  VARCHAR(100) NOT NULL
name                 VARCHAR(100) NOT NULL
labl                 VARCHAR(255) NOT NULL
sort_order           INT NOT NULL DEFAULT 0
is_weight            TINYINT(1) NOT NULL DEFAULT 0
is_key               TINYINT(1) NOT NULL DEFAULT 0
field_dtype          VARCHAR(30)               e.g. numeric, character, date, fixed
field_format         VARCHAR(50)
interval_type        ENUM('discrete','contin')
var_wgt_id           INT                       → editor_variables.uid (self-ref)
missing_values       JSON                      e.g. ["99","98","-1"] — canonical, replaces user_missings
stat_opt_freq        TINYINT(1) NOT NULL DEFAULT 0
stat_opt_wgt         TINYINT(1) NOT NULL DEFAULT 0
stat_opt_missing     TINYINT(1) NOT NULL DEFAULT 1
stat_opt_vald        TINYINT(1) NOT NULL DEFAULT 1
stat_opt_min         TINYINT(1) NOT NULL DEFAULT 0
stat_opt_max         TINYINT(1) NOT NULL DEFAULT 0
stat_opt_mean        TINYINT(1) NOT NULL DEFAULT 0
stat_opt_mean_wgt    TINYINT(1) NOT NULL DEFAULT 0
stat_opt_stdev       TINYINT(1) NOT NULL DEFAULT 0
stat_opt_stdev_wgt   TINYINT(1) NOT NULL DEFAULT 0
schema_version       TINYINT NOT NULL DEFAULT 0  0=blob only, 1=columns migrated, 2=child tables migrated
detail               JSON                      (see below)
created              INT
changed              INT
created_by           INT
changed_by           INT
```

**`detail` JSON contents:**
```
var_txt
var_universe
var_concept
var_codinstr
var_imputation
var_resp_unit
var_std_catgry
var_dcml
var_format           { type, schema, category, URI }
loc_start_pos
loc_end_pos
loc_width
loc_rec_seg_no
var_valrng           { range: { min, max } }
var_sumstat          [ { type, value, wgtd } ... ]
var_qstn_preqtxt
var_qstn_qstnlit
var_qstn_postqtxt
var_qstn_ivuinstr
```

---

### `editor_variable_value_labels`

```
id                   INT AUTO_INCREMENT PK
var_uid              INT NOT NULL              → editor_variables.uid CASCADE DELETE
sid                  INT NOT NULL              → editor_projects.id CASCADE DELETE
value                VARCHAR(500) NOT NULL
labl                 VARCHAR(500) NOT NULL DEFAULT ''
is_missing           TINYINT(1) NOT NULL DEFAULT 0
sort_order           INT NOT NULL DEFAULT 0
```

---

### `editor_variable_cat_stats`

```
id                   INT AUTO_INCREMENT PK
var_uid              INT NOT NULL              → editor_variables.uid CASCADE DELETE
sid                  INT NOT NULL              → editor_projects.id CASCADE DELETE
value                VARCHAR(500) NOT NULL
stat_type            VARCHAR(30) NOT NULL      e.g. freq, pct, vpct, cumFreq — open set
stat_value           DECIMAL(20,6)
is_weighted          TINYINT(1) NOT NULL DEFAULT 0
```

---

### `editor_variable_groups` (unchanged structure)

```
id                   INT AUTO_INCREMENT PK
sid                  INT
metadata             JSON                      (was PHP serialize blob)
```
