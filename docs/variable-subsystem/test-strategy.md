# Variable subsystem — use cases and before/after test strategy

Status: proposal · 2026-11-01 · no code changes yet
Scope: editor `develop-variables` (feature), editor `metadata-editor-release` (legacy), FastAPI `metadata-editor-fastapi` (shared).
Related: `docs/variable-subsystem/plan.md` (design, §14 checklist), `docs/variable-subsystem/review-checklist.md` (findings), `docs/variable-subsystem/test-plan.md` (tests so far).

---

## 1. Where things stand (verified 2026-11-01)

### 1.1 Status documents disagree

| Source | Open | Done | Note |
|---|---|---|---|
| `docs/variable-subsystem/plan.md` §15 | 12 | 28 | Marks DB/API/UI work "done" |
| `docs/variable-subsystem/review-checklist.md` | 71 | 2 | Code review of the same work (2026-10-20) |
| Scenarios run 2026-10-31 | — | — | A15, A16, A22, A22B, A22C, A23 fail on items the plan calls done |

"Done" in the plan means "written", not "verified". **Proposal:** a use-case catalogue (§3) becomes the one place that says what works. Each row is backed by a test result, not a checkbox.

### 1.2 Three code bases, two databases, one FastAPI

| | Feature editor | Legacy editor | FastAPI |
|---|---|---|---|
| Path | `metadata-editor-feature` | `metadata-editor-release` | `metadata-editor-fastapi` |
| Branch / head | `develop-variables`, uncommitted | `develop` `da4f86fb` | `develop` `70955ff` (+ untracked files) |
| Database | `nada_editor` | `editor_release3` | — |
| Storage | `/Volumes/webdev/editor/datafiles/editor` | `datafiles/editor` (relative) | `jobs/` |
| FastAPI URL | `http://localhost:8000/` | `http://localhost:8000/` (same) | port 8000 |
| Automated tests | `tests/Scenarios` A1–A23, standalone PHP | standalone PHP only, no scenarios | pytest (see 1.4) |

### 1.3 The legacy instance is not a clean "before"

FastAPI changes made for the feature editor are already on FastAPI `develop`, and the legacy editor calls that same service:

| FastAPI commit | Date | Change |
|---|---|---|
| `ac543ee` | 2026-09-16 | **last commit before the variable work** |
| `99b7979` | 2026-09-26 | frequency planning with skip reasons, no truncation |
| `ec2eb4d`, `2fb75bb` | 2026-09-28 | frequency generation and chunked reads optimised |
| `4bc81bf` | 2026-10-25 | relaxed categorical rule; shared label/key normalisation |

Consequence: any baseline taken from the legacy editor today mixes old editor code with new FastAPI code. A true "before" needs FastAPI pinned at `ac543ee` (§4.1).

### 1.3.1 Checked 2026-11-01: frequencies, old vs new FastAPI

Method: ran FastAPI `ac543ee` (extracted with `git archive`, port 8001) next to `develop` (port 8000) and sent identical `/data-dictionary-queue` requests: first-upload payload (no `categorical`) and "user ticked Frequencies" payload (`categorical` = all variables). Files: a plain CSV, `stata_extended_missings.dta`, `spss_user_missings.sav`, `frequency_limits_test.dta`. Then uploaded the CSV in the feature editor, ticked Frequencies on two variables and regenerated.

**Unlabelled variables (incl. every CSV column): no change.** Both versions return no frequency list on first upload and a full list when the user ticks Frequencies. Strict opt-in dates from FastAPI `f1a2e7d` (2026-05-07). Both editors send `categorical` only for variables whose frequency option is on, and it is off by default for unlabelled variables. Feature editor end to end: CSV upload → `not_labelled`, no frequencies; tick + regenerate → full frequencies. **Not a regression.** Whether it is the right default for CSV is still open question 1 (§9).

**What did change (to put in the ledger, §4.4):**

