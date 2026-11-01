# Variable metadata — implementation steps

Status: Agreed sequence · 2026-09-12
Replaces: runtime v1-blob / v2-tables coexistence in `docs/variable-subsystem/background/variable-metadata-schema-v2.md` §9.
Schema and ownership rules in that document still apply (D1–D11, §3–§7). This file is the order of work.

---

## Principles

1. **One serving path.** After each code cut, the app reads and writes one store per concern. No `if (blob) else (tables)` in exporters, importers, jobs, or the UI.
2. **Migrate with a script, then cut the code.** The script copies one project at a time, verifies by export diff, and is resumable. It runs while the *old* release still serves users. The new release assumes the script has finished.
3. **Copy, do not cut, until the deploy.** The script leaves the blob intact. Old code keeps working. A later release stops reading the moved keys; a later still drops columns.
4. **Restructure toward the target model**, with the blob as the first backend. Do not tidy `Editor_variable_model` in place. Do not encode `var_catgry` as a single list in the new services.
5. **No dual-write.** The stats job is the only writer of frequencies and summary stats. Users / first import / “replace labels” are the only writers of value labels.
6. **Identity last.** Do not remint `vid`, rename `file_id`, or add `data_file_id` FKs in the first migration.

## Out of scope for this sequence

- Runtime `variables_schema_version` as a reader switch
- Lazy migrate-on-open / migrate-on-copy as a serving strategy
- Rollback by assembling tables back into the blob (large frequency sets will not fit `MEDIUMTEXT`; roll back by redeploying the previous release or restoring a project backup)
- v2 HTTP API, Pinia, Vue 3, Vite, as prerequisites
- Variable groups, translations, data-file storage beyond what a later identity script needs

A version column on `editor_projects` is allowed as a **script bookmark** (`stats_extracted`, `categories_extracted`, …). The application does not branch on it.

---

## Phase 0 — Characterization (do this first)

**Goal.** Freeze current behavior so every later step is a diff against known output.

There is no Docker stack for this app. Phase 0 runs against the **existing local editor**, its MySQL database, and an API key. FastAPI (`application/config/editor.php`, default `http://localhost:8000/`) is optional and only needed for microdata upload / stats-job scenarios. Do not add Docker or PHPUnit as a prerequisite. A CLI that drives the live API (Guzzle is already a Composer dependency) is enough; that matches existing standalone tests such as `php tests/Data_structure_csv_import_test.php`.

0.1 Harness: script under `tests/Scenarios/` that hits the local editor with an API key. Create a throwaway project per scenario, then delete it. Goldens live in `tests/Scenarios/golden/{scenario}/`. `--record` writes goldens; default mode compares.
0.2 Record goldens for the scenarios in the v2 plan §15.3. Split by what the local box can run. Do not block Phase 1 on FastAPI-only cases.

    | Needs only editor + MySQL | Also needs FastAPI |
    |---|---|
    | Import DDI / JSON / dictionary CSV → export | Upload `.dta` / `.sav` / CSV → import job |
    | Edit label, question, universe | Set weight → recompute |
    | Category add / missing / delete | Replace data file (keep / replace labels) |
    | Partial metadata import | Rename + CSV header rewrite |
    | Duplicate project / version | Large distinct-value threshold |
    | Locked project writes | |

0.3 Normalize before diff: stable key order; strip timestamps and surrogate ids; map `V{n}` by position; sort categories by `value`.
0.4 Write the intended-change allowlist (empty at this phase). Later slices add rows (e.g. “deleted label keeps frequency”).
0.5 Baseline timing: `GET /api/variables/{sid}/{fid}?detailed=1` on a real large project already in the local (or staging) database. No synthetic 2,000×200 fixture required yet.

The strongest check does not need new fixtures: on a **copy of production** (or staging that is a copy), export JSON/DDI for a set of projects and keep those files. Later migration scripts diff against that set.

**Done when.** Editor+MySQL goldens are committed; default compare is clean on current `main`. FastAPI scenarios are recorded when that service is available, not as a gate for Phase 1.

---

## Phase 1 — Restructure behind the blob

**Goal.** One mapper, three services, one category merge. Storage is still `editor_variables.metadata`. Existing v1 URLs and Vue 2 UI are unchanged from the outside.

1.1 Add `VariableJsonMapper::assemble($uid)` / `persist($json)` and `assembleMany($uids)` (export must not N+1).
1.2 Add services that already treat three stores, even though all three still read/write blob keys:

    | Service | Blob keys | Writer |
    |---|---|---|
    | `StatsService` | `var_sumstat`, `var_valrng`, `update_required` | stats job |
    | `FrequencyService` | `var_catgry[].stats` | stats job |
    | `CategoryService` | `var_catgry_labels`; labels on `var_catgry` | user, first import, replace-labels |

