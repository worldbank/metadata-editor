# Variable API notes for R / Python clients

Status: Slice 12 · 2026-09-16  
Audience: `metadataeditr` (R), `pymetadataeditor` (Python), and any HTTP client of `/api/variables`.

Export JSON and DDI **shape is unchanged**. What changes is how **list**, **create**, and **save** behave now that variables are stored in tables.

---

## Migrated projects

Every project is table-backed once the server operator has run `php index.php cli/migrate_variables/all`. New projects start that way. Clients do not need to detect anything: there is no per-project flag in API payloads, and the editor does not fall back to the legacy blob. A project the operator has not upgraded shows no variable details until it is migrated.

The "Unmigrated" columns below describe the old behaviour, for clients that still talk to older servers.

---

## List variables

`GET /api/variables/{sid}/{fid}`

| | Unmigrated | Migrated |
|---|---|---|
| Payload | Full variable objects when `detailed=1` | **Compact rows only** (even if `detailed=1`) |
| Typical fields | name, labl, vid, `var_catgry`, … | `uid`, `vid`, `name`, `labl`, `field_dtype`, `is_weight`, `var_wgt_id`, `is_stale` / `update_required`, `category_count` |
| Pagination | `offset`, `limit` | Same; prefer paging |
| Search | Client-side historically | Server `?q=` on name/label |
| Weight picker | N/A | `?is_weight=1` — only variables flagged as weight (`is_weight`); combine with `fid` |
| Spread metadata | Client loaded every file | `POST /api/variables/{sid}/spread/matches` with `{source_uids}` finds same-name rows in other files. `POST /api/variables/{sid}/spread` with `{items:[{source_uid,target_uid}], groups}` copies `info`, `documentation`, `question`, and/or `categories` (labels replaced; frequencies unchanged) |

Do **not** expect `var_catgry` or `var_sumstat` on the list for migrated projects.

---

## Single variable (detail)

`GET /api/variables/single/{sid}?uid={uid}`

**Breaking for migrated projects (slice 11).** The default response no longer carries the category lists, so its cost does not grow with cardinality:

| | Returned |
|---|---|
| Kept | identity, `var_format`, `var_intrvl`, `var_dcml`, weight, `sum_stats_options`, `var_sumstat`, `var_valrng`, `var_invalrng`, `update_required`, all documentation keys |
| Removed | `var_catgry`, `var_catgry_labels` |
| Added | `category_count`, `frequency_count`, `distinct_value_count`, `labelled_value_count`, `frequencies_skipped_reason` |

Unmigrated projects are unchanged.

The four counts answer different questions and routinely disagree:

| Field | Means |
|---|---|
| `distinct_value_count` | distinct values present in the data file, whether or not frequencies were stored |
| `labelled_value_count` | how many of those carry a value label |
| `frequency_count` | frequency rows actually stored (`0` when none were computed) |
| `category_count` | values someone documented — a label, a note, or the missing flag |

`distinct_value_count` is the one to trust for "how big is this variable". `frequency_count` is `0` for a variable whose frequencies were never computed, which is normal for a continuous variable that labels only its missing codes; `frequencies_skipped_reason` then says why, and the note below covers who decides.

### Getting the values too

`?include=categories,frequencies` adds a **first page** of each list as sibling blocks, so one request can open a variable:

```json
{
  "variable": { "...": "slim, still no var_catgry" },
  "categories":  { "items": [], "total": 2, "limit": 500, "sort": "sort_order", "dir": "asc",  "next_cursor": null, "truncated": false },
  "frequencies": { "items": [], "total": 2, "limit": 500, "sort": "freq",  "dir": "desc", "next_cursor": null, "truncated": false }
}
```

Pages are capped at 500 rows. `truncated` tells you whether `total` fits on the page; `next_cursor` is opaque — echo it back as `?cursor=`, do not build one.

### Getting the whole variable

`GET /api/variables/{sid}/{uid}/full` (equivalently `single?...&include=all`) returns the complete, unpaginated variable in exchange shape, with `var_catgry` and `var_catgry_labels`. Use it for round-trips: read, edit, post back. It is the only detail response that is safe to treat as the entire variable.

### Per-list endpoints

- `GET /api/variables/{sid}/{uid}/categories` — user labels (+ freq). Default `sort=sort_order`. `sort=value|sort_order`, `dir`, `cursor`, `limit`, `q` (matches value or label, filtered in SQL so `total` counts matches), `missing=0|1`
- `GET /api/variables/{sid}/{uid}/frequencies` — observed values, default `sort=freq&dir=desc`. `sort=value` for value order, `unlabelled=1` for values with no label, `with_labels=1` to join the label and `is_missing` and get `freq_total`
- `GET /api/variables/{sid}/{uid}/stats`

The two lists page independently: they can be sorted in different directions at the same time without affecting each other, because each carries its own cursor. A legacy `after=<value>` is still accepted and still means value order. Both the standalone endpoints and the `include=` blocks return the same page shape: `{ "items": [...], "total", "limit", "sort", "dir", "next_cursor", "truncated" }`.

### Categories and frequencies are not the same list

`var_catgry` in the exchange format merges them — each entry may carry a label, a frequency, or both — but the two endpoints answer different questions, and the totals differ on purpose:

- **categories** are values the user has claimed (grid, PATCH, or `POST …/categories/from-frequencies`). An empty label is allowed; removal is explicit via `delete`. Import from exchange still skips frequency-only blanks so a DDI/`var_catgry` merge cannot flood the table.
- **frequencies** are observed: every distinct value in the data, whether or not anyone documented it. `unlabelled=1` is the difference between the two.

So a continuous variable that labels only `99 = Refused` has one category, and a variable documented from a codebook with no data loaded has categories and no frequencies.

### Who decides whether frequencies exist at all

`var_intrvl` is taken from the data file — SPSS states a measure; in Stata an attached value label is the only such statement — and never inferred from the data.

Whether frequencies are **computed** is `sum_stats_options.freq`, per variable, which the editor forwards to the stats service. On a first upload no variable has an opinion yet, so frequencies are computed when the value labels cover most of the distinct values that occur, and skipped when they do not. Nothing is lost when they are skipped: value labels arrive on their own path, `distinct_value_count` and `labelled_value_count` are reported regardless, and setting `sum_stats_options.freq` to `true` and regenerating summary statistics produces the complete list.

### A frequency list is complete, or it is absent

High-cardinality variables are bounded by two site limits, because a frequency row costs about 75 bytes on the wire and 95–161 bytes in the published DDI. Over a limit the list is **skipped entirely, never truncated** — a partial distribution is indistinguishable from a real one once it is in `var_catgry`, since percentages divide by valid cases and DDI has no way to say "top N". So any `var_catgry` you receive can be trusted as the whole distribution.

| Limit (site configuration) | Default | Effect |
|---|---|---|
| `variable_frequency_auto_limit` | 5,000 | Above this, not computed unless `sum_stats_options.freq` is set |
| `variable_frequency_max_limit` | 10,000 | Above this, refused even when requested — including on write, so posting a longer `var_catgry` stores no frequencies |

Both are per variable. Nothing limits a file or project in aggregate, so a variable's result never depends on what else the file contains.

When there is no list, `frequencies_skipped_reason` says why:

| Value | Meaning |
|---|---|
| `null` | The list was computed; `var_catgry` is complete |
| `labels_did_not_cover` | Too few of the observed values are labelled to compute it unasked |
| `over_auto_limit` | More distinct values than the automatic limit; request it per variable |
| `over_max_limit` | More distinct values than the site permits at all |

`distinct_value_count` and `labelled_value_count` are reported in every case, so you can always tell how large the variable is and how much of it is documented.

---

## Create

`POST /api/variables/{sid}`

Body: one variable object (variable JSON schema / exchange shape), or `{ "variables": [ … ] }` for batch create.

| | Behavior |
|---|---|
| `file_id` / `fid` | Required |
| `name` | Required |
| `uid` | **Must not** be sent on create |
| `vid` | **Ignored.** Server mints `V{n}` unique within the project |
| `var_catgry`, `var_sumstat`, counts, … | Optional; applied via `persist` (import rules: authored categories vs frequencies) |

Response **201** with `uid`, `vid`, and `variable` (assembled for microdata).

`POST /api/variables/create/{sid}` is removed.

---

## Save documentation

`PATCH /api/variables/{sid}/{uid}`

- Body is documentation / `show_*` (`sum_stats_options`) / weight / format only.
- **`var_catgry` / `var_sumstat` in the body are ignored** (will not wipe frequencies).
- Response includes `documentation_only: true`.
- Change category labels via `POST/PATCH …/categories`, not this PATCH.

### Batch (migrated)

`POST /api/variables/{sid}/batch` with `{ "items": [ { "uid", …fields } ] }` or `{ "uids", "patch" }`.

Spread labels: `POST /api/variables/{sid}/{uid}/categories/copy-to` with `{ "target_uids": [...] }`.

Claim every observed value not yet a category (empty labels): `POST /api/variables/{sid}/{uid}/categories/from-frequencies`.

---

## Weights

- API field remains `var_wgt_id` (weight variable **uid**, same file).
- Character variables cannot carry a weight.

---

## Export

`GET /api/editor/json/{sid}`, `GET /api/editor/ddi/{sid}`

- Same exchange keys (`file_id`, `vid`, `var_wgt_id`, `var_catgry`, …).
- Migrated projects assemble from tables; leftover `metadata` blob is not read.
- Export **does not rewrite** duplicate `vid`s. If duplicates exist, the API fails with `DUPLICATE_VID` — fix at import/create time (or a future report/fix tool).

---

## Migration

- CLI: `php index.php cli/migrate_variables/project/{sid}`
- Admin: `POST /api/editor/migrate_variables/{sid}`
- Idempotent; does not change stored `vid`s.
- Physical drop of `editor_variables.metadata` / `user_missings` waits until every project is migrated and the gate is on.

---

## Quick client checklist

1. List → use compact fields + `uid`; page with `offset`/`limit`; search with `q`.
2. Detail → `single` for the slim variable, `?include=categories,frequencies` for a first page of each, `/full` when you need the complete variable (round-trips, export).
3. Create → `POST /api/variables/{sid}` with `file_id` + `name` (+ optional exchange fields); omit `uid` and client `vid`.
4. Save docs → `PATCH /api/variables/{sid}/{uid}` with changed keys only; never send categories to clear them.
5. Labels → categories API or `categories/copy-to`.
6. Export shape unchanged; handle `DUPLICATE_VID` if present.
