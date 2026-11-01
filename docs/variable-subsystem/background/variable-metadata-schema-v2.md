# Variable Metadata Schema v2

Status: Draft 0.9 (all decisions settled) · 2026-09-12
Scope: `editor_variables` and its child tables; identity of data files and variables.
Out of scope: variable groups (still a JSON blob of uids per project), translations.

A normalized storage model for microdata variables, summary statistics, and categories,
replacing the single serialized `editor_variables.metadata` blob.

---

## 1. Design principles

**Split by write frequency, not by DDI grouping.** Documentation, display options,
statistics, and categories change at different times for different reasons. Each gets its
own home so a label edit never rewrites frequencies and a re-import never rewrites labels.

**The DDI JSON stays the contract.** The REST API, DDI/JSON exporters, all four importers,
and user templates speak the `var_catgry` / `var_sumstat` shape. Tables are storage behind
one mapper (`VariableJsonMapper::assemble(uid)` / `persist(json)`, section 13); the
exchange model does not change.

**Relationships use `uid` and `id`, nothing else.** Child tables reference
`editor_variables.uid`; variables reference `editor_data_files.id`. `vid` and `file_idno`
are identifiers for people, URLs, and DDI — unique, but never joined on.

**Constraints replace cleanup functions.** Uniqueness, cascades, and collation are declared
in the schema. The normalize/sync/repair passes that guard the blob today become
unnecessary rather than being ported.

---

## 2. Entity overview

| Table | Rows (60 files, 3,000 variables) | Owner / writer |
|---|---|---|
| `editor_variables` | ≈ 3,000 | user edits, imports |
| `editor_variable_stats` | ≈ 3,000 | stats job only |
| `editor_variable_categories` | value labels | user, first import, metadata import |
| `editor_variable_frequencies` | 10⁴–10⁶, paginated | stats job only, replaced whole |
| `editor_data_files` | unchanged + `file_idno`, `data_changed` | — |
| `editor_projects` | + rollout flag, counters, threshold override | — |

---

## 3. DDL

Types assume MySQL 8 / InnoDB, `utf8mb4`.

### 3.1 `editor_variables` (final shape)

```sql
CREATE TABLE editor_variables (
  uid                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  sid                INT           NOT NULL,
  data_file_id       INT UNSIGNED  NOT NULL,        -- was fid VARCHAR; now a real FK
  vid                INT UNSIGNED  NOT NULL,        -- minted from projects.next_var_seq; immutable; rendered "V{vid}"
  name               VARCHAR(255)  NOT NULL,        -- the data column; the identifier imports match on
  labl               VARCHAR(300)  NULL,            -- D1: was 255
  sort_order         INT           NOT NULL DEFAULT 0,

  -- typed fields promoted from the blob (queried, exported to Stata/SPSS, or joined)
  field_dtype        VARCHAR(30)   NULL,            -- var_format.type: numeric|character|fixed|date
  field_format       VARCHAR(50)   NULL,            -- var_format.name (Stata/SPSS format string)
  interval_type      ENUM('discrete','contin') NULL,-- var_intrvl
  var_dcml           TINYINT       NULL,
  is_key             TINYINT(1)    NOT NULL DEFAULT 0,
  is_weight          TINYINT(1)    NOT NULL DEFAULT 0,   -- var_wgt: this variable IS a weight
  weight_uid         INT UNSIGNED  NULL,            -- weight APPLIED to this variable; same file (D9); API key stays var_wgt_id
  missing_codes      JSON          NULL,            -- var_invalrng.values; NULL when category rows exist (D3)

  -- display options, promoted from sum_stats_options (fixed vocabulary)
  show_wgt           TINYINT(1)    NOT NULL DEFAULT 0,
  show_freq          TINYINT(1)    NOT NULL DEFAULT 0,
  show_missing       TINYINT(1)    NOT NULL DEFAULT 1,
  show_vald          TINYINT(1)    NOT NULL DEFAULT 1,
  show_invd          TINYINT(1)    NOT NULL DEFAULT 1,
  show_min           TINYINT(1)    NOT NULL DEFAULT 0,
  show_max           TINYINT(1)    NOT NULL DEFAULT 0,
  show_mean          TINYINT(1)    NOT NULL DEFAULT 0,
  show_mean_wgt      TINYINT(1)    NOT NULL DEFAULT 0,
  show_stdev         TINYINT(1)    NOT NULL DEFAULT 0,
  show_stdev_wgt     TINYINT(1)    NOT NULL DEFAULT 0,

  -- everything else from the DDI var element: question texts, universe, notes, concept,
  -- std_catgry, codinstr, security, respunit, imputation, derivation, loc_*, var_format.note.
  -- Small, free text, never queried.
  doc                JSON          NULL,

  created            INT           NULL,            -- new: the table has no timestamps today
  created_by         INT           NULL,
  changed            INT           NULL,
  changed_by         INT           NULL,

  PRIMARY KEY (uid),
  UNIQUE KEY uq_var_name  (data_file_id, name),     -- requires pre-migration dedupe
  UNIQUE KEY uq_var_vid   (sid, vid),               -- holds by construction once minting is the only writer
  KEY idx_var_file_order  (data_file_id, sort_order),
  KEY idx_var_labl        (sid, labl(64)),
  FULLTEXT KEY ft_var     (name, labl),             -- grid search
  CONSTRAINT fk_var_project FOREIGN KEY (sid)          REFERENCES editor_projects   (id) ON DELETE CASCADE,
  CONSTRAINT fk_var_file    FOREIGN KEY (data_file_id) REFERENCES editor_data_files (id) ON DELETE CASCADE,
  CONSTRAINT fk_var_weight  FOREIGN KEY (weight_uid)   REFERENCES editor_variables  (uid) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dropped at the end of migration: metadata (blob), fid, user_missings (-> missing_codes),
-- and the editor_variables_sort_tmp table (replaced by a batched CASE update).
```

### 3.2 `editor_variable_stats`

```sql
CREATE TABLE editor_variable_stats (
  variable_uid         INT UNSIGNED NOT NULL,
  sid                  INT          NOT NULL,       -- denormalized for project-wide queries

  -- summary statistics: never filtered or sorted on in SQL, so stored in DDI shape as-is
  sum_stats            JSON         NULL,           -- var_sumstat: [{type, wgtd, value}]; validated on write, no "None"
  min_value            VARCHAR(100) NULL,           -- var_valrng.range.min; string: date/text variables have non-numeric bounds
  max_value            VARCHAR(100) NULL,           -- var_valrng.range.max; UNITS ("REAL") and count are derived at export

  -- control and provenance: queried, so typed
  distinct_value_count BIGINT       NULL,           -- from data; with the threshold, tells whether frequencies were stored (D5)
  source               ENUM('computed','imported') NOT NULL DEFAULT 'computed',  -- imported = from DDI/JSON, not data
  computed_weight_uid  INT UNSIGNED NULL,           -- weight actually USED for these numbers (vs variables.weight_uid = wanted)
  is_stale             TINYINT(1)   NOT NULL DEFAULT 0,  -- set on weight_uid change or data_files.data_changed; cleared on recompute
  created              INT          NULL,           -- only the job writes this row, so changed = when it was computed
  changed              INT          NULL,

  PRIMARY KEY (variable_uid),
  KEY idx_stats_sid (sid),
  KEY idx_stats_stale (sid, is_stale),
  CONSTRAINT fk_stats_variable FOREIGN KEY (variable_uid)        REFERENCES editor_variables (uid) ON DELETE CASCADE,
  CONSTRAINT fk_stats_weight   FOREIGN KEY (computed_weight_uid) REFERENCES editor_variables (uid) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Consistency check (is_stale can be re-derived at any time):
--   stale = NOT (s.computed_weight_uid <=> v.weight_uid) OR s.changed < f.data_changed
-- Frequencies stored?  rows exist.  Skipped?  no rows AND distinct_value_count > threshold.
-- Not yet computed?    no rows AND distinct_value_count <= threshold (or the threshold was raised since).
```