| Variable (fixture) | Labels / distinct | Before | After |
|---|---|---|---|
| `income_lbl_missing` (stata_extended_missings) | 2 / 180 | 180 rows | none, `labels_did_not_cover` |
| `age` (frequency_limits) | 3 / 100 | 100 rows | none, `labels_did_not_cover` |
| `income` (frequency_limits) | 1 / 7,000 | 7,000 rows | none, `over_auto_limit` |
| `hhid_lbl` (frequency_limits) | 2 / 11,000 | 11,000 rows | none, `over_max_limit` |
| `hhid`, `weight` **ticked** (frequency_limits) | 0 / 12,000 | top 1,000 rows (truncated) | none, `over_max_limit` |

In every changed case a ticked variable under the max limit still gets its full list. These match plan slice 13 / §4.2 ("skip, never trim").

**Other findings from the same run (old and new alike — not regressions, but missing use cases):**

- **CSV leading zeros lost.** CSV column `01/02/10` is read as `int64` → categories `1/2/10`. Stata string `01` is kept. Data loss for code lists (district, ISIC codes) uploaded as CSV.
- **Sync `/data-dictionary` ≠ queued `/data-dictionary-queue`.** For `.a/.b/.c` variables the sync endpoint counts the letters as values (`q_ext` 5 frequency rows vs 2; `income_lbl_missing` 182 distinct vs 180) and ignores `categorical`. Neither editor calls the sync endpoint, but R/Python or other clients calling FastAPI directly would get different numbers. Add a "sync = queue" test or retire the sync endpoint.
- **`/version` returns `1.2.1` for both commits**, so it cannot be used for the editor ↔ FastAPI version check (§5.3) until it is bumped per release.
- CSV categories sort as strings (`1, 10, 2`).
- **Interval type flips when a ticked variable is over the max limit** (first `diff.php B A --step=S1`, 2026-11-01): `hhid`, `weight` in `frequency_limits` go `discrete` → `contin` in the current FastAPI. That rewrites user-visible metadata as a side effect of skipping frequencies. Decide: intended (add a ledger rule) or a bug.

Scratch scripts used (not in the repo): `compare_freq.py` (old vs new dictionary diff) and `csv_e2e.php` (editor CSV flow). They are the seed of the §4.3 diff tool.

### 1.4 Test suites today

| Suite | Result | Problems |
|---|---|---|
| FastAPI pytest | 143 pass, 5 skip, 6 xfail, **1 fail**, **2 collection errors** | `test_sav_reader` writes to `/tmp/test.sav`; `test_timeseries_chart_year_gaps` imports a removed function; `test_stata_underscore_export.py` is a script, not a test |
| FastAPI tests in git | **none** | FastAPI `.gitignore` ignores `tests/` |
| Editor tests in git | ✅ since 2026-11-10 | own repo `/Volumes/webdev/metadata-editor-tests` (`22ff625`); editor `.gitignore` ignores `/tests/`; `tests/…` paths in this file mean that repo |
| FastAPI API-level tests | **none** | tests call `src/utils` and readers directly; no test hits `/data-dictionary`, `/export-data-queue`, etc. |
| Editor ↔ FastAPI contract | **none** | the request/response shape is defined only by the code on both sides |

---

## 2. Approach

Four layers. Each answers one question; each must be runnable against "before" and "after".

| Layer | Question | Runs against |
|---|---|---|
| **L0 Use-case catalogue** | What must the product do? | — (document) |
| **L1 Data corpus + expected values** | What is the right answer for this file, independent of any code? | — (fixtures + manifests) |
| **L2 FastAPI tests** | Does the data service give the right answer, and the same answer to both editors? | FastAPI old (`ac543ee`) and new |
| **L3 Editor scenarios** | Does the whole pipeline (upload → stats → edit → export → re-read) give the right answer? | legacy editor and feature editor |
| L4 Manual | What can't be scripted (UI, perceived speed) | both editors |

