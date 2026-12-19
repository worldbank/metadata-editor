# Variable subsystem plan

Status: Agreed · 2026-09-15 · Implementation tracker §15 (updated 2026-10-19)
Branch: `develop-variables` (created from `develop`)
Supersedes as the order of work: `docs/variable-subsystem/background/variable-metadata-schema-v2.md` §9 and `docs/variable-subsystem/background/variable-metadata-migration-steps.md`.
Those files remain useful for ownership rules (categories vs frequencies) and the old identity discussion. This file is the plan we will implement.

---

## 1. Locked decisions

1. **One store per concern for serving.** Microdata variables are read and written through `Variable_service` assemble/persist and the `variable_*` tables. The app does **not** implement a per-request reader switch (`if blob else tables`). `editor_variables.metadata` is input for the upgrade step and forensics only until a later column drop. Microdata insert/update/import does not refresh the blob (slice 10 direction).
2. **One project, one upgrade path per layout version.** Idempotent CLI runner (`Project_data_migrator`). Step **1 → 2**: copy blob → tables, verify assemble ≈ blob, set `editor_projects.data_version = 2` in the **same transaction** as the writes. Failed projects stay on the old version and can be retried. Leave blob columns in place until `install/schema-drop-variable-metadata-later.sql`.
3. **Editor shell gate (microdata only).** `Projects::edit` does **not** load the metadata editor when `project_needs_data_upgrade` (`data_version` effective &lt; `Editor_model::PROJECT_DATA_VERSION`). Users see a static page with the CLI command `php index.php cli/migrate_variables/project/{sid}`. Variable APIs are **not** gated per request (scripts can still call them). **Ops contract:** run `php index.php cli/migrate_variables/all` (or per-project) on every environment before users open legacy microdata.
4. **Upgrade tooling** = `php index.php cli/migrate_variables/…` (`pending`, `all [dry-run] [force]`, `project/{sid}`, `failed`) and the same runner via `POST /api/editor/migrate_variables/{sid}` (automation/tests; edit access, shared lock + log). **Diagnostics:** append-only JSON Lines at `{storage_path}/data-migrations/data-migrations.jsonl`, per-run `run-{id}.json` summary, `data-migrations.lock`. The database (`data_version`) is the source of truth; the log is advisory. **New projects** are created at `Editor_model::PROJECT_DATA_VERSION` (currently 2). No in-app migrate UI; no silent migrate on page load.
5. **Keep `vid` and `file_id` as they are** in the first cut. Do not remint VIDs, do not rename `file_id` → `file_idno`. See §5 and §6. **§6 decided:** keep `file_id` as-is. **§5 decided:** write-time uniqueness; migrator does not fix VIDs; duplicate report/fix UI+API is a later review.
6. **Keep `/api/variables/…` paths.** Change list/save defaults and add sub-resources. No `/api/v2` stack.
7. **Four PHP files** for the new variable core (see §8). Not a repository/service forest.
8. **Small slices.** Each slice: implement → automated smoke → manual checklist → then the next slice.
9. **Vue 2 stays.** No Pinia, Vue 3, or Vite as a requirement. Page-weight (inlined views) is a separate editor-wide track.
10. **New variable tables have no `editor_` prefix.** Existing tables keep theirs (`editor_variables`, `editor_projects`, `editor_data_files`). Data-owned extract labels live in `variable_categories_source`, separate from user-owned `variable_categories`. How import, export, restore, and replace-data **use** the source table is **not decided** — review later. The schema must still support a per-variable diff (same `ValueKey` on `value`).

---

## 2. What this is not

- Runtime v1/v2 readers (`if blob else tables`)
- Rollback by writing tables back into the blob
- Rewriting variable groups or translations
- Reminting all codebook IDs or renaming file codes in the first migrator
- A runtime gate that blocks variable APIs until upgrade (replaced by ops-run CLI + `data_version`; see §1.3)
- Deciding restore / import / export behavior for `variable_categories_source` in this cut (schema only)

Do not merge `develop-variables` into `develop` until the migrator has been run on staging and list + detail + save have been signed off. Rebase onto `develop` often.

---

## 3. Database model (first cut)

Types match existing PKs: signed `INT`, InnoDB, `utf8mb4`. Add tables and columns; do not drop `metadata`, `fid`, or `user_missings` until a later slice.

New tables (no `editor_` prefix). FKs point at `editor_variables.uid`.

| Table | Owns |
|---|---|
| `variable_stats` | Data: sum stats, min/max, stale |
| `variable_frequencies` | Data: observed values + counts |
| `variable_categories_source` | Data: extract `value` + `labl` |
| `variable_categories` | User: editable labels / missing / notes / order |

### 3.1 Project storage layout version (`data_version`)

```sql
ALTER TABLE editor_projects
  ADD COLUMN data_version SMALLINT NOT NULL DEFAULT 1;
```

| Value | Meaning |
|---|---|
| **1** | Legacy layout: variable payload still in `editor_variables.metadata` (blob). Serving uses tables; legacy rows need the upgrade CLI to populate them from the blob. |
| **2** | Current layout: typed columns + `variable_*` tables are the store. Step 1→2 succeeded (or project was created at `PROJECT_DATA_VERSION`). |

- **Only the migrator** reads `data_version` to decide what to run. Request handlers do not gate on it.
- Each future layout change adds a step **N−1 → N** in `Project_data_migrator::steps()` and bumps `Editor_model::PROJECT_DATA_VERSION`.
- Replaced the unreleased `variables_migrated` flag (migration `20261219100004_editor_projects_data_version`). Removed `enforce_variables_migration` / `check_variables_migrated()`.

### 3.2 Additive columns on `editor_variables`

Keep `uid`, `sid`, `fid`, `vid` (`VARCHAR`), `name`, `labl`, `sort_order`, `user_missings`, `is_weight`, `field_dtype`, `field_format`, `var_wgt_id`, `is_key`, `interval_type`, `metadata`.

```sql
ALTER TABLE editor_variables
  ADD COLUMN var_dcml        TINYINT      NULL,
  ADD COLUMN missing_codes   JSON         NULL,
  ADD COLUMN show_wgt        TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_freq       TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_missing    TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN show_vald       TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN show_invd       TINYINT(1)   NOT NULL DEFAULT 1,
  ADD COLUMN show_min        TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_max        TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_mean       TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_mean_wgt   TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_stdev      TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN show_stdev_wgt  TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN doc             JSON         NULL,
  ADD COLUMN created         INT          NULL,
  ADD COLUMN created_by      INT          NULL,
  ADD COLUMN changed         INT          NULL,
  ADD COLUMN changed_by      INT          NULL,
  ADD KEY idx_var_file_order (fid, sort_order, uid),
  ADD KEY idx_var_labl (sid, labl(64));
```

- `name`: widen to `VARCHAR(255)` when convenient; uniqueness stays `(sid, fid, name)` until §6. Use `utf8mb4_bin` on `name` if we add a unique key (Stata names are case-sensitive).
- `labl`: `VARCHAR(300)` (was 255) is fine.
- `is_key`: backfill NULL → 0 before any `NOT NULL`.
- `interval_type`: empty string → NULL (ENUM).
- `var_wgt_id` stays the weight **uid**. API key stays `var_wgt_id`. A weight must be in the same data file (enforced in the service).
- `missing_codes`: JSON array of strings in `ValueKey` form, e.g. `["9","99"]`. On extract, codes that appear only in `user_missings` / `var_invalrng` and not as category rows must be kept (create a category row with empty label + `is_missing=1`, or keep them in `missing_codes`). Do not drop them.
- `doc`: open bag. Same DDI keys as today (`var_universe`, `var_txt`, `var_notes`, `var_concept`, `var_std_catgry`, `var_codinstr`, `var_security`, `var_respunit`, `var_imputation`, `var_derivation`, `var_qstn_*`, `var_forward`, `var_backward`, `loc_*`, `var_format.note`). Also leftover keys: `var_format.schema`, `var_format.category`, `var_universe_clusion`, `var_analysis_unit`, `vid_original`, and any template extras. Persist does not use a closed whitelist.
- `show_*` = today’s `sum_stats_options`. **`show_freq`** is set by `Variable_service::resolve_show_freq()` on persist (skip reason ⇒ off; stored frequencies ⇒ on; no authored categories ⇒ off; else explicit `sum_stats_options.freq` or label-cardinality rules). Interval type **discrete alone** does not turn it on. Median/mode in `sum_stats` still round-trip if present; there is no `show_median`.

