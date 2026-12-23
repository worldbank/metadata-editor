# Variable subsystem — work tracker

Everything about the variable storage rewrite (`develop-variables`) lives here, so progress survives between sessions. Start with **PROGRESS.md**.

| File | What it is | Update when |
|---|---|---|
| [PROGRESS.md](PROGRESS.md) | Where things stand, dated log, next steps, how to resume | end of every work session |
| [finish-plan.md](finish-plan.md) | Approved route to merge-ready (2026-11-10): phases 0–6, what counts as done, coverage method | a phase completes or scope changes |
| [FINDINGS.md](FINDINGS.md) | Every verified bug / gap / decision, with evidence and status | a test or check finds something |
| [plan.md](plan.md) | Design and delivery plan; §14 manual checklist; §15 implementation status | design changes |
| [review-checklist.md](review-checklist.md) | Code review findings P0–P3 (2026-10-20) | an item is fixed (tick it, link the test) |
| [test-strategy.md](test-strategy.md) | How we make sure all use cases are documented and tested; before/after method | method changes |
| [test-plan.md](test-plan.md) | Concrete automated and manual tests, data-shape matrix | tests are added or run |
| [missing-values-model.md](missing-values-model.md) | Proposed clean data model for missing values (table, derived flags, UI, export, upgrade 2 → 3) | decisions D-04, D-06, D-07, D-08 |
| [missing-values-review.md](missing-values-review.md) | How each kind of missing value flows through import, storage, stats and export; fix order | missing-value behaviour changes |
| `background/` | Earlier design notes the plan links to (schema v2, migration steps, R/Python API, assessment, loading review) | rarely |

Code and tools that go with these docs:

| Path | |
|---|---|
| `/Volumes/webdev/metadata-editor-tests/Scenarios/` | API scenario tests A1–A44 (`php Scenarios/run.php`, run from that repo) |
| `/Volumes/webdev/metadata-editor-tests/Baselines/` | Before/after runner: environments B/C/A, snapshots, diff, ledger of intended changes |
| `/Volumes/webdev/metadata-editor-tests/fixtures/` | Stata, SPSS, CSV, DDI and package fixtures |
| `/Volumes/webdev/metadata-editor-fastapi-before` | Pinned pre-change FastAPI (`ac543ee`) on port 8001 |

Rules:

- A finding gets an ID in FINDINGS.md (`F-nn`) and links to the review item (`P0-1`…) when there is one.
- "Done" means a test shows it, not that code was written. Link the test.
- Keep the dated log in PROGRESS.md short: what changed, what was learned, what is next.