### 3.3 `editor_variable_categories` — value labels (user / metadata owned)

```sql
CREATE TABLE editor_variable_categories (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  variable_uid  INT UNSIGNED    NOT NULL,
  sid           INT             NOT NULL,

  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                                              -- canonical string key shared with frequencies; binary so "a" != "A"
  labl          VARCHAR(300)    NULL,
  txt           TEXT            NULL,          -- DDI catgry/txt
  is_missing    TINYINT(1)      NOT NULL DEFAULT 0,   -- catgry@missing; see D3
  sort_order    INT             NOT NULL DEFAULT 0,   -- file order on import; user may reorder

  created       INT             NULL,          -- so the replace prompt can say "N labels edited by users will be overwritten"
  created_by    INT             NULL,
  changed       INT             NULL,
  changed_by    INT             NULL,

  PRIMARY KEY (id),
  UNIQUE KEY uq_cat_value  (variable_uid, value),
  KEY idx_cat_order        (variable_uid, sort_order, id),   -- keyset pagination of the grid
  KEY idx_cat_labl         (variable_uid, labl(64)),         -- search within a variable
  KEY idx_cat_sid          (sid),
  CONSTRAINT fk_cat_variable FOREIGN KEY (variable_uid) REFERENCES editor_variables (uid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Written by: first data import (value labels from Stata/SPSS), metadata import with
-- "categories" selected, data replace when the user chooses "replace labels", and user edits.
-- Never written by recompute / refresh / column sync.
```

### 3.4 `editor_variable_frequencies` — observed values (data owned)

```sql
CREATE TABLE editor_variable_frequencies (
  variable_uid  INT UNSIGNED    NOT NULL,
  sid           INT             NOT NULL,
  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,   -- same canonical key as categories
  freq          BIGINT          NOT NULL,      -- catStat freq
  freq_wgtd     DOUBLE          NULL,          -- catStat freq wgtd="wgtd"; NULL when no weight applied

  PRIMARY KEY (variable_uid, value),
  KEY idx_freq_top (variable_uid, freq),       -- "unlabelled values, most frequent first"
  KEY idx_freq_sid (sid),
  CONSTRAINT fk_freq_variable FOREIGN KEY (variable_uid) REFERENCES editor_variables (uid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Written only by the stats job: DELETE the variable's rows + INSERT the new set, one transaction
-- per data file. Never merged, never edited. Skipped above the frequency threshold (D5).
```

Why two tables instead of one row per value: labels are owned by the user, frequencies by
the data, and the two have different lifecycles. Deleting a category must not lose the count;
replacing the data must not lose a label. With separate tables both are single statements
with no merge logic. Only `freq` exists as a category statistic (confirmed in the UI, all
exporters, and the 561,127-entry fixture); percent is derived.

### 3.5 `editor_data_files` (identity and staleness)

```sql
ALTER TABLE editor_data_files
  RENAME COLUMN file_id TO file_idno,               -- VARCHAR(50); ^[A-Za-z][A-Za-z0-9_-]*$ and not ^V[0-9]+$ (reserved)
  ADD UNIQUE KEY uq_file_idno (sid, file_idno),     -- user-editable; nothing joins on it, so a rename is one UPDATE
  ADD UNIQUE KEY uq_file_name (sid, file_name),     -- the natural key imports match on; disk paths already assume it
  ADD COLUMN data_changed INT NULL;                 -- bumped only when CSV/source content changes
                                                    -- (`changed` is also bumped by description edits; unusable for staleness)

ALTER TABLE editor_resource_data_files
  CHANGE file_id data_file_id INT UNSIGNED NOT NULL,   -- was the F-code string
  ADD CONSTRAINT fk_rdf_file FOREIGN KEY (data_file_id) REFERENCES editor_data_files (id) ON DELETE CASCADE;
```

### 3.6 `editor_projects` (rollout flag, counters, threshold)

```sql
ALTER TABLE editor_projects
  ADD COLUMN variables_schema_version TINYINT NOT NULL DEFAULT 1,   -- 1 = blob, 2 = tables; per-project rollout
  ADD COLUMN next_file_seq INT UNSIGNED NOT NULL DEFAULT 1,        -- mints file_idno "F{n}"; SELECT ... FOR UPDATE; never reused
  ADD COLUMN next_var_seq  INT UNSIGNED NOT NULL DEFAULT 1,        -- mints vid; imports reserve a block of N in one lock
  ADD COLUMN frequency_threshold INT UNSIGNED NULL;                -- per-project override of the site threshold (D5)
```

---

## 4. Identifiers

| Identifier | Where | Set by | Rule | Used for |
|---|---|---|---|---|
| `editor_data_files.id`, `editor_variables.uid` | surrogate PKs | database | immutable | every FK, join, weight reference, group membership, API addressing |
| `file_idno` | data file | minted `F{n}` from `next_file_seq`; taken from `fileDscr@ID` on DDI import when valid and free; user-editable | `^[A-Za-z][A-Za-z0-9_-]*$`, ≤50, not `^V[0-9]+$`, unique per project | URLs, UI label, `fileDscr@ID`, `var@files` |
| `vid` | variable | minted from `next_var_seq` at creation; **never** taken from a document, never edited | INT, unique per project, rendered `V{vid}` | `var@ID`, `@wgt-var`, `varGrp@var`, JSON `vid`, NADA |
| `file_name`, `name` | natural keys | upload / import / user | unique per project / per file | matching on every import; disk paths; the column in the data |

**Why VIDs collided, and why they cannot now.** The old model had two writers of `vid`:
the editor's scan-and-increment minting, and imported documents (per-file `V1…Vn` from
other tools; multi-file variables fanned out into one row per file with the same ID).
`ensure_unique_vids()` repaired the result at export time by rewriting IDs — a reader
mutating data, with the "winner" decided by string order of file IDs. With one writer
(the counter, under a row lock, never reused) `UNIQUE (sid, vid)` holds by construction,
the repair function and its ten call sites are deleted, and export is a pure read.

**Import**
- Files: match by `file_idno`, then `file_name`. New files take `fileDscr@ID` as
  `file_idno` when valid and free; otherwise mint and report.
- Variables: match by `(file, name)`. New variables get minted VIDs, reserved as one block
  per import. Document `@ID`s live only in an import-time map `(file, document id) → uid`
  to resolve `wgt-var` and `varGrp@var`, then are dropped. Optional `doc.source_id` for
  reference — never a key.
- Multi-file variables (`files="F1 F2"`) become one row per file, each with its own VID.
- Weights: `wgt="wgt"` → `is_weight`; `wgt-var` resolved through the map after all rows are
  inserted, same file only (D9); first IDREF wins, extras reported; a target flagged only by
  reference gets `is_weight = 1`. Imported weighted statistics set `computed_weight_uid`
  and `source = 'imported'`.

**Export**
`fileDscr@ID = file_idno`; `var@ID = V{vid}`; `@files`, `@wgt-var`, `varGrp@var` are joins
on `uid`. Document-wide uniqueness follows from the two unique keys and the reserved
`V[0-9]+` pattern; nothing to check or repair. JSON export carries the same values in
`file_id`, `vid`, `var_wgt_id`. NADA needs no change.