1.3 Replace the four exporter merges (`Project_json_writer`, `Editor_DDI_Writer`, `Pdf_report`, `Html_report`) with one assemble path.
1.4 Point importers, `DataUtils`, `Editor_partial_import`, dictionary CSV, project copy, and the variables API at persist/assemble. They do not touch `metadata` directly.
1.5 Port `parse_sum_stats_options()` as-is (value labels or discrete ⇒ frequencies on).
1.6 Do **not** change `vid` minting, `fid`, or request/response JSON keys.

**Done when.** Scenario goldens are unchanged. `Editor_variable_model` is no longer the place exporters decode the blob.

---

## Phase 2 — Tables for stats and frequencies (additive)

**Goal.** Schema exists. Nothing reads it yet.

2.1 Create `editor_variable_stats` and `editor_variable_frequencies` as in the v2 plan §3.2 and §3.4 (FK to `editor_variables.uid`, `utf8mb4_bin` on `value`).
2.2 Skip `idx_freq_sid` unless a concrete query needs it.
2.3 Add a project bookmark column or JSON attribute for this slice only (e.g. `variables_stats_migrated TINYINT NOT NULL DEFAULT 0`).
2.4 Implement `ValueKey` (canonical frequency/category key) and unit-test it before any copy: trim; `1.0` → `1`; `01` and `1` stay distinct; empty string; sysmiss. This is the join key. Write the algorithm down in the same PR.

**Done when.** Empty tables on production; old code unchanged.

---

## Phase 3 — Migration script A (copy stats + frequencies)

**Goal.** Every project has stats and frequencies in tables. The blob is still the live store. Old release still serves users.

3.1 CLI (or `job_queue` job) that loops projects:

    - Skip if bookmark is set.
    - One project per transaction.
    - Decode each variable blob once; fail the project if unserialize fails (do not skip).
    - Write `sum_stats`, `min_value` / `max_value`, `distinct_value_count`, `source`, `is_stale` from `update_required`.
    - Write frequency rows from `var_catgry[].stats` only. Do not invent labels.
    - Leave `metadata` unchanged.
    - Export JSON (and DDI on a sample) before and after; diff must be empty (script does not change what assemble reads yet).
    - Set bookmark. On failure, roll back that project, record the error, continue.

3.2 Report mode (`--dry-run`): decode failures, row counts, projects whose frequency payload is huge.
3.3 Run on a production copy first; then production.

**Done when.** Bookmark is set for every project (or failures are a known skip list). Blob untouched. Goldens still against old code.

---

## Phase 4 — Code cut A

**Goal.** Stats job and assemble use tables for summary stats and frequencies. Blob keys for those fields are no longer read.

4.1 `StatsService` / `FrequencyService` persist to tables only.
4.2 Stats job: upsert stats; `DELETE` + `INSERT` frequencies per variable (not one transaction for a 1M-row file). Documentation save does not touch these tables.
4.3 `assemble` / `assembleMany` take `var_sumstat`, ranges, and `var_catgry[].stats` from tables; labels still from the blob.
4.4 Stop writing those keys into the blob on persist. Do not strip existing blob keys in this release (harmless leftovers).
4.5 Recompute still replaces frequencies whole; labels in the blob are untouched (section 7).

**Done when.** Goldens pass. A label edit does not rewrite frequency rows. A recompute does not rewrite `var_catgry_labels` in the blob.

---

## Phase 5 — Table for value labels (additive)

5.1 Create `editor_variable_categories` as in the v2 plan §3.3 (`utf8mb4_bin` on `value`, `is_missing`, `sort_order`, audit columns).
5.2 Bookmark for this slice (`variables_categories_migrated`).

**Done when.** Empty table; production still on cut A.

---

## Phase 6 — Migration script B (copy value labels)

6.1 Same runner shape as script A.
6.2 Source: `var_catgry_labels`; if that list is empty, `var_catgry[].labl`. Merge `user_missings` / `var_invalrng` into D3 (`is_missing` vs `missing_codes` — `missing_codes` can stay on the variable row or in the blob until Phase 8).
6.3 Do not copy frequencies (already in tables).
6.4 Verify: assemble (tables freq + new category rows + leftover blob doc) vs pre-copy export. Allowlist only if you intentionally change a known bug.
6.5 Production copy, then production. Leave the blob intact.

**Done when.** All projects bookmarked or on a skip list.

---

## Phase 7 — Code cut B

**Goal.** Value labels live only in `editor_variable_categories`. `var_catgry` is assembled from categories ⟕ frequencies.