Two kinds of comparison:

- **Oracle checks.** Compare against the L1 manifest. Tells you who is *right*.
- **Differential checks.** Compare before vs after snapshots. Tells you what *changed*. Every difference is then classified against an **intended-change ledger** (§4.4) as intended, fixed or regression.

---

## 3. L0 — Use-case catalogue

### 3.1 Format

One file (`docs/variable-use-cases.md`, or a CSV so it can be filtered). One row per use case:

| Field | Example |
|---|---|
| ID | `MISS-04` |
| Area | Missing values |
| Path | UI · API · R/Python · CLI · job |
| Use case | Declare 98/99 missing on a numeric var in the editor, recompute |
| Input | `stata_extended_missings.dta` / `q_num_miss` |
| Expected | vald 150, invd 50, mean 2; 98/99 in `var_invalrng`; export carries missings |
| Legacy behaviour | (filled from the baseline run) |
| Intended change? | none / ledger ref |
| Tests | FastAPI `test_…`, scenario `A23`, manual `M3` |
| Status | pass · fail (ref) · untested |

The status column is filled by test runs, not by hand.

### 3.2 How to find the use cases we've missed

1. **Routes diff.** List every route and controller method in both editors (`routes.php` plus `api/*` methods) and every FastAPI endpoint. Anything without a use case is a gap; anything removed in feature needs a "retired" row.
2. **FastAPI parameter matrix.** For each endpoint, list every request field (`weights`, `missings`, `dtypes`, `categorical`, `var_names`, limits, export options). Each field × each fixture type is a candidate row.
3. **Capture real traffic.** Log the request bodies the legacy editor sends to FastAPI over a normal session (upload, recompute, export). Every distinct payload shape is a use case and becomes a compatibility test (§5.3).
4. **Walk the legacy UI.** Every menu, tab, button and dialog in project → data files → variables → categories / statistics / weights → export. Use §14 of the plan as the starting list.
5. **R/Python clients and NADA publish.** Every client function that touches variables or data files.
6. **Real projects.** Pick 5–10 production projects with unusual shapes (very wide, many files, heavy weights, SPSS ranges, Stata `.a–.z`, non-Latin labels) and list what they exercise.

### 3.3 Seed list by area

The catalogue starts from the plan's §14 (F, V, C, X, G rows). Below are the data-side areas the user asked about, with cases that are **not yet in any document** marked ★.

**INGEST — reading data files (FastAPI `/metadata`, `/name-labels`, `/data-dictionary`)**

| | CSV | Stata `.dta` | SPSS `.sav` |
|---|---|---|---|
| Versions / variants | ★ delimiter `,` `;` tab; ★ quoted newlines; ★ BOM; ★ UTF-8 vs latin-1; ★ decimal comma; header only; empty file | 13/14/15 (117–119); ★ v8–12 (old `.dta`); ★ `strL`; long var names | `.sav`; ★ `.zsav` (compressed); ★ old encodings (code pages) |
| Types | ★ type inference (`"01"` stays string, `1.0` numeric, mixed column) | byte/int/long/float/double; `%td/%tc` dates; strings | numeric, string, ★ long string >255, dates `DATE`/`DATETIME` |
| Labels | none (★ what freq rule does then) | value labels; shared label sets ★; label on unused value | value labels; measure (nominal/ordinal/scale) |
| Size | ★ 1M+ rows; chunk boundaries | wide (3k+ vars); chunked read; ★ counts identical across chunk sizes | chunked read (≥ threshold); ★ same |

**STATS — summary statistics**

- vald / invd / min / max / mean / stdev for numeric; vald / invd only for strings; min / max for dates.
- ★ Precision kept end to end (`156.66755315036724` must not become `156.66755315037`, review P2-5).
- ★ All values missing; single distinct value; constant zero; very large / very small numbers; negatives.

**FREQ — frequencies and categories**