---

## 5. JSON ↔ table mapping

The mapper is one class: `assemble(uid)` builds the DDI-shaped variable JSON used by the
API and every exporter; `persist(json)` writes it back. Exporters and importers never touch
tables directly.

| DDI JSON key (unchanged) | Storage | Notes |
|---|---|---|
| `fid` / `file_id` | `data_file_id` → `editor_data_files.file_idno` | Emitted as the file's idno; resolved to `id` on input |
| `vid` | `vid` INT | Emitted as `V{vid}`; read-only — a value supplied on input is ignored |
| `name`, `labl` | columns | |
| `var_intrvl`, `var_dcml`, `var_wgt`, `is_key` | `interval_type`, `var_dcml`, `is_weight`, `is_key` | |
| `var_wgt_id` | `weight_uid` | API key unchanged; stored as uid, exported as the weight's `V{vid}` |
| `var_format.type` / `.name` / `.note` | `field_dtype` / `field_format` / `doc.var_format_note` | |
| `sum_stats_options.*` | `show_*` columns | Defaults by data type applied on insert |
| `var_sumstat[]` | `stats.sum_stats` JSON, as-is | Any DDI type round-trips; filtered by `show_*` on assemble, once |
| `var_valrng.range` | `stats.min_value`, `stats.max_value` | `UNITS` from `field_dtype`, `count` from valid count added on assemble |
| `var_invalrng.values` | `missing_codes` ∪ categories with `is_missing=1` | Assembled; D3 |
| `var_catgry[]` | `categories ⟕ frequencies`, then frequency-only rows | `stats[]` assembled as `[{type:"freq", value}, {type:"freq", wgtd:"wgtd", value}]`; frequency-only rows get an empty label and `missing` from `missing_codes` |
| `var_catgry_labels[]` | `editor_variable_categories` rows | This *is* the categories table. Backfill: labels list → categories; `var_catgry[].stats` → frequencies. Emitted on internal endpoints only until the UI rewrite (D8) |
| `update_required` | `stats.is_stale` | No longer serialized |
| `var_universe`, `var_txt`, `var_notes`, `var_concept`, `var_std_catgry`, `var_codinstr`, `var_security`, `var_respunit`, `var_imputation`, `var_derivation`, `var_qstn_*`, `var_forward`, `var_backward`, `loc_*` | `doc` JSON | Same keys; native JSON column, not PHP serialize |
| `uid`, `sid` | identity | Emitted as today |

---

## 6. Runtime behaviors

**Documentation edit (UI save, API update).** Writes `editor_variables` only: typed
columns, `show_*`, `doc`. Category label edits go through the categories endpoint and
insert/update/delete rows in `editor_variable_categories`. Neither path reads or writes
`editor_variable_stats` or `editor_variable_frequencies`.

**Recompute / replace (stats job).**
1. One transaction per data file.
2. Match dictionary rows to variables by `(data_file_id, name)`. New names are inserted with
   type defaults; existing rows keep `labl`, `doc`, `show_*` untouched.