7.1 `CategoryService` is the only writer of labels (section 7 event table).
7.2 Delete the four merge implementations and `populate_category_labels` / “create categories.”
7.3 Replace-data prompt: `labels=replace|keep`. CSV replace never touches categories.
7.4 Drift queries: observed-unlabelled, labelled-unobserved. Import report can show them; `project_issues` can wait.
7.5 Optional, same release or next: paginated `GET …/categories` and `GET …/frequencies?unlabelled=1` on the existing Vue 2 page. Not a UI rewrite.

**Done when.** Goldens pass except reviewed allowlist rows (deleted label keeps count; `"01"` vs `1` not merged). PDF/HTML use the same assemble as JSON/DDI.

---

## Phase 8 — Empty the rest of the blob

**Goal.** Documentation and display options are columns. The blob can go unused.

8.1 Additive columns on `editor_variables`: `doc` JSON, `show_*`, `var_dcml`, `missing_codes`, timestamps (many typed fields already exist: `field_dtype`, `field_format`, `interval_type`, `is_weight`, `var_wgt_id`, `is_key`).
8.2 Script C: copy remaining blob keys into columns; bookmark; verify export.
8.3 Code cut C: persist/assemble use columns only; stop writing `metadata`.
8.4 Later release: drop `metadata` and `user_missings`.

**Done when.** Export diffs empty. No reader decodes `metadata`.

---

## Phase 9 — Identity (separate, last)

**Goal.** One writer for `vid`; variables reference `editor_data_files.id`. This is the slice that can change published IDs.

9.1 **Report only** on a production copy: orphan `fid`, duplicate `(file, name)`, `file_id` longer than you will allow, `editor_resource_data_files` still keyed by F-code, vids that are not unique or not `^V[0-9]+$` (including `F2_V1` from `ensure_unique_vids`), cross-file `var_wgt_id` (D9 violations).
9.2 Decide remints from the report. Existing `V{n}` that are unique stay; everything else is reminted. Treat remints as an intended golden change. Confirm NADA full-replace before changing IDs.
9.3 Additive: `data_file_id`, `next_var_seq`, `next_file_seq`, `file_idno` if you rename, `data_changed`. Unique keys on `name` and `file_idno` must be `utf8mb4_bin` (or case-sensitive). Keep `file_id` width at 100 unless the report says all values fit a shorter column.
9.4 Script D: backfill `data_file_id`; map resource links F-code → id; remint; init counters. Per project, verify, bookmark.
9.5 Code cut D: mint from counters; `UNIQUE (sid, vid)`; delete `ensure_unique_vids()` and its call sites, `generate_fileid()`, `get_max_vid()`, editor-side `DDI_Utils::prefix_vid()`.
9.6 `duplicate_datafile` remints vids (same `sid`). Project copy / version keeps vids and remaps `data_file_id` and `weight_uid`.
9.7 Later: drop `fid`; FK `ON DELETE CASCADE` from variables to files; call `remove_variable_uids()` from file delete (still required for the groups blob).

**Done when.** Export is a pure read. Goldens updated only for documented remints.

---

## Phase 10 — UI (after the stores exist)

Do not start here. After cut B (and C as needed):

10.1 List: `GET /api/variables/…` without `detailed=1`; store rows frozen; select by `uid`.
10.2 Detail: one fetch when a variable is opened.
10.3 Save: field-level POST/PATCH of changed keys (v1 URL is fine).
10.4 Categories grid and unlabelled panel: paginated endpoints from Phase 7.
10.5 Page weight (inlined views → static assets) is a separate editor-wide track.

---

## Release map

| Release | Users hit | Ops |
|---|---|---|
| Current | Blob | Phase 0 goldens; Phase 1 restructure |
| N | Blob (old variables code) | Phase 2 tables; Phase 3 script A on copy then prod |
| N+1 | Tables for stats/freq; labels in blob | Phase 4 cut A |
| N+1 (ops) | same | Phase 5–6 script B |
| N+2 | Tables for stats/freq/labels | Phase 7 cut B |
| N+3 | No blob | Phase 8 script C + cut C |
| N+4 | Identity constraints | Phase 9 report → script D → cut D |
| N+5 | same | Drop leftover columns; Phase 10 UI as needed |

Never deploy a cut in the same release as its script unless the script has already succeeded on that environment.

---

## Checklist for every script

- [ ] `--dry-run` / report mode
- [ ] One project per transaction
- [ ] Idempotent (safe to re-run)
- [ ] Unserialize failures fail that project, not the batch
- [ ] Export diff before/after (JSON; DDI on a sample)
- [ ] Blob not stripped
- [ ] Bookmark set only on success
- [ ] Run on a production copy before production
- [ ] Skip list and error log reviewed

## Checklist for every code cut

- [ ] Services read only the new store for that slice
- [ ] No dual-write of the old blob keys
- [ ] Scenario goldens (allowlist reviewed)
- [ ] Previous release still deployable