- Frequency rule outcomes: computed, `not_labelled`, `labels_did_not_cover`, `over_auto_limit`, `over_max_limit`, user `categorical` override.
- ★ CSV (no labels): what the user gets, and how they turn frequencies on.
- ★ Frequencies identical for chunked vs single read.
- Category keys: `1` = `"1"` = `1.0`; `"01"` ≠ `"1"`; `.a` vs `a`; ★ `-0`, `1e3`, NBSP.
- Labels vs frequencies merge: label without data ("not in data"), data without label, deleted label, label description `txt`.
- Percent denominator (valid vs total, review P2-6) — decide, then test.
- ★ Sysmiss row: never double-counts declared missings (found 2026-10-31).

**WGT — weights**

- Weighted frequencies, mean, stdev; weight with zeros, system missing, ★ negative values, ★ all-zero weight.
- Weight variable rules: same file only, numeric only, not itself weighted, cannot delete a weight in use.
- Weight change marks stats stale; recompute clears stale and adds weighted stats.
- ★ Weighted variable that has `.a–.z` missings (fails today, A22C).
- ★ Weighted string/categorical variable (frequencies only).
- Weights through DDI (`wgt`, `wgt-var`), JSON (`var_wgt_id`), duplicate file/project/version (remapped), ★ cross-file / dangling refs on import (dropped silently today).

**MISS — missing values (import and export)**

| Source | Case | Import expectation | Export expectation |
|---|---|---|---|
| Stata | `.a–.z` labelled | missing category + `var_invalrng`; excluded from stats | written back as `.a` with label |
| Stata | `.a–.z` unlabelled | `var_invalrng`; frequency row | written back as `.a` |
| Stata | numeric 98/99 declared in editor | excluded after recompute | ★ how written (Stata has no numeric user-missing) |
| Stata | sysmiss `.` | invd | `.` |
| Stata | ★ only missing codes labelled | no frequency table | — |
| SPSS | discrete user missings (≤3) | missing categories, excluded | user-missing kept in `.sav` |
| SPSS | range `lo..hi` (+ one discrete) | **lost today** | range kept in `.sav` |
| SPSS | ★ `LO THRU x`, `x THRU HI` | — | — |
| SPSS | ★ string user missing | — | — |
| CSV | ★ letter codes in numeric column; empty cell; `NA`, `.` | declared vs inferred | ★ how written |
| DDI | `catgry@missing="Y"` | `is_missing` | `missing="Y"` |
| DDI | `<invalrng><item>` / `<range>` | **lost today** | **not written today** |
| Editor | mark/unmark missing on a category; delete a missing category | one owner (review P2-10) | follows |

**EXPORT-DATA — writing data files (FastAPI `/export-data-queue`, `/generate-csv`)**

- Export to DTA / SAV / CSV, then **re-read the exported file with FastAPI** and compare dictionary to the source. ★ This round trip is the strongest single check and is not done anywhere today.
- Value labels applied; variable labels; formats; dates.
- ★ Name rules: Stata 32 chars, leading `_`, SPSS reserved words, case; `validate_export` reports problems instead of failing in FastAPI.
- ★ Labels on non-integer codes (Stata refuses), string variables with labels (Stata refuses).
- Columns removed (`/remove-csv-columns-queue`), CSV regenerated after rename.

**META — metadata exchange** (JSON, DDI 2.5, ZIP package, partial import, data dictionary CSV, NADA publish, PDF/HTML reports, Croissant). Round trips with categories, frequencies, stats, weights, missings intact.

**PROJ / EDIT / ACL / UPGRADE** — already listed in plan §14 (F, V, G rows) and review P0-2/3/6/10–14.

**COMPAT — mixed versions** ★

- Legacy editor + new FastAPI (FastAPI deployed first).
- Feature editor + old FastAPI (editor deployed first). Plan §15.6 notes no version handshake.
- Legacy projects (data_version 1) upgraded on the feature editor give the same exports as the legacy editor did.