Do not add `data_file_id` or change `vid` to `INT` in this cut.

### 3.3 `variable_stats`

```sql
CREATE TABLE variable_stats (
  variable_uid         INT          NOT NULL,
  sid                  INT          NOT NULL,
  sum_stats            JSON         NULL,
  min_value            VARCHAR(100) NULL,
  max_value            VARCHAR(100) NULL,
  distinct_value_count BIGINT       NULL,
  source               ENUM('computed','imported') NOT NULL DEFAULT 'computed',
  computed_weight_uid  INT          NULL,
  is_stale             TINYINT(1)   NOT NULL DEFAULT 0,
  created              INT          NULL,
  changed              INT          NULL,
  PRIMARY KEY (variable_uid),
  KEY idx_stats_stale (sid, is_stale),
  CONSTRAINT fk_stats_variable FOREIGN KEY (variable_uid)
    REFERENCES editor_variables (uid) ON DELETE CASCADE,
  CONSTRAINT fk_stats_weight FOREIGN KEY (computed_weight_uid)
    REFERENCES editor_variables (uid) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`is_stale` is set when `var_wgt_id` changes or when file data changes (add `editor_data_files.data_changed` — bumped only when CSV/source content changes, not on description edits). Recompute clears it.

### 3.4 `variable_categories` (user / metadata owned)

```sql
CREATE TABLE variable_categories (
  id            BIGINT       NOT NULL AUTO_INCREMENT,
  variable_uid  INT          NOT NULL,
  sid           INT          NOT NULL,
  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  labl          VARCHAR(300) NULL,
  txt           TEXT         NULL,
  is_missing    TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order    INT          NOT NULL DEFAULT 0,
  created       INT          NULL,
  created_by    INT          NULL,
  changed       INT          NULL,
  changed_by    INT          NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cat_value (variable_uid, value),
  KEY idx_cat_order (variable_uid, sort_order, id),
  KEY idx_cat_labl (variable_uid, labl(64)),
  CONSTRAINT fk_cat_variable FOREIGN KEY (variable_uid)
    REFERENCES editor_variables (uid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Written by: first data import (Stata/SPSS labels), metadata import with “categories” selected, replace-data when the user chooses replace labels, and user edits. Never written by recompute / refresh / column sync.

Deleting a category clears the label; the frequency row stays.

**A category row is a value the user has claimed** — with or without a label. A value that merely occurs in the data lives in `variable_frequencies` until someone creates a category for it (grid insert, PATCH upsert, or `POST …/categories/from-frequencies`). Empty labels are allowed on those user writes.

**Import is different.** Exchange formats (DDI `catgry`, our `var_catgry`) merge labels and frequencies into one list, so a naive copy makes every observed value a blank category. `Editor_variable_category_model::has_authored_content()` still filters `payload_to_categories()` / `replace_categories()`: only a label, a note, or the missing flag survives the blob→tables path. One survey fixture carried 554,433 blank labels against 30,965 real ones; that pollution is cleaned with `php index.php cli/migrate_variables/cleanup_blank_categories/{sid} [dry-run]` (one-off — it also removes intentional empty labels).

### 3.5 `variable_categories_source` (data / extract owned)

Thin codebook from the labelled extract (`value` + `labl` only). Not the working set. Not frequencies.

```sql
CREATE TABLE variable_categories_source (
  variable_uid  INT          NOT NULL,
  sid           INT          NOT NULL,
  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  labl          VARCHAR(300) NULL,
  PRIMARY KEY (variable_uid, value),
  CONSTRAINT fk_catsrc_variable FOREIGN KEY (variable_uid)
    REFERENCES editor_variables (uid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Same `ValueKey` and `utf8mb4_bin` as `variable_categories`, so a per-variable diff is a join on `(variable_uid, value)`: relabelled, user-added, source-only. No extra drift column. Empty source (CSV-only extract) means **no comparison**, not “every user label is extra.” Thin table: no `txt` / `is_missing` / `sort_order` (those diffs are out of scope unless we add columns later).

**Open (review later):** who writes this on first import vs replace-data vs DDI/JSON; whether restore copies it onto `variable_categories`; whether assemble/export ever reads it; whether recompute/CSV may overwrite it. User PATCH must not write it. Do not put `labl` on `variable_frequencies`.

### 3.6 `variable_frequencies` (data owned)

```sql
CREATE TABLE variable_frequencies (
  variable_uid  INT          NOT NULL,
  sid           INT          NOT NULL,
  value         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  freq          BIGINT       NOT NULL,
  freq_wgtd     DOUBLE       NULL,
  PRIMARY KEY (variable_uid, value),
  KEY idx_freq_top (variable_uid, freq),
  CONSTRAINT fk_freq_variable FOREIGN KEY (variable_uid)
    REFERENCES editor_variables (uid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Written only by the stats job: per **variable**, `DELETE` then `INSERT` (not one transaction for a whole file). Skipped when distinct values exceed the **site** frequency cutoff (config). Only `freq` exists as a category statistic; percent is derived. No `labl` column — counts are not extract labels.

Do not add `idx_freq_sid` / `idx_cat_sid` unless a concrete project-wide query needs them.

### 3.7 `ValueKey` (join key — write before the migrator)

Canonical string used in `variable_categories`, `variable_categories_source`, and `variable_frequencies` `value` columns:

- Trim.
- Numeric-looking values in shortest form (`1.0` → `1`).
- `"01"` and `1` stay distinct (leading zeros are not stripped).
- Empty string allowed (at most one per variable).
- Sysmiss: keep today’s rule (DDI import already drops Sysmiss from `var_catgry`).

Unit-test this function. Wrong keys mean labels will not join frequencies.

Values longer than 255: do not store as frequencies (treat like over-threshold); do not silently truncate (collisions).

### 3.8 File staleness (small additive)

```sql
ALTER TABLE editor_data_files
  ADD COLUMN data_changed INT NULL;
```

Bump only when CSV/source bytes change. Existing `changed` is also bumped by description edits and cannot drive staleness.

---

## 4. Mapping (DDI JSON stays the exchange model)

`assemble($uid)` / `assembleMany($uids)` build the same variable JSON exporters use today. `persist` writes tables. Export JSON/DDI keys stay `file_id`, `vid`, `var_wgt_id`, `var_catgry`, `var_sumstat`.

| DDI JSON | Storage (after migrate) |
|---|---|
| `fid` / `file_id` | `fid` → `editor_data_files.file_id` |
| `vid` | `vid` VARCHAR, as stored |
| `name`, `labl` | columns |
| `var_intrvl`, `var_dcml`, `var_wgt`, `is_key` | `interval_type`, `var_dcml`, `is_weight`, `is_key` |
| `var_wgt_id` | `var_wgt_id` (uid); exported as the weight’s `vid` |
| `var_format.type` / `.name` | `field_dtype` / `field_format` |
| `var_format.note` / `.schema` / `.category` | `doc` |
| `sum_stats_options.*` | `show_*` |
| `var_sumstat[]` | `variable_stats.sum_stats`; filter by `show_*` on assemble |
| `var_valrng.range` | `variable_stats.min_value` / `max_value` |
| `var_invalrng.values` | `missing_codes` ∪ `variable_categories` with `is_missing=1` |
| `var_catgry[]` | `variable_categories` ⟕ `variable_frequencies`, then frequency-only rows (`ORDER BY value` for the unlabelled tail). **`variable_categories_source` is not in the exchange JSON until we decide otherwise.** |
| `var_catgry_labels[]` | `variable_categories`; emit on internal endpoints only until the UI no longer needs them |
| `update_required` | `variable_stats.is_stale` |
| `distinct_value_count` / `labelled_value_count` | `variable_stats` columns of the same name |
| question / universe / notes / … | `doc` (same keys) |

### 4.1 Measurement level and who decides about frequencies

`var_intrvl` comes from the file. SPSS states a measure, so we map it (`scale` → `contin`, `nominal`/`ordinal` → `discrete`). Stata states nothing — every variable in a real 339-variable `.dta` reads back as `unknown`, and our chunked reader does not even attempt it — so attaching a value label is the only declaration a Stata file makes, and we honour it. The editor does not infer the measure from the data, and does not change it because a frequency list was or was not computed.

Whether to **compute** frequencies is a separate question with a real owner: `sum_stats_options.freq` / `editor_variables.show_freq`, per variable, editable singly or in bulk, which `DataUtils::prepare_data_dictionary_params()` forwards to FastAPI as `categorical`. On persist and dictionary import, `resolve_show_freq()` sets that flag from skip reason, stored frequencies, authored categories, and cardinality — not from legacy blob ticks or discrete interval alone — so ID-like variables are not sent as categorical after migrate. The user’s explicit Frequencies checkbox still wins when value labels exist. That list always wins on refresh, within the limits below. It is empty on a first upload — the variables do not exist yet — so FastAPI needs a starting position, and takes the narrow one: compute when the value labels account for most of the distinct values that occur, defer when they do not.

Deferring is safe because nothing is lost. Value labels arrive on their own path (`var_catgry_labels`) and are unaffected, and frequencies can always be recomputed from the data file. What FastAPI reports in place of the list is `distinct_value_count` and `labelled_value_count` for every variable, computed on the pass it already makes, so the Statistics tab can say “1,941 distinct values, 1 labelled” and let the user decide instead of guessing a second time.

### 4.2 Limits — a list is skipped, never trimmed

A frequency row costs about 75 bytes of JSON and 95–161 bytes of DDI XML, so a high-cardinality variable is expensive twice: once in the dictionary response the editor has to `json_decode`, and again in every published file description. Two limits, both site configuration (`config.defaults.php`, editable under Site Configurations, `0` = unlimited), read through `variable_limits_helper.php` and passed to FastAPI in `DictParams` the same way `categorical` is:

| Setting | Default | Meaning |
| --- | --- | --- |
| `variable_frequency_auto_limit` | 5,000 | Above this many distinct values, do not compute unasked. The user can still tick Frequencies. |
| `variable_frequency_max_limit` | 10,000 | Above this, refuse even when asked. |

**Both are per variable, and deliberately so.** An earlier draft also had a per-response budget to bound a whole file, since `batch_sum_stats_options()` can enable frequencies for every variable of an interval type in one call. It was dropped: it never capped a project (a project gets the budget once per data file, and recomputing a single variable is its own response), so it restricted a bulk action without guaranteeing anything, and it was the only rule whose outcome for one variable depended on the others. A variable is now judged on its own values alone and always gets the same answer.

At the default ceiling one variable contributes at most ~750 KB of JSON and ~1–1.6 MB of DDI XML. Nothing bounds the file or project in aggregate; a large study that enables frequencies widely will produce a large dictionary response and a large DDI, and that is accepted.

Normal use is nowhere near the ceiling. On the 49-variable synthetic household survey in `tests/fixtures`, a default import produces **168** frequency rows in total across the whole file. Distinct values cannot exceed row count, so the ceiling only engages on genuinely high-cardinality variables.

Why there is no list is recorded in `variable_stats.frequencies_skipped_reason` and returned by the API, because the three causes need different messages and next steps: `labels_did_not_cover` (compute them if you want), `over_auto_limit` (tick Frequencies), `over_max_limit` (ask an administrator to raise the limit). `NULL` means the list was computed.

**Over a limit, the list is skipped entirely — it is never truncated to fit.** Percentages divide by valid cases (`VariablePercent`), so a trimmed list renders as a normal distribution whose bars simply stop adding up, with nothing on screen to say why; DDI cannot express “top N”; and an R or Python client reading `var_catgry` would get a distribution that silently isn’t one. This keeps one invariant worth more than the rows it costs: **a stored frequency list is complete**, so no consumer has to check a flag before trusting it. Categories are different: the user may claim a value with an empty label; import still skips frequency-only blanks via `has_authored_content()`.

`variable_frequency_max_limit` is enforced in **both** services, and on every path. FastAPI is where refusing actually prevents the payload from being built, but a variable can also arrive straight from an API client, so `Variable_service::persist()` refuses an over-limit list on the write path too — otherwise the invariant would be advisory. On the PHP side the limits are attached server-side in `DataUtils::prepare_data_dictionary_params()` for a whole file and in `Data::generate_summary_stats_variable_post()` for a single variable, the latter because that endpoint forwards a client-supplied options object and must not take a limit on trust.

---

## 5. VID — keep as-is for now; review before any change

**Today.** `editor_variables.vid` is a string codebook ID (`V1`, `V12`, sometimes `F2_V1`). It is DDI `var@ID` and JSON `vid`. Joins and weights use `uid` (`var_wgt_id`). Groups use `uid`.

**What is broken.** Two writers: the editor mints `V` + `get_max_vid()+1` (only values matching `V` + digits), and DDI/JSON import copies `@ID` from the document. Multi-file studies often reuse `V1` per file. `ensure_unique_vids()` then **rewrites duplicates on export** to `F2_V1`. A reader mutates data.

**What we will not do in the first cut**

- Convert `vid` to `INT`.
- Remint existing rows (including unique `V1`…`Vn`).
- Change published IDs for NADA / existing DDI.
- **Have the migrator check or fix VIDs.** Storage migrate copies `vid` unchanged. Reporting and repairing duplicates is a separate feature, not the migrator’s job.

**Agreed direction (write-time uniqueness) — implemented**

- Store correct VIDs when writing. Do **not** rely on `ensure_unique_vids()` rewrite on export / DDI / JSON / publish (`ensure_unique_vids` now **asserts** and throws `DUPLICATE_VID`).
- Central helpers: `Variable_service::mint_vid`, `resolve_import_vid`, `assert_vids_unique`.
- **New** variables (API create / upsert insert / dictionary / datafile duplicate): server mints `V` + max+1. Client-supplied `vid` on create is ignored.
- **DDI/JSON import:** keep the document ID if free in the project `(sid, vid)`; if not, prefix (`F2_V1`) or mint **at import**. Weight maps still key by the document vid.
- `duplicate_datafile` remints via `mint_vid`. Project copy / version keeps vids (new `sid`).
- Export is a pure read. If duplicates remain, fail — do not silently rewrite.

**Migrator**

- Copies `vid` unchanged. No VID validation, no remint, no report of dupes as part of migrate. Identity repair is out of scope for that script.

**Review later — duplicate VID report + fix (UI and API)**

Add a product/tech review item (not blocking the table cutover):

- **Report:** for a project, list duplicate `(sid, vid)` groups (and optionally non-`^V[0-9]+$` values such as `F2_V1`), with `uid` / `name` / `fid` for each row.
- **API:** e.g. `GET …/variables/{sid}/vid-issues` (or under editor/admin); optional `POST …/fix-vids` with an explicit mode (dupe-only prefix / mint) — never silent, never on export.
- **UI:** surface the report on the project or variables screen; offer fix actions that call the same API (confirm before changing published IDs).
- Then decide: optional `UNIQUE (sid, vid)`; whether a counter column is worth it; NADA full-replace implications.

Until that feature exists, existing collisions stay as stored; new writers must not create new ones.

---

## 6. `file_id` — keep as-is

**Today.** `editor_data_files.file_id` is the human/DDI file code (`F1`, or imported `fileDscr@ID`). Variables store the same string in `fid`. Vue routes, issue paths, JSON `file_id`, and resource links use it. The numeric PK is already `editor_data_files.id`. Lookups are `variables.fid = data_files.file_id` (no FK).

**What is slightly ugly.** Renaming `F1` → `HOUSE` requires updating the file row and every `fid`. Resource links store the F-code string. No cascade.

**Decision (agreed).** Keep `file_id` / `fid` / JSON `file_id` unchanged. Do not rename the column or API key, remint existing F-codes, or shrink `VARCHAR(100)`. Migrator does not touch file identities. Continue minting `F{n}` for new files.

**Optional later (only if rename/delete/orphan pain appears)**

- Additive `editor_variables.data_file_id` INT FK → `editor_data_files.id` (keep `fid` for exchange).
- `UNIQUE (sid, file_id)` with `utf8mb4_bin`.
- Resource-link migration off F-code — only with a product reason.

Not part of the variable-table cutover or the VID write-time work.

---

## 7. Code shape (four files)

Models talk to one table (or sibling tables) and do not contain product rules. No PSR-4 `Variables\` tree, no parallel repository layer.

| File | Role |
|---|---|
| `application/models/Editor_variable_model.php` | `editor_variables` only: paged list (rows), get, insert, update, delete, reorder, by name. Strip merge, vid repair, sum-stat defaults, category populate. |
| `application/models/Editor_variable_stats_model.php` | `variable_stats`: get, upsert, mark stale. |
| `application/models/Editor_variable_category_model.php` | `variable_categories`, `variable_categories_source`, and `variable_frequencies`: page/upsert/delete user labels; replace frequencies; read source labels; unlabelled page; optional user-vs-source drift counts. Split later only if this file grows too large. |
| `application/libraries/Variable_service.php` | Rules + `assemble` / `assembleMany` / `persist`: same-file weight, `ValueKey`, `show_*` defaults, who may write user labels vs source vs frequencies, list/detail/save, `migrate_project($sid)`. |

Migrator: CLI controller (and optional admin endpoint) calls `Variable_service::migrate_project()`. Existing DDI/JSON/PDF/HTML writers call `assemble` / `assembleMany`. The stats job and importers call the service, not the blob.

Controllers stay thin: ACL, `is_locked`, validate input, call the service.

Move into the service (out of the current model): `parse_sum_stats_options`, `normalize_variable_metadata`, `sync_invalrng_and_is_missing`, `update_summary_stats`. Delete: `populate_categry_labels` / “create categories”, and `ensure_unique_vids()` from the export path once import-time uniqueness is in place.

---

## 8. API

Same URL family. Exchange JSON keys unchanged (`file_id`, `vid`, `var_wgt_id`, `var_catgry`).

**Keep:** `GET /api/variables/{sid}/{fid}`, `GET …/single`, create / delete / order / rename / change_case, `GET …/export_csv`, batch sum-stats options (repointed at `show_*`).

**Exceptions (breaking on purpose):**

| Today | After |
|---|---|
| UI loads list with `detailed=1` | List is **rows only**: `uid`, `vid`, `name`, `labl`, `field_dtype`, `is_weight`, `var_wgt_id`, `is_stale`, `category_count`. `detailed=1` ignored or 400. |
| `POST /api/variables/{sid}` sends the whole variable including categories | **Create only:** full or partial variable JSON (schema-validated) → `persist`. **Updates:** `PATCH …/{uid}` for documentation; categories/frequencies via sub-resources. |
| Client mints `vid` on create | Server mints; supplied `vid` ignored. |
| Client `filter()`, merge, spread = N POSTs | Server search, join, and batch endpoints. |

**Add:**

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/variables/{sid}/{fid}?offset&limit&q=&is_weight=1` | Paged list + server search; `is_weight=1` = weight-flagged rows only |
| GET | `/api/variables/{sid}/{uid}/categories?after&limit&q&missing=` | Keyset labels + freq or “not in data” |
| PATCH | `/api/variables/{sid}/{uid}/categories` | `{upsert, delete}` |
| POST | `/api/variables/{sid}/{uid}/categories/copy-to` | Spread labels |
| GET | `/api/variables/{sid}/{uid}/frequencies?unlabelled=1&with_labels=1&after&limit=` | Observed values (`with_labels` joins user label + `is_missing` and returns `freq_total`) |
| POST | `/api/variables/{sid}/{uid}/categories/from-frequencies` | Create a category (empty label) for every observed value not yet claimed |
| GET | `/api/variables/{sid}/{uid}/stats` | Stats + `is_stale` + weight provenance |
| PATCH | `/api/variables/{sid}/batch` | Multi-select / `show_*` |
| POST | replace data + `labels=replace\|keep` | Ignored for CSV |

Legacy `data_version` 1: endpoints still run; responses reflect **empty or incomplete tables** until ops runs the upgrade CLI (no `variables_migration_required` 409).

R/Python (`metadataeditr`, `pymetadataeditor`): document the list/save/create-`vid` exceptions. Export JSON/DDI shape unchanged. Source-label and user-vs-source drift endpoints wait on the later review.

---

## 9. Migration (layout upgrade)

**Runner:** `Project_data_migrator` (CLI controller `Migrate_variables`; same logic for `POST api/editor/migrate_variables/{sid}`).

```bash
php index.php cli/migrate_variables/pending
php index.php cli/migrate_variables/all [dry-run] [force]
php index.php cli/migrate_variables/project/{sid} [dry-run] [force]
php index.php cli/migrate_variables/failed
php index.php cli/migrate_variables/cleanup_blank_categories/[{sid}] [dry-run]
```

- **`pending`:** projects with `data_version < PROJECT_DATA_VERSION`.
- **`dry-run`:** run step logic without committing; versions unchanged.
- **`force`:** on step 1→2, overwrite existing `variable_*` rows from the blob (default: fail with `tables_not_empty` if any uid already has table rows).
- **`all`:** JSON summary + `run-{id}.json`; append JSONL events; flock lock; exit **1** if any project `failed`.
- **Step 1 → 2:** decode blobs via `rows_with_blob`; skip empty blobs; `persist` each variable; verify assemble ≈ blob (rollback + `verify_diff` on mismatch); set `data_version = 2` in the same transaction. Non-microdata: bump version with `not_applicable` (no blob work).
- Copy `vid` / `fid` unchanged; leave `metadata` column intact.
- Run on a **database copy** first (dry-run `all`), then staging, then production in a **maintenance window**.

**No runtime gate.** Ops must complete upgrade before users edit legacy microdata. No in-app migrate button for end users.

**Diagnostics:** `{storage_path}/data-migrations/data-migrations.jsonl` (advisory); DB `data_version` is authoritative.

**Later:** physical `DROP` of `metadata` / `user_missings` when every project is ≥ target version and no code reads those columns. See `install/schema-drop-variable-metadata-later.sql`. Until then: microdata writers must not refresh the blob (slice 10).

R/Python client notes: `docs/variable-subsystem/background/variable-api-r-python.md`.

---

## 10. UI

Vue 2.7 + current store. After migrate:

- **List:** server page (100–200) or one compact dump if `total` is small. Never put `doc` / stats / categories in the list store. `Object.freeze()` rows. Select by `uid`.
- **Search:** debounced `?q=`. Prefer prefix/`LIKE` on `name`/`labl` (FULLTEXT is weak for `id`, `q1`).
- **Click:** one request — `GET single?include=categories,frequencies&limit=500&freq_limit=50`. Returns the slim variable (typed columns, `show_*`, `doc`, stats summary, `category_count` / `frequency_count`) plus a capped first page of each value list. Categories use `limit`; frequencies use `freq_limit`. Always refetched: two people can edit one project, so the open variable must show current state, never a cached copy. Labelled-but-not-in-data values live in the categories tab, not the frequency table.
- **Categories / frequencies tabs:** render the pages that arrived with the variable; call the paginated endpoints only to page past 500, re-sort, or search. No client merge. “Create categories” claims all remaining unlabelled values in one POST.
- **Save:** explicit field events; POST/PATCH of changed keys only. Remove the `JSON.stringify` deep watcher on `activeVariable`.
- **Variable groups:** load rows only (`uid`, `name`, `labl`, `file_id`).

### Client work that moves to the server

| Today (client) | After |
|---|---|
| `filter()` on each keystroke | `GET …?q=` |
| Merge `var_catgry` + `var_catgry_labels` | Server join |
| Spread = N full POSTs | `categories/copy-to` + batch patch |
| Multi-select edit = N full POSTs | `PATCH …/batch` |
| “Create categories” from frequencies | Button + `POST …/categories/from-frequencies` (empty labels OK); import still skips blanks |
| Frequencies tab `Set` merge, cap 500 / 5,000 | Paginated frequencies |
| Deep watcher full-variable save | Field-level save |

Already on the server (keep, point at the service): rename, change case, invalid names, batch sum-stats options, reorder.

---

## 11. Delivery slices

Each slice is a PR-sized change: implement, smoke, **manual checklist**, then stop.

| # | Slice | Done when |
|---|---|---|
| 0 | Branch `develop-variables` from `develop`. `data_version` column + `Editor_model` helpers. **No runtime gate.** | Column present (`DEFAULT 1`; new projects at `PROJECT_DATA_VERSION`). A1–A4 still pass. |
| 1 | DDL §3 (new tables + additive columns). Nothing reads them. | Schema applied on a copy. Four new tables: `variable_stats`, `variable_frequencies`, `variable_categories`, `variable_categories_source`. |
| 2 | Four files (§7). Tables only. No UI change. | Service can assemble a migrated fixture (or empty). |
| 3 | Upgrade CLI dry-run then write. Verify assemble ≈ blob. Idempotent. JSONL log. | Legacy project on a copy reaches `data_version` 2; export core matches; remigrate skips. A5, A10. |
| 4 | List API = rows; UI list + pagination/search. Table-backed list for all microdata. | Compact list (no `var_catgry`); `?offset&limit&q=`; UI loads compact and hydrates GET single on click. A6. |
| 5 | Detail on click + field-level save. **Gate stays off.** Migrated POST ignores categories. | Edit `labl` / docs → tables updated; frequencies unchanged. A7. |
| 6 | Categories / frequencies / stats endpoints + paginated UI. **Gate stays off.** | GET/PATCH categories; GET frequencies (`unlabelled`); GET stats; UI saves labels via API; no “create categories” for migrated. A8. |
| 7 | Batch, spread. (`labels=replace|keep` deferred.) | Manual: multi-select, spread. A9. |
| 8 | Stop reading `metadata` for serving. Export/DDI/PDF assemble from tables. | Export/DDI/PDF paths assemble; `POST api/editor/migrate_variables` uses shared runner; no runtime gate. A10. |
| 9 | **VID / `file_id`.** Write-time VID uniqueness implemented (§5). Migrator never fixes VIDs. Review later: duplicate-VID report + fix via UI/API. **`file_id` kept as-is** (§6). | §5 helpers live; export asserts; §6 decision recorded. |
| 10 | Stop writing leftover blob for microdata; R/Python API notes. Physical `DROP metadata` / `user_missings` **later** (all projects `data_version` ≥ 2, no blob readers). | Microdata insert/update → `persist`, no blob refresh. `docs/variable-subsystem/background/variable-api-r-python.md`. Drop SQL stub only. |
| 11 | Slim `GET …/single` for migrated (§10 “Click”): no category lists. `?include=categories` restores the full assemble for clients that want one call. Frequency table loads a capped page. | `assemble_summary()` (adds `category_count` / `frequency_count`); `frequencies?with_labels=1` joins labels + `freq_total`; category page joins frequencies for the page only; variable-edit panel loads ≤500 rows. A11. |
| 12 | One click = one request, no client cache. `single?include=categories,frequencies` returns the variable plus a capped first page of each list as sibling blocks. `include=all` / new `…/{uid}/full` = complete unpaginated variable. Both lists page independently with cursors that match their sort. | Categories default `sort_order asc`, frequencies `freq desc`; opaque `next_cursor` + `truncated`; `q` / `missing` filter in SQL so `total` counts matches; fixes the old order-by-`sort_order`/page-by-`value` mismatch; store keeps only the open variable’s pages and drops them on the next click. A12. |
| 13 | Labels and frequencies stop being the same list. Import skips frequency-only blanks; user upserts and from-frequencies may claim empty-label values. FastAPI reports skipped frequencies. | `has_authored_content()` on import only; `categories/from-frequencies`; `cleanup_blank_categories` CLI; `distinct_value_count` / `labelled_value_count`. A13. |

Never ship a code cut that requires the new tables in the same release as an unfinished migrator on that environment.

**Deferred: version handshake with FastAPI.** Slice 13 changes both sides, and an editor talking to an old FastAPI silently gets the old behaviour back on the next recompute. The fix is a version FastAPI reports in a response header and an expected version the editor checks (`application/config/editor.php`), warning on skew instead of quietly rewriting metadata. Not built yet.

**Living tracker:** slice-level “done when” above; **§15** records what is implemented today, what is partial, and release gates.

Post–slice 13 work (not separate slice numbers yet): **Option A** (`show_freq` follows compute outcome; skip reason cleared on successful compute); site frequency limits enforced on import (**A14**); migrated **paged frequencies** UI (replaces the old 500-row wall); FastAPI auto-freq rule simplified (distinct vs label-map size; string `ValueKey`); skip banners only when value labels exist.

---

## 12. Testing

There is no Docker stack. Drive the **local editor** and its MySQL with an API key. FastAPI (`application/config/editor.php`) is only needed for upload / recompute scenarios.

**Each slice**

- Automated: hit the new or changed endpoints (Guzzle or a small PHP script, same style as `php tests/Data_structure_csv_import_test.php`).
- Manual: the checklist in §14 for that slice, on a real project.

**Before the migrator touches shared data**

- Dry-run on a database copy.
- Export JSON/DDI for a handful of projects before and after. That is the strongest test.

**Grow goldens as you go** (import DDI → export; edit label → export). Do not block slice 1 on a 25-scenario harness.

**Manual checks that must stay green**

- Legacy project before ops upgrade: editor opens; variable data wrong until CLI upgrade (no API gate).
- List ~3,000 variables.
- Open one variable; documentation save is a small request.
- Categories page; delete a label (count stays); add a code not in the data.
- Recompute; labels unchanged; stale after weight change.
- Replace data: keep vs replace labels.
- Spread / multi-select.
- Locked project: writes refused.
- Export JSON/DDI still valid (`file_id`, `vid`, `var_wgt_id`, unique IDs).

---

## 13. References

- `docs/variable-subsystem/background/variable-metadata-schema-v2.md` — original ownership table (section 7) and DDI mapping notes.
- `docs/variable-subsystem/background/variable-metadata-migration-steps.md` — earlier expand/contract sequence; **not** the serving model (we use assemble/persist + ops CLI upgrade, no runtime gate).
- Current list API already supports `detailed=0`, `offset`, `limit`; the UI loads `detailed=1` in batches of 500 (`index_vuetify_main_app.php`).

---

## 14. Manual test checklist

Living list of **current** features. Use it as you go.

- **Baseline:** walk the list once on current `develop` (or a known-good project) and tick **Now**.
- After each slice on `develop-variables`, re-tick only the rows in that slice’s **When** plus anything that shares the same screens (list, save, export).
- Legacy (`data_version` 1) projects: after slice 3, G6/G7 describe ops upgrade behaviour (no fail-closed gate).
- **Change** = this plan will alter the behavior. C7 is new (nothing to tick **Now**). C6 and F3 are the main intentional behavior changes; record what you see on `develop` before calling a later result a regression.

### 14.1 Data files

| ID | What to test | Expected | Change | When | Now | After |
|---|---|---|---|---|---|---|
| F1 | Upload Stata / SPSS / CSV (single or resumable), optional description | File appears; `file_id` minted (`F{n}`) | — | 3, 7 | ☐ | ☐ |
| F2 | Import / run stats job | Variables, labels, frequencies, stats, `case_count` | Job writes tables after migrate | 3, 6 | ☐ | ☐ |
| F3 | Replace data with a new `.dta` / `.sav` | Stats/frequencies refresh; **today** file labels are discarded and stored labels kept | Prompt keep **or** replace labels; drift report | 7 | ☐ | ☐ |
| F4 | Replace data with CSV | Labels unchanged; frequencies refresh | Same | 7 | ☐ | ☐ |
| F5 | Attach original `.dta`/`.sav` to a metadata-only file | Source present; export can use original | — | 3 | ☐ | ☐ |
| F6 | Export data as Stata / SPSS / CSV; validate export | Value labels + missing codes applied; validation errors if invalid | Reads assembled labels | 6, 8 | ☐ | ☐ |
| F7 | CSV rebuilt when missing after renames (package import, Retry CSV, Import summary statistics; no UI regenerate of an existing CSV) | Rebuilt header matches dictionary names | — | 5, 7 | ☐ | ☐ |
| F8 | Columns diff; sync CSV (drop columns not in DB) | Report + sync | — | 7 | ☐ | ☐ |
| F9 | Data explorer: preview rows | Paginated CSV | — | 4 | ☐ | ☐ |
| F10 | Edit file metadata; rename file | Physical files renamed | — | — | ☐ | ☐ |
| F11 | Reorder files | Order sticks; DDI/JSON order matches | — | 3 | ☐ | ☐ |
| F12 | Duplicate file | New `file_id` / name; variables copied; vids reminted; weights remapped | Copies new variable tables too | 3, 7 | ☐ | ☐ |
| F13 | Delete file | Variables gone; groups cleaned; disk files gone | — | 3 | ☐ | ☐ |
| F14 | Export / replace file metadata JSON | Round-trip | Via assemble | 3, 8 | ☐ | ☐ |
| F15 | Download data/CSV; batch zip; cleanup (`store_data=0`) | Files download; cleanup removes data | — | — | ☐ | ☐ |
| F16 | Look up file by name; generate next `file_id` | `F{n}` unused | Keep `generate_fid` for now | 9 | ☐ | ☐ |
| F17 | Link file to a microdata resource; regenerate | Link + stale after data change | Uses `data_changed` later | 3 | ☐ | ☐ |

### 14.2 Variables — list and edit

| ID | What to test | Expected | Change | When | Now | After |
|---|---|---|---|---|---|---|
| V1 | Open variables for a file | All rows listed (today: full metadata in store) | Rows only; pagination/search | 4 | ☐ | ☐ |
| V2 | Search / filter by name or label | Client filter today | Server `?q=` | 4 | ☐ | ☐ |
| V3 | Open a variable: Documentation, Statistics, Weights, JSON tabs | Form + stats + JSON | Detail on click; tabs lazy | 5, 6 | ☐ | ☐ |
| V4 | Edit a documentation field (label, question, universe, notes, …) | Autosave whole variable | Small save; frequencies untouched | 5 | ☐ | ☐ |
| V5 | Create a variable manually | Client sends `vid`; name required | Server mints `vid`; unique name per file | 5 | ☐ | ☐ |
| V6 | Delete a variable | Removed from list and groups | — | 5 | ☐ | ☐ |
| V7 | Delete a variable that is used as a weight | Refused | — | 5 | ☐ | ☐ |
| V8 | Drag-reorder variables | Order persists; export order matches | — | 5 | ☐ | ☐ |
| V9 | Rename variables; CSV header updates | Stata/SPSS name rules; header rewritten | — | 5 | ☐ | ☐ |
| V10 | Change case (upper/lower) for a file | Names + CSV updated | — | 5 | ☐ | ☐ |
| V11 | Invalid-names report / validation page | Leading `_`, bad chars, too long, starts with digit | — | 5 | ☐ | ☐ |
| V12 | Multi-select: apply one field to several variables | N full POSTs | One batch request | 7 | ☐ | ☐ |
| V13 | Spread metadata (question, categories, …) to selected variables | N full POSTs | `copy-to` + batch | 7 | ☐ | ☐ |
| V14 | Set / clear weight (same file only) | Weighted stats on; character cannot be weighted | Marks stats stale | 5, 6 | ☐ | ☐ |
| V15 | Mark key variables; see them on DDI fileDscr | `is_key` in DDI | — | 5, 8 | ☐ | ☐ |
| V16 | Per-variable summary-stats checkboxes | Show/hide vald, mean, freq, … | `show_*` columns | 5, 6 | ☐ | ☐ |
| V17 | Batch summary-stats options for a file (discrete/continuous) | All matching vars update | Batch endpoint | 7 | ☐ | ☐ |
| V18 | Export data dictionary CSV; import dictionary CSV | Round-trip names/labels/docs | Via assemble | 3, 8 | ☐ | ☐ |
| V19 | Variables schema/template validation | Errors with paths `variables/{fid}/…` | Validates assembled JSON | 8 | ☐ | ☐ |
| V20 | Missing codes on a continuous variable | `user_missings` / `var_invalrng`; used in export + stats job | `missing_codes`; do not drop extras | 5, 6 | ☐ | ☐ |

### 14.3 Categories and frequencies

| ID | What to test | Expected | Change | When | Now | After |
|---|---|---|---|---|---|---|
| C1 | View labels with counts | Client merge of two arrays | Server join; paginated | 6 | ☐ | ☐ |
| C2 | Edit label, description, missing flag; reorder | Saved in `var_catgry_labels` | PATCH categories | 6 | ☐ | ☐ |
| C3 | Add a code not in the data | Shown; exported JSON/DDI; dropped by PDF/HTML today | Grid shows “not in data” | 6 | ☐ | ☐ |
| C4 | Remove a label for an observed value | Label gone; **today** export may put it back from `var_catgry` | Count stays; “remove label” | 6 | ☐ | ☐ |
| C5 | Clear all categories | Labels gone; freq display off | Same via rows + `show_freq=0` | 6 | ☐ | ☐ |
| C6 | “Create categories” from frequencies | Copies `var_catgry` → labels | **`POST …/from-frequencies`** (empty labels OK) | 13 | ☐ | ☐ |
| C7 | Unlabelled values in data; add label in one click | **Not available today** | New panel | 6 | ☐ | ☐ |
| C8 | Large category set (>500 / >5,000) | UI warns / hides | Site config cutoff; paginate | 6 | ☐ | ☐ |
| C9 | Recompute one variable / whole file; job status | Frequencies + sumstats refresh | Frequencies replaced; user labels untouched; source labels not decided | 6 | ☐ | ☐ |
| C10 | Stale stats after weight change or data replace | `update_required` | `is_stale` | 6, 7 | ☐ | ☐ |
| C11 | `"01"` vs `1` | Often collapsed by `(string)` casts | Stay distinct (`ValueKey`) | 6 | ☐ | ☐ |
| C12 | Freq / % in PDF, HTML, preview, DDI `catStat`, JSON | Four different merges | One assemble | 6, 8 | ☐ | ☐ |
| C13 | User vs source category diff (relabel / added / removed) | **Not available today** (reload copies `var_catgry`) | Schema supports it; UI/API **later** | — | ☐ | ☐ |

### 14.4 Import / export / publish

| ID | What to test | Expected | Change | When | Now | After |
|---|---|---|---|---|---|---|
| X1 | Import DDI 2.x (files, vars, categories, sumStats, weights, groups, multi-file, bad/duplicate IDs) | Project usable; export valid | Collision prefix **at import**; no export repair | 3, 8 | ☐ | ☐ |
| X2 | Import full project JSON | Same | Same via service | 3, 8 | ☐ | ☐ |
| X3 | Partial import: categories on / off; match by file name + variable name | Sections honor options | Same | 3, 7 | ☐ | ☐ |
| X4 | Partial import onto a project that already has data | Stats kept; labels follow option | Same | 3, 7 | ☐ | ☐ |
| X5 | Export DDI 2.5 | Unique IDs, `wgt-var`, `catgry@missing`, `sumStat` | Pure read after import-time uniqueness | 3, 8 | ☐ | ☐ |
| X6 | Export project JSON (NADA / R / Python) | `var_catgry_labels` stripped | Same shape | 3, 8 | ☐ | ☐ |
| X7 | Publish to NADA; submit-for-publish validation | Accepts; variable count/IDs | Same IDs (no remint) | 8 | ☐ | ☐ |
| X8 | PDF + HTML reports; project preview | Categories/stats visible | One formatter | 6, 8 | ☐ | ☐ |
| X9 | Croissant export | Runs | Via assemble | 8 | ☐ | ☐ |
| X10 | Duplicate project | Variables + weights + groups remapped | Copies new variable tables too; vids kept | 3 | ☐ | ☐ |
| X11 | Create a project version | Copy equals source (ids mapped) | Same | 3 | ☐ | ☐ |
| X12 | Translations | Variables not in overlay | Unchanged | — | ☐ | ☐ |

### 14.5 Cross-cutting

| ID | What to test | Expected | Change | When | Now | After |
|---|---|---|---|---|---|---|
| G1 | Lock project | Every variable/data write refused | — | 0, 5 | ☐ | ☐ |
| G2 | View-only user vs editor; session + API key | View cannot write | — | 0, 4 | ☐ | ☐ |
| G3 | Delete project | Variables, files, disk gone | Child tables cascade | 3 | ☐ | ☐ |
| G4 | Variable groups: add/remove members; survive var/file delete and project copy | Membership by `uid` | Groups still a blob | 4, 5 | ☐ | ☐ |
| G5 | Project issues / validation jump to `variables/{fid}/…` | Opens the file | Still `file_id` in path | 4, 8 | ☐ | ☐ |
| G6 | Legacy project (`data_version` < 3) before ops upgrade | Today: blob-backed | Editor shows the upgrade-needed page with the CLI command; **API: exports, publish, reports, validation and variable writes answer 409 `PROJECT_NEEDS_DATA_UPGRADE`** (F-17, F-46); reads open | 3 | ☐ | ☐ |
| G7 | Upgrade one project (CLI or `POST …/migrate_variables`) | — | `data_version` 3 (steps 1 → 2 → 3); tables populated; export core matches pre-upgrade; JSONL `ok` event; bad rows named (`bad_variables`), `skip-bad` / `force` admin-only in the API | 3, 8 | ☐ | ☐ |
| G8 | Re-run upgrade on a current project | — | Skipped (`reason: current`); idempotent | 3 | ☐ | ☐ |
| G9 | Two users edit the same variable | Last write or conflict | Field save; optional `changed` check | 5 | ☐ | ☐ |
| G10 | Large file (~3,000 vars) | Slow; huge payload | List stays usable | 4 | ☐ | ☐ |
| G11 | Variable with very many distinct values | UI caps / hides | Threshold; no freq rows stored | 6 | ☐ | ☐ |
| G12 | R / Python: list, create, upsert by name, read `var_catgry` | Works with `vid` required | List rows; create ignores `vid`; full-body POST must not wipe categories | 4, 5, 8 | ☐ | ☐ |

### 14.6 Slice ↔ re-test map

| Slice | Re-test at least |
|---|---|
| 0 `data_version` | Column + helpers; re-run A1–A4. G1/G2 unchanged. G6/G7 after slice 3. |
| 3 Migrator | G7, G8, X1, X5, X6, X10, F2, F12 |
| 4 List | V1, V2, G4, G10 |
| 5 Detail + save | V3–V11, V14–V16, V20, G9 |
| 6 Categories / stats | C1–C12, F6, X8 |
| 7 Batch / replace | V12, V13, V17, F3, F4, X3 |
| 8 Blob unused | X5–X9, V18, V19, G5, G12 |
| 9 VID / `file_id` review | F16, X1, X5, X7 — **after** you decide |
| 13 Labels vs frequencies | C1–C12 (counts now differ on purpose), F2, F6, X5, X8; upload a variable that labels only its missing codes and confirm no frequency table is computed, the distinct/labelled counts appear on the Statistics tab, and ticking Frequencies then regenerating produces the full list |
| Post-13 (limits, Option A, paged freqs) | A14; Statistics skip banner (labelled vars only); migrated frequencies paginate (footer nav); re-import if `frequencies_skipped_reason` stale |

---

## 15. Implementation status and release readiness

Last updated: **2026-10-19**; superseded for status by `finish-plan.md`, `PROGRESS.md` and `FINDINGS.md` (this section is kept for the mental model and the operator commands; the ticks below are as of 2026-10-19). **Release contract:** run `php index.php cli/migrate_variables/all` on every environment so `pending` is 0 before users edit legacy microdata. `editor_projects.data_version` is the only durable upgrade state; there is **no** `variables_migrated` column. **Since 2026-11-10 there is a server-side gate** (F-17): exports, publish, reports and variable writes on a project below `PROJECT_DATA_VERSION` answer 409 `PROJECT_NEEDS_DATA_UPGRADE`; reads stay open.

### 15.1 Mental model

| `data_version` | Blob (`metadata`) | Tables | What users see |
|---|---|---|---|
| **1** (legacy microdata) | Still holds serialized export JSON; **only the upgrade step reads it** | Empty until the CLI runs | Upgrade-needed page (`project_upgrade_blocked.php`); API exports / writes refused (409) |
| **2** (2026-10) | Left in place, not refreshed | Populated via step 1→2; missing values still in `missing_codes` / `is_missing` / `user_missings` | Same as 1 until step 2→3 runs (the gate compares with `PROJECT_DATA_VERSION` = 3) |
| **3** (current, since 2026-11-01) | Left in place, not refreshed on microdata writes | Populated via `persist` or steps 1→2→3; missing values in `variable_missing` (missing-values-model.md) | Full table-backed UX: compact list, paged categories/frequencies, missing-values section, assemble export |

**Serving rule:** microdata always uses assemble/persist — not a dual reader. **Upgrade rule:** `Project_data_migrator` runs step(s) until `data_version` reaches `PROJECT_DATA_VERSION`; on failure the version is unchanged and the JSONL log records `reason` (`tables_not_empty`, `verify_diff`, `exception`, etc.). Use `force` to overwrite table rows from the blob when both exist.

Exchange shape (DDI/JSON `var_catgry`, labels) is unchanged; the service maps to/from tables.

**Operator commands** (see `Scenarios/README.md` in `/Volumes/webdev/metadata-editor-tests`):

```bash
php index.php cli/migrate_variables/pending
php index.php cli/migrate_variables/all dry-run    # rehearsal; does not bump versions
php index.php cli/migrate_variables/all            # exit 1 if any project failed
php index.php cli/migrate_variables/project/{sid} [dry-run] [force]
php index.php cli/migrate_variables/failed         # last log outcome per sid still < target
```

Log directory: `{storage_path}/data-migrations/` (`data-migrations.jsonl`, `run-*.json`, lock file).

### 15.2 Done — database and PHP API

- [x] DDL §3: `variable_*` tables; additive `editor_variables` columns; `editor_projects.data_version` (replaces `variables_migrated`).
- [x] `Variable_service` assemble/persist; `migrate_project` (1→2) with verify, conflict check, `force`; categories / frequencies / stats sub-resources (cursor paging, `q`, `missing`).
- [x] `Project_data_migrator`: step runner, flock lock, JSONL + per-run summary; CLI `Migrate_variables` and `POST api/editor/migrate_variables/{sid}`.
- [x] Variables API: table-backed serving; **no** per-request `data_version` gate (removed `enforce_variables_migration`).
- [x] Microdata reads (export, list, detail) assemble from tables; microdata writes (insert/update/import) use `persist` without flipping a migrated flag. New projects get `data_version = PROJECT_DATA_VERSION`.
- [x] Compact list + slim `single`; `include=categories,frequencies` sibling blocks (A11–A12).
- [x] Import split: authored categories vs observed frequencies; `POST …/categories/from-frequencies` (A13 — **scenario contract**: see §15.6).
- [x] `distinct_value_count`, `labelled_value_count`, `frequencies_skipped_reason`; site frequency limits (A14 — same scenario note).
- [x] Export / DDI / PDF assemble from tables for microdata (slice 8 direction).
- [x] Automated scenarios **A1–A12**, **A5** (legacy rebuild + conflict/`force`), **A10** (API upgrade); **A13/A14** and **A2** golden still failing until next fix pass (§15.6).

### 15.3 Done — migrated Vue UI

- [x] Variables list: **server-paged grid** (default 100, page-size / show-all); list rows live in the component, **not** cached in Vuex (avoids stale pages). Backend search (`q`), duplicate-name report (`GET …/duplicate-names`), reorder via **`POST …/move`** (`uid` + `before_uid`, per-file `sort_order`). Doc-pane prev/next steps within the **current page** only (use grid footer to change pages). Frequency-issue icon only when `labelled_value_count > 0` and skip reason is actionable.
- [x] Open variable: one request; store holds only the open variable’s category/frequency pages.
- [x] **Categories tab:** `paged-categories-grid` (edit, reorder, search, page nav). No row-count cap; the old >5000 JSON-tab block is removed.
- [x] **Statistics tab — frequencies (migrated):** `paged-frequencies-grid` (50 rows/page, sort, footer pagination, page-relative % bars).
- [x] **Option A:** after import/recompute, `show_freq` matches whether frequencies were stored; skip reason cleared on successful compute; UI copy for tick vs regenerate.
- [x] Skip-info banner: only when frequencies are absent, distinct count > 0, **and** value labels exist (`not_labelled` stays silent).

### 15.4 Done — FastAPI (stats service; deploy with editor for recompute)

- [x] Auto frequency decision: **distinct values ≤ size of value-label map** (plus auto/max site limits); user `categorical` opt-in bypasses auto rules; max limit still applies.
- [x] Unlabelled variables: store **`not_labelled`**, not `over_max_limit`, when distinct ≫ labels.
- [x] Category keys: string `ValueKey` alignment with PHP (`"01"` preserved; `1` / `"1"` → `"1"`).
- [x] Label attach on frequency rows uses the same string keys.

### 15.5 Partial

- [x] **Field-level save (§10):** explicit `documentation-changed` saves (no `activeVariable` deep watcher); `buildDocumentationPatch` + rename/change_case APIs; categories via categories API.
- [x] **Distinct / labelled counts in UI:** stored, shown in the skip banner when frequencies were not computed, and listed under Summary stats whenever the counts are present.
- [x] **Batch upgrade CLI:** `migrate_variables/all` (+ `pending`, `project/{sid}`, `failed`, JSONL).
- [x] **Legacy UI:** same paged grid for all microdata; no separate blob grid. Legacy blob is upgrade input only until slice 10 column drop.
- [ ] **Slice 10:** migrated writers should not refresh `metadata` blob everywhere; physical `DROP metadata` / `user_missings` not done (`install/schema-drop-variable-metadata-later.sql`).

### 15.6 Pending — release checklist

**Before production deploy (variables subsystem)**

- [ ] Apply DB migration `20261219100004_editor_projects_data_version` (`php index.php cli/migrate/latest`).
- [ ] Run `migrate_variables/pending` → 0 on staging/prod (dry-run first; maintenance window for `all`); spot-check export JSON/DDI before/after on representative projects.
- [ ] Triage JSONL `failed` rows: `tables_not_empty` → `force` or manual cleanup; `VARIABLES_BLOB_DECODE_FAILED` (often truncated `MEDIUMTEXT` blob) → re-import data, not recoverable from DB.
- [ ] Re-run `php tests/Scenarios/run.php` on staging; manual §14 rows for slices 3–8 and post-13 (G6–G8, G10, G11, C*, V*, F2).
- [ ] FastAPI version deployed matches editor expectations (handshake in §11 still **not built** — document expected FastAPI commit/tag in release notes until header check exists).

**Next engineering fixes (tracker)**

- [x] **Create / doc API:** `POST …/{sid}` create; `PATCH …/{sid}/{uid}` documentation; `/create/{sid}` removed.
- [ ] **A2:** refresh or accept golden export drift.
- [ ] **A15:** FastAPI + job worker for Stata extended-missings import scenario.

**Product / UI still open**

- [x] Categories **> 5000:** paged grid is shown. The 5000-row block is removed.
- [x] Spread metadata matches and apply are server-side (`POST …/spread/matches`, `POST …/spread`). Categories stay replace-only (`labels=keep` still deferred). The dialog no longer loads every file into Vuex.
- [ ] **VID duplicate** report/fix UI (§5 review).
- [ ] **`variable_categories_source`** in import/export/restore (schema only today).
- [x] Deduplicate duplicate script include: `vue-paged-frequencies-grid-component.js` (fixed in `index_vuetify_main_app.php`).

**After all projects at `data_version` ≥ 2**

- [ ] Audit remaining `decode_metadata` / blob write paths (non-microdata, translations, etc.).
- [ ] Run `install/schema-drop-variable-metadata-later.sql` only when no code reads `metadata` or `user_missings` for microdata.

### 15.7 Automated test pointer

```bash
# From /Volumes/webdev/metadata-editor-tests (own repo since 2026-11-10); requires local editor + MySQL + API key (see its README.md)
php Scenarios/run.php
```

FastAPI: `metadata-editor-fastapi` — `tests/test_categorical_rule.py`, `tests/test_category_value_key.py` for frequency planning and `ValueKey` behaviour.