3. Value labels: on a *first* import, or on a *replace* where the user chose "replace labels",
   insert category rows per variable that has a label set in the file (replace = delete that
   variable's rows first). On recompute, refresh, or a CSV source: do not touch categories.
4. Upsert one stats row per variable: `sum_stats`, `min_value`/`max_value`,
   `distinct_value_count`, `computed_weight_uid = variables.weight_uid`, `changed`,
   `is_stale = 0`.
5. Frequencies, when `distinct_value_count ≤ threshold` (project override, else site default):
   `DELETE ... WHERE variable_uid = ?` then batch `INSERT`. Above the threshold: delete and
   list the variable in the import report.
6. Emit the drift report (observed-unlabelled, labelled-unobserved counts per variable).
7. Commit. A failure anywhere leaves the previous stats, frequencies, and labels intact.

**Staleness.** A bump of `editor_data_files.data_changed` sets `is_stale = 1` for every
variable of that file; a change of `weight_uid` sets it for that variable. Recompute clears
it. Because `computed_weight_uid` and `changed` are stored, the flag can be re-derived and
audited (`computed_weight_uid ≠ weight_uid` or `stats.changed < data_changed`).

Naming: `weight_uid` on the variable is the weight the user *wants* applied;
`computed_weight_uid` on the stats row is the weight that *was* applied. Equal after every
recompute; different only while stale.

**Deletion.** Variable, data file, and project deletion cascade through the foreign keys.
The one non-cascading reference is the uid list inside `editor_variable_groups.metadata`;
`remove_variable_uids()` stays and must also be called from
`Editor_datafile_model::delete_variables()`, which skips it today. Weight references from
other variables become `NULL` via `ON DELETE SET NULL`.

**Copy and versioning.** `Project_versions::copy_project_variables()` and
`Editor_datafile_model::duplicate_datafile()` already build an old-uid → new-uid map. Both
gain three statements: `INSERT ... SELECT` into stats, categories, and frequencies joined on
that map, with `weight_uid` and `computed_weight_uid` remapped. VIDs travel with the rows.

**Pagination.** Variables: `WHERE data_file_id=? ORDER BY sort_order, uid LIMIT ? OFFSET ?`
with optional `MATCH(name, labl)`. Categories grid: `categories LEFT JOIN frequencies`,
keyset on `(sort_order, id)`. Unlabelled values:
`frequencies LEFT JOIN categories WHERE categories.id IS NULL ORDER BY freq DESC`, keyset on
`(freq, value)`. No JSON array is decoded to serve any of these.

---

## 7. Category and frequency rules (D4)

Two independent stores, each with one owner. **Value labels** belong to the user; the
system writes them only on a first import or when the user explicitly asks. **Frequencies**
belong to the data; every computation replaces them whole. Nothing is inferred from
per-row state — the decision is taken at the event that needs it.

| Event | Value labels | Frequencies & stats | Today (blob) |
|---|---|---|---|
| First import — Stata/SPSS with value labels | Inserted from the file, per variable that has a label set | Computed and stored | Both lists written from the stats job (`var_catgry` + `var_catgry_labels`); labels stored twice; the service emits `var_catgry[].value` as string and `var_catgry_labels[].value` as number |
| First import — CSV or file without labels | None | Computed and stored | `var_catgry` with empty labels; grid empty |
| Recompute / refresh / column sync | **Untouched** | Replaced | `var_catgry` replaced wholesale incl. labels; `var_catgry_labels` untouched; same net effect by convention |
| Replace data file — new Stata/SPSS | User asked: **replace** labels from the new file, or **keep**. Replace acts per variable that has a label set in the new file; prompt shows how many user-edited labels would be overwritten | Replaced | `var_catgry` replaced, the file's new labels discarded, stored labels list kept |
| Replace data file — new CSV | Untouched | Replaced | Same |
| Metadata import (DDI/JSON/dictionary CSV), "categories" selected | Replaced for the imported variables | Untouched (imported catStats go to frequencies only when the project has no data file) | Both lists rewritten |
| Metadata import, "categories" not selected | Untouched | Untouched | — |
| User edits a label / marks missing / reorders | Row updated; `changed_by` stamped | Untouched | Edits labels list; `var_catgry` keeps old label |
| User adds a code not in the data | Row inserted; grid shows "not in data" | — | Labels list only; exported by JSON/DDI, dropped by PDF/HTML |
| User deletes a category for an observed value | Row deleted. **Clears the label; the value stays in the frequency list** and the UI keeps showing its count ("remove label") | Untouched | Removed from labels list only; export appends it back from `var_catgry` |
| Drift after any of the above | Nothing changed automatically. Two queries report it: observed-unlabelled (one-click "add label") and labelled-unobserved ("not in data"). Can feed `project_issues` | | Detectable only by comparing two arrays in the blob; reported nowhere |
| `"01"` vs `1` | Distinct keys in both tables; visible, never merged. Canonical key: trim; numeric-looking values in shortest form (`1.0 → 1`); nothing else | | `(string)` casts at four merge sites; `"01"` dropped from PDF/HTML |
| Distinct values above the frequency threshold | Untouched | Not stored; import report; UI shows "N distinct values, above threshold T"; raise the project threshold to include (D5) | Everything stored; UI hides above 500 / 5,000 |
| Columns added/removed in replaced data | Out of scope; existing column-sync check reports it | Stats marked stale | Reported on request; one direction fixable |

What the readers see: the categories grid is `categories LEFT JOIN frequencies` ordered by
`sort_order`; the "unlabelled values" panel is the anti-join ordered by `freq DESC`;
DDI/JSON `var_catgry` is the first list followed by the second with empty labels — the
shape today's `Project_json_writer` merge produces, now from one query in the mapper.

---

## 8. API surface

Existing endpoints keep their response shape (assembled by the mapper). Added for the new UI:

| Endpoint | Purpose |
|---|---|
| `GET /editor/{sid}/variables?fid=&offset=&limit=&q=` | Paginated, searchable grid; typed columns only, no doc/stats/categories |
| `GET /editor/{sid}/variables/{uid}/categories?after=&limit=&q=&missing=` | Keyset-paginated value labels, each with its frequency or "not in data" |
| `GET /editor/{sid}/variables/{uid}/frequencies?unlabelled=1&after=&limit=` | Observed values, most frequent first; `unlabelled=1` = no category row |
| `PATCH /editor/{sid}/variables/{uid}/categories` | Batch label/missing/order edits by `id`; add rows; remove rows (for an observed value: clears the label, count stays) |
| `POST /editor/{sid}/variables/{uid}/categories/copy-to` | Replaces the client-side "spread" of `var_catgry` across variables |
| `GET /editor/{sid}/variables/{uid}/stats` | Stats row plus `is_stale` and weight provenance |
| `PATCH /editor/{sid}/variables/options` | Batch `show_*` update by uid list |
| `POST /data/{sid}/{fid}/replace` + `labels=replace\|keep` | The replace prompt's answer; ignored for CSV sources; response carries the drift report |
| `POST /data/{sid}/{fid}/stats/recompute` | Enqueue recompute for a file (existing) |

---

## 9. Migration plan

Content does not have to move up front. Migration is per project, gradual, and reversible;
a project on version 1 is untouched and served by today's code until its turn.

1. **Prerequisites (identity cleanup, per project, with a report).** Map every `fid` string
   to `editor_data_files.id` by `(sid, file_id)`; rows with no matching file are orphans —
   report, then delete or attach. Deduplicate `(data_file_id, name)`. VIDs: keep the number
   where the existing value matches `^V[0-9]+$` and is unique in the project; remint
   everything else; initialize `next_var_seq = max + 1` and `next_file_seq` likewise from
   `F{n}` values. Add `created/changed` columns now.
2. **Route every direct reader through the mapper.** These read `editor_variables.metadata`
   directly today and must call `assemble()` before any project flips: `Datafile_export`,
   `Project_versions`, `Project_publish_submit`, `Data_dictionary_csv`,
   `ImportJsonMetadata`, `Variable_groups_tree`, `DataUtils`, and several queries in
   `Editor_model` and `Editor_datafile_model`.
3. **Additive schema.** Create the tables, add the new columns, add
   `variables_schema_version`. Nothing reads them yet.
4. **Migrate one project.** One idempotent `job_queue` job per project: decode each blob
   once; write typed columns, `doc`, stats, categories (from `var_catgry_labels`; from
   `var_catgry[].labl` only when the labels list is empty), frequencies (from
   `var_catgry[].stats`). Verify by diffing the project JSON export before and after; then
   set `variables_schema_version = 2`. On failure the flag stays 1.
5. **Triggers: lazy plus a sweep.** Migrate when a project is next opened for editing, when
   it is copied or versioned (migrate the source first), and in a background sweep. Close
   the window within a release or two.
6. **Reads by version flag; writes to tables only.** No dual-write — that would recreate the
   sync problem this design removes.
7. **Rollback per project.** Assemble JSON from the tables, serialize into the frozen blob,
   set the flag to 1. Edits made on version 2 are preserved because the reverse direction
   is the same mapper.
8. **Cleanup.** After every project is on version 2: drop `metadata`, `fid`, `user_missings`,
   `editor_variables_sort_tmp`; delete the blob-path code, the four category-merge
   implementations, the normalize/sync repair functions, `populate_categry_labels()` and the
   "create categories" button, `generate_fileid()`, `get_max_vid()`, `ensure_unique_vids()`
   with its ten call sites, and `DDI_Utils::prefix_vid()` on the editor side.

---

## 10. Decisions (all settled)

| # | Decision |
|---|---|
| D1 | Label length: `VARCHAR(300)` on variables and categories; prefix indexes only |
| D2 | Display options as eleven `show_*` columns, not JSON |
| D3 | Missingness: if the variable has category rows, `categories.is_missing` is authoritative and `missing_codes` is NULL; otherwise `missing_codes`. `var_invalrng` assembled from whichever applies |
| D4 | Categories and frequencies are separate stores with separate owners (section 7). `"01"` and `1` stay distinct. Deleting a category for an observed value clears its label and keeps the count |
| D5 | Frequency volume: site thresholds (warn 1,000 / frequencies 5,000 / hard 100,000), per-project override `frequency_threshold`; no per-variable flag; storage is derivable from `distinct_value_count`. Value labels unaffected by any threshold |
| D6 | Summary statistics as a `sum_stats` JSON array in DDI shape; `min_value`/`max_value` typed; validate on write (no `"None"`) |
| D7 | Foreign keys everywhere as in the DDL; manual deletes in `delete_single_project()` stay until cleanup |
| D8 | `var_catgry_labels` is not used by external clients (R/Python packages use `var_catgry`; project JSON export already strips it; importers derive it). Emit on internal endpoints only until the UI rewrite; accept on input |
| D9 | A weight must be in the same data file; enforced in the model on every write of `weight_uid` |
| D10 | No language at the variable or category level; the project's language applies |
| D11 | Identity: `vid INT` minted from a per-project counter, immutable, never taken from imports, rendered `V{vid}`; `file_idno` (was `file_id`) alphanumeric with `_` and `-`, reserved `V[0-9]+` excluded; existing valid VIDs kept on migration; no rename warnings (NADA replaces all variables on full import) |

---

## 11. Explicitly out of scope

- **Variable groups** — still one JSON blob of uid lists per project in
  `editor_variable_groups`. Same pattern, separate change; `remap_variable_uids()` must keep
  working.
- **Data files beyond identity** — only `file_idno`, the unique keys, and `data_changed`
  change here; source-file tracking, storage paths, and the id/file_id/file_name confusion
  noted in the first review are otherwise untouched.
- **Translations** — variables remain outside the translation overlay (D10).

---

## 12. UI: from "load everything" to "load the slice you're looking at"

### 12.1 What makes the current UI heavy

| Symptom | Where | Effect |
|---|---|---|
| Store holds full metadata for every variable in the file | `loadVariables` fetches `?detailed=1` in batches of 500 and commits the lot (`index_vuetify_main_app.php:879`) | Tens of MB of JSON for a 3,000-variable file; Vue 2 makes every nested property reactive; most of it is never displayed |
| List renders every row | `<tr v-for="(variable, index) in variables">` (`vue-variables-component.js:1245`); client-side `filter()` on each keystroke; selection stored as indexes into the filtered array | No virtualization or pagination; index-based selection needs `is_navigating` / `has_clicked_edit` / `is_initializing_multi` guards |
| Every change re-serializes and re-sends the whole variable | Deep watcher on `activeVariable` compares `JSON.stringify(val)` to a copy on every mutation, then debounced `POST /api/variables/{sid}` with the full object (`vue-variables-component.js:121-165`, `591`) | Typing a label stringifies thousands of categories twice and sends them all back |
| Categories and frequencies rendered and merged client-side | `table-grid-component` is a plain `v-for` over all rows (`vue-table-grid-component.js:476`); frequencies tab merges two arrays with a `Set` on every recompute, capped at 500 by hand (`vue-variable-edit-component.js:128`) | Editor refuses above 5,000; merge cost on every render |
| Reactivity workarounds | `$forceUpdate()` in a deep watcher, repeated `JSON.parse(JSON.stringify())`, `Vue.set` in `created()` to patch shape | Symptoms of one mutable object shared by list, form, and save path |
| Page weight | 119 component views inlined as PHP into the page (2.3 MB JS, uncacheable) plus ~20 vendor scripts incl. jQuery+Bootstrap alongside Vuetify, `moment-with-locales`, `deepdash`, `vee-validate.full`; no build step; Vue 2 / Vuetify 2 (EOL) | Every page load ships and parses everything |

### 12.2 Changes

**A. Three payloads instead of one** (see section 8):
- *list row* — `uid, vid, name, labl, field_dtype, is_weight, weight_uid, is_stale, category_count`;
- *detail* — typed columns, `show_*`, `doc`, stats; one request when a variable is opened;
- *categories / frequencies* — paginated; never held in the store.

**B. Normalized store.** `variablesById[uid]` for detail (small cache with eviction),
`rowsByFile[fileId] = [uid…]` for the list. `Object.freeze()` every list row and every
frequency/stats payload — Vue skips reactivity on frozen objects. Only the variable being
edited is reactive. Select by `uid`, never by array index.

**C. Server-side list.** `GET /variables?fid&offset&limit&q` behind real pagination or a
virtual scroller fed by server pages. Search is a debounced server call (FULLTEXT index).

**D. Save what changed.** Replace the deep watcher with explicit change events from form
fields (the template-driven form already knows which key changed) and `PATCH` the changed
keys. Per-variable save state (saving / saved / failed) instead of a toast per request.

**E. Categories as their own paginated component.** `GET …/categories?after&limit&q`,
in-place row edits via `PATCH …/categories`, keyset pagination. A separate "values in data
with no label" panel reads `GET …/frequencies?unlabelled=1` sorted by frequency with
one-click "add label". No client-side merge; the server join returns each label with its
count. The frequencies tab is the same endpoint without the filter.

**F. Batch operations server-side.** Multi-select edit and "spread metadata" become one
`PATCH` with a uid list and a field patch (`/variables/options` for `show_*`,
`/categories/copy-to` for categories). Weight selection reads list rows filtered by
`is_weight`.

**G. Variable groups** load `GET /variables?sid&fields=uid,name,labl,file_idno` (rows only)
when the route opens.

**H. Reactivity hygiene.** No `$forceUpdate`, no deep watchers, no repeated JSON clones;
computed on frozen inputs; the JSON tab renders on demand.

**I. Page weight (separate track).** Inlined views → static cacheable assets; then a build
step (Vite) to bundle, minify, and split the variables module. Drop duplicate stacks.

**Framework.** The editor is one Vue app; the variables pages cannot run on Vue 3 while the
rest is Vue 2 (shared router, store, Vuetify CSS). The rewrite stays on the shipped
Vue 2.7.16 + Vuetify 2.7 but is written so a later whole-app Vue 3 move touches it least:
- Composition API (`setup()`, `ref`, `computed`, composables for list/detail/categories
  fetching) — built into 2.7; no Options-API mixins, no deep watchers.
- A Pinia store module for variables (Pinia 2 runs on Vue 2.7 via vue-demi) instead of
  growing the monolithic Vuex store.
- Vuetify components used only through a small set of local wrappers (`AppDataTable`,
  `AppTextField`, `AppDialog`, `AppVirtualList`) so the Vuetify 2→3 API change is absorbed
  in one place.
- No `Vue.set` / `Vue.delete` / `$forceUpdate`, no `this.$store` in templates — the Vue 2
  idioms that do not survive a migration.

**J. Budgets.** Variables page for a 3,000-variable file: first paint < 300 ms, < 200 KB.
Opening a variable: < 200 ms, < 50 KB. A categories page: 50 rows, < 100 ms. Typing in a
label: no network traffic until blur or a 500 ms pause, then one small PATCH.

Order of work: A + B + D first (payload split, normalized store, field-level saves);
C, E, F sit on top of those.

---

## 13. Rewrite architecture

This is a clean rewrite of the variable subsystem, not a port. Current models, libraries,
API controllers, and UI components for variables are replaced, not adapted. The rules:

1. **One responsibility per class.** A repository talks to one table and nothing else; a
   service holds the rules; a mapper converts shapes; a controller parses a request and
   returns a response.
2. **No class knows about the blob, DDI, or the UI unless that is its job.** Repositories
   never see DDI keys; the DDI writer never sees SQL.
3. **Rules live in one place.** "A weight must be in the same file" is checked in
   `VariableService::setWeight()` and nowhere else. Category/frequency ownership is in
   `CategoryService` and `FrequencyService`, not in importers or exporters.
4. **Every write goes through a service.** Importers, jobs, the API, and project copy call
   the same services; there is no second path to a table.

### 13.1 Layers and classes

Code lives under CodeIgniter's `application/libraries/` in a namespaced subfolder,
autoloaded by Composer (already enabled: `$config['composer_autoload'] = 'vendor/autoload.php'`;
vendor namespaces such as `JsonSchema\` and `League\Csv` are used the same way today).
`composer.json` gains:

```json
"autoload": { "psr-4": { "Variables\\": "application/libraries/Variables/" } }
```

Classes are used with `use` + `new`, never `$this->load->library()` (CI's loader cannot
load namespaced classes). Repositories do **not** extend `CI_Model`: they receive the CI
database object in the constructor (`new VariableRepository($ci->db)`), keep CI's query
builder and transactions, and are testable without booting CI. Controllers remain CI
controllers and build the services once in their constructor.

```
application/libraries/Variables/         (namespace Variables\..., PSR-4)
    Repository/
      VariableRepository        editor_variables only: find, list(page), insert, update, delete, reorder
      VariableStatsRepository   editor_variable_stats: get, upsert, markStale(file|variable), clearStale
      CategoryRepository        editor_variable_categories: page(keyset), upsert batch, delete, replaceForVariable
      FrequencyRepository       editor_variable_frequencies: page, replaceForVariable, unlabelled(page), driftCounts
      DataFileRepository        editor_data_files identity bits used here: byIdno, byName, bumpDataChanged
      SequenceRepository        next_var_seq / next_file_seq: reserve(n) under SELECT ... FOR UPDATE
    Service/
      VariableService           create (mints vid), update typed/doc/show_*, rename, delete (cascade + groups), setWeight (D9), reorder
      CategoryService           edit/add/remove labels, replaceFromFile(variable, labels), copyTo(uids), drift report
      FrequencyService          replace(variable, rows) with threshold rule (D5), unlabelled list
      StatsService              upsert from job result, staleness (weight change, data_changed), recompute enqueue
      IdentityService           file_idno rules, V{vid} rendering/parsing, reserved pattern
    Mapper/
      VariableJsonMapper        assemble(uid) -> DDI-shaped JSON; persist(json) -> service calls
      LegacyBlobMapper          decode(base64/serialize blob) -> same JSON; used by migration and version-1 reads only
    Import/
      DdiVariableImporter       DDI var elements -> services; import-time id map; weight/group resolution
      JsonVariableImporter      project JSON -> services
      DictionaryCsvImporter     data dictionary CSV -> services
      StatsJobResultImporter    FastAPI dictionary -> VariableService/StatsService/FrequencyService/CategoryService
    Export/
      DdiVariableWriter         assemble() -> <var> elements (pure read)
      JsonVariableWriter        assemble() -> variables[]
      ReportVariableFormatter   assemble() -> PDF/HTML/CSV rows (one implementation, not four)
    Migration/
      ProjectVariablesMigrator  one project: blob -> tables, verify by export diff, set version flag; rollback()
      IdentityCleanup           fid -> data_file_id, dedupe names, keep/remint vids, init counters; report
application/controllers/api/v2/
    Variables, VariableCategories, VariableFrequencies, VariableStats, DataFiles   (CI controllers; thin: validate input, call service, shape response)
```

What the current code has that the new code must not: `Editor_variable_model` doing DB
access, validation, normalization, sum-stats defaults, vid minting, and rename in 1,600
lines; four exporters each merging labels their own way; ten call sites of a repair
function; controllers that contain business rules (`create_post` checking file ids).

### 13.2 API v2 design

Resource-oriented, `uid`/`id` in paths, `file_idno` only where a human types a URL.
Versioned under `/api/v2/…`. **v1 is replaced, not shimmed**: the R (`metadataeditr`) and
Python (`pymetadataeditor`) packages are updated from the change log in 13.2.1.

| Method | Path | Notes |
|---|---|---|
| GET | `/v2/projects/{sid}/files` | list rows |
| GET/PATCH | `/v2/projects/{sid}/files/{id}` | idno, name, description; `data_changed` read-only |
| GET | `/v2/projects/{sid}/files/{id}/variables?offset&limit&q&fields` | list rows; `fields=full` for detail |
| POST | `/v2/projects/{sid}/files/{id}/variables` | create; server mints vid; returns row |
| GET/PATCH/DELETE | `/v2/variables/{uid}` | detail; PATCH accepts any subset of typed keys, `doc`, `show_*`, `weight_uid` |
| POST | `/v2/variables/reorder` | `[{uid, sort_order}]` |
| PATCH | `/v2/variables/batch` | `{uids:[…], patch:{…}}` — multi-select edit, show_* dialog |
| GET | `/v2/variables/{uid}/categories?after&limit&q&missing` | keyset; each row with `freq` or null |
| PATCH | `/v2/variables/{uid}/categories` | `{upsert:[…], delete:[ids]}` |
| POST | `/v2/variables/{uid}/categories/copy-to` | `{uids:[…]}` |
| GET | `/v2/variables/{uid}/frequencies?unlabelled&after&limit` | |
| GET | `/v2/variables/{uid}/stats` | with `is_stale`, provenance |
| POST | `/v2/files/{id}/stats/recompute` | enqueue; returns job id |
| POST | `/v2/files/{id}/replace` | multipart or upload_id; `labels=replace\|keep`; returns drift report |
| GET | `/v2/files/{id}/drift` | observed-unlabelled / labelled-unobserved counts per variable |
| GET | `/v2/projects/{sid}/variables?q&fields=uid,name,labl,file_idno` | project-wide rows for variable groups |

Conventions: JSON bodies, `PATCH` = partial, errors as `{error:{code, message, field?}}`,
consistent pagination envelope `{items, total?, next?}`, ETag/`changed` on detail for
optimistic concurrency (reject a PATCH whose `if_changed` is older than the row).

#### 13.2.1 API changes for client packages (R / Python)

| v1 (today) | v2 | Change |
|---|---|---|
| `POST /api/data/datafile/{sid}` (upload) | `POST /v2/projects/{sid}/files` | path; response returns `id` and `file_idno` (was `file_id`) |
| `GET /api/datafiles/{sid}` | `GET /v2/projects/{sid}/files` | path; `file_id` → `file_idno`, plus numeric `id` |
| `GET /api/datafiles/generate_fid/{sid}` | — | **removed**; server mints `file_idno` |
| `POST /api/data/import_microdata/{sid}` | `POST /v2/files/{id}/import` | path; file addressed by `id` |
| `GET /api/variables/{sid}/{fid}` (`detailed`, `offset`, `limit`) | `GET /v2/projects/{sid}/files/{id}/variables?fields=full` | path; file by `id`; pagination envelope |
| `POST /api/variables/{sid}` (upsert list, `vid` required) | `POST …/files/{id}/variables` (create), `PATCH /v2/variables/{uid}` (update) | **`vid` is read-only**; supplied values ignored; match-by-name upsert available as `POST …/variables:upsert` |
| `POST /api/variables/create/{sid}` | `POST …/files/{id}/variables` | `vid` no longer accepted; `file_id` → path |
| `POST /api/variables/delete/{sid}` | `DELETE /v2/variables/{uid}` (or batch) | path |
| `POST /api/variables/order/{sid}` | `POST /v2/variables/reorder` | body `[{uid, sort_order}]` |
| `GET /api/variables/single/{sid}?uid=` | `GET /v2/variables/{uid}` | path |
| `POST /api/variables/by_name/{sid}/{fid}` | `GET …/files/{id}/variables?names=` | query |
| variable JSON: `fid` / `file_id` | `file_idno` (and `data_file_id`) | key rename in payloads |
| variable JSON: `vid` | `V{vid}`, read-only | no client-side generation |
| variable JSON: `var_wgt_id` | unchanged key; value is the weight's `V{vid}` | same as export today |
| variable JSON: `var_catgry_labels` | not emitted; categories via `/categories` | packages read `var_catgry` already |
| variable JSON: `sum_stats_options` | unchanged key on read; write via `PATCH` `show_*` or `PATCH /variables/batch` | |
| `GET /api/editor/{sid}/json`, `…/ddi` | unchanged | exchange model unchanged |

### 13.3 What stays as-is

- The DDI/JSON exchange model (section 5). External clients and NADA are untouched.
- Templates, project-level metadata, resources, variable groups (blob), translations.
- The FastAPI stats service and its job contract (its output is consumed by
  `StatsJobResultImporter`).

---

## 14. Feature and use-case inventory (for regression testing)

Everything below exists today and must work — identically from the user's point of view —
after the rewrite, unless a row says "changes". Derived from the current API controllers
(`Variables`, `Datafiles`, `Data`, `Editor`, `Variable_groups`, `Validation`), the 29 UI
components that touch variables or data files, the 18 libraries/jobs that read
`editor_variables`, and the rules in section 7.

### 14.1 Data files

| # | Use case | Today | After |
|---|---|---|---|
| F1 | Upload data file (Stata/SPSS/CSV), single or resumable, with optional description/producer/notes | `Data::datafile_post` | same; mints `file_idno` |
| F2 | Import: run stats job, create variables, categories, frequencies, stats; set `case_count`, source_* | `Data::import_microdata_post`, `ImportMicrodataJob` | same through services; section 7 rules |
| F3 | Replace data file (same variables, new data) | `Data::replace_datafile_post`, `Datafile_update` | **changes**: prompt replace/keep labels; drift report |
| F4 | Attach original source (.dta/.sav) to a metadata-only file | `Data::attach_source_post`, `Datafile_attach_source` | same |
| F5 | Regenerate CSV; export data as Stata/SPSS/CSV (uses value labels + missing codes); validate export compatibility | `Data::generate_csv_*`, `export_datafile_queue_post`, `validate_export_get`, `Datafile_export` | same; reads assembled labels/missing |
| F6 | Sync CSV columns (remove columns not in DB); columns diff report | `Data::sync_csv_columns_job_post`, `Datafiles::columns_diff_get`, variables-diff page | same; drift report added |
| F7 | Preview rows (paginated read of CSV) | `Data::read_csv_get`, data explorer | same (use `case_count` for total) |
| F8 | Edit data file metadata (name, description, …); rename renames physical files | `Datafiles::index_post`, `Editor_datafile_model::data_file_update` | same; `file_idno` editable |
| F9 | Reorder files; duplicate file (copies variables + stats + categories + frequencies); delete file (cascades) | `Datafiles::sequence_post`, `duplicate_post`, `delete_post` | same; cascades via FK |
| F10 | Export/replace a file's metadata (JSON) | `Datafiles::export_metadata_get`, `replace_metadata_post` | same via mapper |
| F11 | Download data/CSV/tmp; batch zip export; cleanup (store_data=0) | `Datafiles::download_*`, `batch_export_zip_post`, `cleanup_post` | same |
| F12 | Look up file by name; generate next file id | `Datafiles::by_name_get`, `generate_fid_get` | `generate_fid` **removed** (server mints) |
| F13 | Link data files to external microdata resources; staleness of generated resources | `editor_resource_data_files`, `Editor_resource_datafile_model` | `data_file_id` FK; staleness reads `data_changed` |

### 14.2 Variables — list and edit

| # | Use case | Today | After |
|---|---|---|---|
| V1 | List variables of a file; search by name/label | `Variables::index_get?detailed=1`, client filter | **changes**: server pagination + search |
| V2 | Open a variable: documentation tab (template-driven form), statistics tab, weights tab, JSON tab | variable-edit components | detail payload; tabs load lazily |
| V3 | Edit any documentation field; autosave | deep watcher + full POST | **changes**: field-level PATCH |
| V4 | Create a variable manually (vid supplied by client) | `Variables::create_post` | **changes**: server mints vid; name unique per file enforced |
| V5 | Delete variables (refuses if used as a weight); removes from groups | `Variables::index_delete`, `delete_post` | same via service; FK cascade |
| V6 | Reorder variables (drag) | `Variables::order_post`, sort tmp table | same via batched update |
| V7 | Rename variables; rewrite CSV header; name validation (Stata/SPSS rules); change case (upper/lower) for a file; invalid-names report | `Variables::rename_post`, `change_case_post`, `Datafiles::invalid_variable_names_get`, variables-validation page | same |
| V8 | Multi-select edit: apply a field to several variables | client loop of full POSTs | **changes**: `PATCH /variables/batch` |
| V9 | Spread metadata (copy question/categories/etc. from one variable to selected others) | `vue-spreadmetadata-component`, full POSTs | **changes**: batch patch + `categories/copy-to` |
| V10 | Set/clear weight variable (same file); weight tab shows weighted stats; cannot weight a character variable | `var_wgt_id`, `update_variable_weight_info` | `weight_uid`; D9; marks stats stale |
| V11 | Key variables (is_key) list; used in DDI fileDscr | `Variables::key_get` | same |
| V12 | Summary-stats display options per variable and in batch for a file; defaults by data type | `sum_stats_options`, `batch_sum_stats_options_post` | `show_*` columns; `PATCH /variables/batch` |
| V13 | Get single variable; get variables by name list | `single_get`, `by_name_post` | same |
| V14 | Export a file's variables as CSV data dictionary; import a dictionary CSV | `export_csv_get`, `Data_dictionary_csv` | same via mapper |
| V15 | Variables validation report (schema/template) | `Validation::variables_get`, `Project_publish_submit::validate_variables` | validates assembled JSON |
| V16 | Missing-value codes for continuous variables | `var_invalrng`, `user_missings` | `missing_codes` (D3) |

### 14.3 Categories and frequencies

| # | Use case | Today | After |
|---|---|---|---|
| C1 | View value labels with counts | merged client-side | `categories ⟕ frequencies`, paginated |
| C2 | Edit label / description / missing flag; reorder; add a code; remove a label (count stays) | `var_catgry_labels` grid | `PATCH categories`; section 7 |
| C3 | See observed values without labels; add label in one click | not available | `frequencies?unlabelled=1` |
| C4 | Clear all categories (sets freq off) | `deleteAllCategories` | delete all category rows; `show_freq=0` |
| C5 | "Create categories" from frequencies | `refreshCategories`, `populate_category_labels_get` | **removed** (labels are rows) |
| C6 | Large category sets: warning, thresholds, "raise project threshold" | UI hides > 5,000 | D5 |
| C7 | Recompute stats for one variable / whole file; job status | `generate_summary_stats_*`, `summary_stats_queue_status_get` | same; frequencies replaced whole |
| C8 | Stale statistics indicator after weight change / data change | `update_required` | `is_stale`, staleness rules |
| C9 | Frequencies/percentages in PDF/HTML reports, project preview, DDI catStat, JSON | four merge implementations | one formatter |

### 14.4 Import and export (document level)

| # | Use case | Today | After |
|---|---|---|---|
| X1 | Import DDI 2.x into a new project: files, variables, categories (+catStats), sumStats, weights (`wgt`, `wgt-var`), variable groups, multi-file variables, invalid/duplicate IDs | `Editor::import_ddi_post`, `DDI2_import`, `DdiVariable` | `DdiVariableImporter`; section 4 rules; report |
| X2 | Import project JSON (full) | `Editor::import_metadata_post`, `ImportJsonMetadata` | `JsonVariableImporter` |
| X3 | Partial metadata import with options (which sections; categories yes/no); match existing variables by file name + variable name | `Editor_partial_import`, `vue-import-options-component` | same semantics; section 7 |
| X4 | Import metadata into a project that has data files (stats kept, labels per option) | same | same |
| X5 | Export DDI 2.5 (valid: unique IDs, `wgt-var`, `catgry@missing`, `sumStat`) | `Editor_DDI_Writer`, `ensure_unique_vids` | pure read; no repair |
| X6 | Export project JSON (used by NADA publish, R/Python clients); `var_catgry_labels` stripped | `Project_json_writer` | same shape |
| X7 | Publish to NADA (JSON/DDI); submit-for-publishing validation | `Editor::publish_to_catalog_post`, `Project_publish_submit` | same |
| X8 | PDF and HTML reports; project preview pages | `Pdf_report`, `Html_report`, views | one formatter |
| X9 | Croissant export | `Croissant_Writer` | via mapper |
| X10 | Project duplicate; project versions (copy variables, remap weights and groups) | `Editor::duplicate_post`, `Project_versions` | copies all four tables; vids travel |
| X11 | Translations exclude variables | `Project_translations_model` | unchanged |

### 14.5 Cross-cutting

| # | Use case |
|---|---|
| G1 | Project lock (`is_locked`) blocks every write path |
| G2 | ACL: view vs edit permission on every endpoint, API key and session auth |
| G3 | Project delete removes all variable tables (FK cascade) and disk files |
| G4 | Variable groups: membership by uid survives variable delete/file delete/project copy |
| G5 | Metadata assessment / issues (`project_issues`) referencing variables by path `variables/{fid}/…` |
| G6 | Data explorer (row preview) and resource-links pages reference files by id |
| G7 | Migration: version-1 and version-2 projects coexist; export of both is identical; rollback restores edits |
| G8 | Concurrency: two users editing the same variable; two imports on the same project; block-reserved vids never collide |
| G9 | Large-scale: 60 files × 3,000 variables; a variable with 100,000 distinct values; a file with 500 variables each having 2,000 categories |
| G10 | External clients: R (`metadataeditr`) and Python (`pymetadataeditor`) create files/variables via v1 API and read `var_catgry` |

Test approach: golden-file tests per exporter (DDI, JSON, PDF/HTML rows, dictionary CSV)
on a fixed set of projects before and after migration; API contract tests for v1 and v2;
importer tests on the DDI fixtures already in `tests/fixtures/microdata/` plus the
duplicate-ID and multi-file cases; UI end-to-end on the five flows that change (list,
edit/autosave, categories, replace data, multi-select).

---

## 15. Test strategy: characterization before, verification after

### 15.1 Principle

The rewrite replaces models, libraries, API, and UI. Tests written against any of those are
deleted with them. The only tests that carry over are **black-box scenario tests**: drive
the running application through its API, then compare the artifacts that the exchange
model guarantees stable — project JSON export, DDI export, data dictionary CSV, Stata/SPSS
export parameters, files on disk, and the drift/validation reports. The database is never
compared (it is the thing being changed).

Two runs of the same suite:
1. **Now, against current code** → records golden masters (the expected outputs).
2. **After each milestone of the rewrite** → same scenarios through a thin API adapter
   (v1 today, v2 later); outputs must match the golden masters except for an explicit,
   reviewed allowlist of intended changes.

A golden master captures current behavior *including its bugs* (e.g. PDF/HTML dropping
label-only categories, export re-adding a deleted category). Every diff after the rewrite
is triaged as "intended — update the golden and record it in the change log" or
"regression". The intended list is written up front from sections 7 and 14; anything not
on it is a regression by definition.

### 15.2 Harness

- `tests/Scenarios/` PHPUnit suite; runs against the docker stack
  (`metadata-editor-docker`: editor + MySQL 8 + FastAPI) with an API key. Guzzle client.
- Each scenario: create a fresh project → perform steps via API → capture artifacts →
  compare with `tests/Scenarios/golden/{scenario}/…` after normalization.
- Normalization before diff: stable key order; strip `created`/`changed`/timestamps and
  surrogate ids (`uid`, `id`); map `V{n}` identifiers through a per-run table so reminted
  VIDs compare by position, not number; sort category arrays by `value`.
- A `--record` flag writes goldens; default mode compares. Goldens are committed.
- Fixtures under `tests/fixtures/microdata/`: the existing study JSON; the DDI XML; plus a
  small synthetic set generated by a script so they are reproducible:
  `labels.dta` / `labels.sav` (value labels, a weight, user-missing codes, a string
  variable, a date), `nolabels.csv`, `duplicate-vids.xml` (per-file `V1…Vn`),
  `multifile.xml` (`files="F1 F2"`, `wgt-var` across the fan-out), `catstats.xml`
  (categories with `catStat` and `@missing`), `invalid-ids.xml` (spaces, leading digits).

### 15.3 Scenarios (map to section 14)

| ID | Steps | Captured artifacts |
|---|---|---|
| S01 | Upload `labels.dta` → import → wait for job | JSON, DDI, dictionary CSV, files on disk, `case_count`, per-variable category/frequency counts |
| S02 | S01 → upload `nolabels.csv` as second file → import | same; two files |
| S03 | S01 → edit label, question text, universe on one variable | JSON, DDI (only that variable differs) |
| S04 | S01 → edit a category label; add a code not in data; mark a code missing | JSON, DDI (`catgry@missing`), Stata export params |
| S05 | S01 → delete a category for an observed value | JSON, DDI, PDF/HTML rows (documents the intended change: count stays) |
| S06 | S01 → set weight; recompute; clear weight | JSON (`var_wgt_id`), DDI (`wgt`, `wgt-var`), stale flag before/after |
| S07 | S01 → replace data with a new `.dta` whose labels differ, with **replace** / with **keep** | JSON, drift report (intended change: prompt) |
| S08 | S01 → replace data with CSV | JSON (labels unchanged), frequencies changed |
| S09 | S01 → rename variables; change case; CSV header rewritten | JSON, CSV header, invalid-names report |
| S10 | S01 → reorder variables; reorder files | JSON order, DDI order |
| S11 | S01 → multi-select edit; spread metadata (question + categories) to 3 variables | JSON |
| S12 | S01 → batch sum-stats options; per-variable options | JSON (`var_sumstat` filtered), DDI, PDF rows |
| S13 | S01 → delete a variable used as a weight (must refuse); delete another; delete a file | JSON, group membership, disk |
| S14 | S01 → duplicate file; duplicate project; create version | JSON of copy equals source (ids mapped) |
| S15 | Import `duplicate-vids.xml` → export | DDI valid (unique IDs), JSON; import report |
| S16 | Import `multifile.xml` → export | one row per file; weights resolved per file |
| S17 | Import `catstats.xml` (metadata-only) → export; then upload matching `.dta` → import | JSON before/after (labels kept, frequencies replaced) |
| S18 | Import `invalid-ids.xml` | report; export valid |
| S19 | Partial JSON import with categories selected / not selected onto S01 | JSON |
| S20 | Import the 42 MB study JSON → export JSON and DDI | byte-level after normalization; memory/time recorded |
| S21 | Dictionary CSV export → import into empty project → export | round-trip |
| S22 | Large: generate a file with 2,000 variables × 200 categories; and one variable with 120,000 distinct values | timings for list/detail/categories endpoints; threshold behavior |
| S23 | Locked project: every write path refused | HTTP codes |
| S24 | Two concurrent imports on one project; two concurrent edits of one variable | no duplicate VIDs; last-write / conflict behavior |
| S25 | Publish JSON to a NADA test instance | NADA accepts; variable count and IDs |

### 15.4 Other layers

- **Migration verification** (section 9, step 4) on a copy of production: export every
  project before and after migration; diff must be empty. This is the single strongest test
  and runs on real data, not fixtures.
- **Unit tests for the new code** (`tests/Variables/`): services and mapper with an
  in-memory or SQLite-backed repository; identity rules, ownership rules, threshold rules,
  weight rules, canonicalization of `value`. Written with the code; cannot exist now.
- **API v2 contract tests**: request/response shapes, pagination envelope, error format,
  optimistic concurrency. Written with the API.
- **UI end-to-end** (Playwright against the docker stack) for the five flows that change:
  list/search/paginate, edit with autosave, categories grid + unlabelled panel, replace
  data prompt, multi-select. Reference screenshots recorded now for comparison of intent,
  not pixels.
- **Performance baseline**: time today's `GET /api/variables/{sid}/{fid}?detailed=1`,
  variable open, categories render on S22's fixture; the section 12.J budgets are judged
  against these numbers.

### 15.5 Order

1. Build the harness and fixtures; write S01–S21 against current code; record goldens.
   This alone will surface behavior nobody has written down.
2. Write the intended-change allowlist from sections 7 and 14; review it.
3. Run `IdentityCleanup` in report mode on a production copy (section 9, step 1).
4. Rewrite; run the suite at each milestone; triage diffs.
5. Migration verification on the production copy; then rollout.