---

## 4. Before/after mechanics

### 4.1 Environments

Run three combinations. Each one answers a different question.

| Env | Editor | FastAPI | Purpose |
|---|---|---|---|
| **B (before)** | legacy `metadata-editor-release` | **`ac543ee`** in a separate worktree on **port 8001** | true baseline |
| **C (compat)** | legacy | `develop` on 8000 | what legacy users see if FastAPI ships first |
| **A (after)** | feature `develop-variables` | `develop` on 8000 | target |

How:

- `git -C metadata-editor-fastapi worktree add ../metadata-editor-fastapi-before ac543ee`, then run it with its own venv on port 8001 and its own `jobs/` directory.
- Point the legacy editor at it with `EDITOR_DATA_API_URL=http://localhost:8001/`. The editor already reads that variable in `config/editor.php`.
- Run the legacy editor's job worker. Keep each editor's worker separate; both instances share nothing but FastAPI.
- Optional: a fourth env, feature editor + FastAPI `ac543ee`, to answer "editor first" (expected to fail clearly, not silently).

### 4.2 What to snapshot

For every fixture, in every environment, capture normalized JSON at each step of the pipeline:

| Step | How |
|---|---|
| S1 FastAPI dictionary | call `/data-dictionary` directly with a fixed payload (no editor involved) |
| S2 Editor after upload | project JSON export (`api/editor/json/{sid}`) |
| S3 Editor DDI | DDI export |
| S4 After edits + recompute | JSON export after a scripted set of edits (label, missing codes, weight) and a whole-file recompute |
| S5 Exported data | export DTA / SAV / CSV, re-read with FastAPI `/data-dictionary`, snapshot that |
| S6 After upgrade | (A only) a legacy-DB project migrated 1 → 2, then S2–S5 |

Normalize before saving: drop `uid`, timestamps, `idno`, job ids; sort variables by name and categories by value key; round floats to a fixed precision only for display, and keep the raw value alongside.

Store as `tests/baselines/{env}/{fixture}/{step}.json`. Baselines from B are recorded once and kept; A and C are re-run on every change.

### 4.3 Comparing

A small diff tool (PHP or Python) reads two baseline trees and prints, per fixture, step and variable:

```
stata_extended_missings / S4 / q_num_miss
  var_sumstat.mean   B: 2.0    A: 26.1     REGRESSION (ledger: none)
  var_catgry[2]      B: Medium A: (absent) INTENDED  (ledger: L-03 label delete kept)
```

and a summary per use-case area. Every line is tagged by matching it against the ledger.

### 4.4 Intended-change ledger

A short table of differences we *expect* between B and A, each with a reason and a decision date. Examples to start from:

| ID | Difference | Reason |
|---|---|---|
| L-01 | labelled vars with many unlabelled values get no list (`labels_did_not_cover`); over auto limit skipped unless ticked | plan slice 13 / FastAPI `99b7979`. (Unlabelled → no list is **not** a change: strict opt-in since `f1a2e7d`, 2026-05-07) |
| L-02 | frequency lists are never trimmed; skipped instead (ticked vars over max: before top 1,000, after none) | plan §4.2 |
| L-03 | categories (labels) and frequencies are separate; a deleted label stays deleted after recompute | plan §3.4–3.6 |
| L-04 | duplicate VIDs across files prefixed at import (`F2_V1`) | P0-11 |
| L-05 | compact variable list API (no `var_catgry`) | plan §8 |

Anything not in the ledger is a regression until someone adds it.

### 4.5 Upgrade path (the real-world "before → after")

Users won't re-upload; their projects will be migrated. So:

1. On env B, import every fixture into projects in `editor_release3` and take S2–S5.
2. Copy `editor_release3` (and its storage) to a scratch DB, and point a copy of the feature editor at it.
3. Run `php index.php cli/migrate_variables/all`.
4. Take S2–S5 again in env A on the same projects and diff against B.

This also rehearses the production upgrade (plan §15.6) on known data.

---

## 5. FastAPI test plan (L2)

### 5.1 Fix the base first

1. Put `tests/` under version control in FastAPI (un-ignore it, or move fixtures and tests to a shared test repo used by both). Without this, "run the same tests on the old commit" is impossible.
2. Fix the 1 failing test (`/tmp/test.sav` → `tmp_path`) and the 2 collection errors.
3. Pin test dependencies (pyreadstat, pandas versions change missing-value behaviour).

### 5.2 Endpoint-level tests (new)

Use FastAPI's `TestClient` against `main.app`, one fixture × one endpoint per test, compared with the fixture manifest (§6):

| Endpoint | Cases |
|---|---|
| `/metadata`, `/name-labels` | every fixture: names, labels, types, formats, value labels, user missings, row/col counts, encodings |
| `/data-dictionary` (sync) and `/data-dictionary-queue` + `/jobs/{id}` | identical results; every parameter: `weights`, `missings`, `dtypes`, `categorical`, `var_names`, limits; chunked vs not |
| `/data-dictionary-variable` | same as above for one variable |
| `/export-data-queue` | DTA/SAV/CSV for each fixture; **re-read** the output and compare with the source manifest (labels, missings, types, counts) |
| `/generate-csv-queue`, `/remove-csv-columns-queue` | columns, order, encoding, missing representation |
| `/jobs`, cleanup | job lifecycle, failure messages are readable |

### 5.3 Contract and compatibility tests

- Write the request and response of each editor-facing endpoint as a JSON Schema (or pydantic model already in `main.py`, exported). The editor's scenarios validate the requests it sends against the same schema. This stops silent drift (review P2-27).
- **Replay tests:** store real request bodies captured from the legacy editor and from the feature editor (§3.2 step 3) under `tests/payloads/{legacy,feature}/`. Each one replays against FastAPI and must succeed with the expected result. Legacy payloads must keep working as long as legacy editors exist.
- Add `/version` assertions so the editor can later refuse an incompatible FastAPI.

### 5.4 Run old vs new

Run the same test files (once in git) against the `ac543ee` worktree and `develop`. Tests that are supposed to differ are marked with the ledger ID, so the run shows "expected difference" instead of failing.

---

## 6. L1 — Data corpus

### 6.1 Rules

- **Synthetic first.** Small files where every variable is one case and every count is fixed in the generator, the way `make_missing_value_fixtures.py` and `make_frequency_limits_fixture.py` already work.
- **Manifest per file** (`{fixture}.expected.json`): per variable, the expected type, labels, missing codes, vald/invd/min/max/mean/stdev, weighted values, frequency rows. Written from the generator's own numbers, not from FastAPI output. This is the oracle both implementations are judged by.
- **One home.** Generators and fixtures live in one place (FastAPI repo or a shared folder) and both repos use them. No hand copies that drift (today `stata_extended_missings.dta` and `spss_user_missings.sav` are copied by hand).
- **A few real files** (anonymised or public: e.g. a DHS/LSMS-style household file, a large SPSS file, a non-Latin label file) for performance and "things we didn't think of". Large ones are not committed; a script downloads or generates them.

### 6.2 Suggested fixture set

| File | Covers |
|---|---|
| `stata_extended_missings.dta` (have) | `.a/.b/.c`, 98/99, letters vs missings, leading zeros, dates, weight with zeros/sysmiss |
| `spss_user_missings.sav` (have) | discrete user missings, range + discrete, ordinal, string id, date |
| `frequency_limits_test.dta` (have) | every frequency rule outcome |
| `stata_versions/` ★ | same small frame written as v13/v14/v15/v118/v119 and old v8–12, incl. `strL` |
| `spss_variants/` ★ | `.zsav`, long strings, `LO THRU`/`THRU HI`, string missing, scale-but-labelled, latin-1 file |
| `csv_variants/` ★ | `,` `;` tab, BOM, latin-1, decimal comma, quoted newlines, `NA`/`.`/empty, leading zeros, mixed column, letter missings |
| `weights.dta` / `.sav` / `.csv` ★ | weight with zero, negative, all-zero, missing; weighted categorical, weighted continuous, weighted string; var with `.a` weighted |
| `labels_edge.dta` ★ | shared label sets, label on unused value, UTF-8 / non-Latin, long labels, non-integer labelled code |
| `wide_5000.dta`, `long_1m.csv` ★ (generated) | performance, chunking; counts must match a single read |
| `edge_cases_ddi25.xml` (have) | DDI missings, ranges, codes not in data, weights, duplicate IDs |
| `MICRODATA_TEST_PROJECT` (have) | real-looking package (JSON + DDI + DTA) |

---

## 7. L3 — editor scenarios that run on both editors

The current runner (`tests/Scenarios/run.php`) talks to one URL and assumes feature-only endpoints. Suggested changes:

- `--env=B|C|A` selects base URL, API key, DB and FastAPI URL from `config.local.php`.
- Split scenarios into **shared** (only endpoints that exist in both editors: create project, import ZIP/DDI/JSON, upload data, recompute, export JSON/DDI, export data) and **feature-only** (paged categories, migration, skip reasons…).
- Shared scenarios **write snapshots** (§4.2) as well as asserting against the manifest; feature-only scenarios keep asserting.
- Run the shared set on B, C, A and diff.

Keep the existing A-series as the feature-only regression suite.

---

## 8. Suggested order

| Step | What | Output |
|---|---|---|
| 1 | Hygiene: put FastAPI and editor tests/docs in git; fix the 3 broken FastAPI tests | tests versioned, green base |
| 2 | ✅ Checked the CSV / unlabelled-frequency risk (§1.3.1): not a regression; changes listed in the ledger | ledger L-01, L-02 |
| 3 | ✅ Env B/C/A set up (2026-11-01): FastAPI `ac543ee` permanent on 8001 (`/Volumes/webdev/metadata-editor-fastapi-before`); runner, diff and ledger in `tests/Baselines/`. B recorded for S1; A recorded for S1–S3. **Pending:** legacy API key → record B and C S2/S3 | `tests/Baselines/README.md` |
| 4 | Use-case catalogue v1: plan §14 + §3.3 seeds + routes diff + FastAPI parameter matrix | `variable-use-cases.md`, every row "untested" |
| 5 | Corpus: move generators to one home, add manifests, add ★ fixtures | `tests/fixtures/*` + `*.expected.json` |
| 6 | FastAPI endpoint tests + export round trip + replay payloads | L2 suite, run on old and new |
| 7 | Snapshot runner + diff tool + ledger; record B baselines | `tests/baselines/B/…` |
| 8 | Shared editor scenarios on B, C, A; upgrade-path run (§4.5) | first full diff report |
| 9 | Triage every diff → ledger or bug; fix P0s with tests | catalogue status column filled |
| 10 | Manual sessions M1–M7 (test plan §3) on the fixtures | UI findings |

Steps 1–3 are small and unblock everything. Step 2 may change priorities, because it affects users of the current release as soon as FastAPI `develop` is deployed.

---

## 9. Open questions for you

1. Is "no frequencies for unlabelled variables" (including all CSV variables) the intended behaviour, or should CSV / unlabelled discrete variables still get frequencies up to the auto limit?
2. Has FastAPI `develop` (after `ac543ee`) already been deployed anywhere legacy editors use it?
3. Where should shared fixtures and tests live: FastAPI repo, editor repo, or a separate test-data repo?
4. Can we get a copy of a production editor database (or a representative subset) for the upgrade rehearsal?
5. Percent denominator: valid cases or all cases (review P2-6)?
6. Canonical owner of missing codes: `missing_codes` column, `is_missing` on categories, or both kept in sync (review P2-10)?
