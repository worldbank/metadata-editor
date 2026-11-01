# Before/after baselines

Record the same fixtures through three environments and diff the results. Design: `docs/variable-subsystem/test-strategy.md` §4.

| Env | Editor | FastAPI | Answers |
|---|---|---|---|
| **B** before | legacy `/Volumes/webdev/metadata-editor-release` | **before**: `/Volumes/webdev/metadata-editor-fastapi-before` (`ac543ee`), port **8001** | true baseline |
| **C** compat | legacy | **current**: `/Volumes/webdev/metadata-editor-fastapi` (`develop`), port 8000 | legacy users if FastAPI ships first |
| **A** after | feature (this repo) | current, port 8000 | target |

## One-time setup

1. **FastAPI before** is a permanent git worktree of the FastAPI repo, detached at `ac543ee`, with its `.venv` linked to the main FastAPI venv (requirements are identical; `PINNED_REQUIREMENTS.txt` records the versions). Start / stop:

   ```bash
   cd /Volumes/webdev/metadata-editor-fastapi-before && PORT=8001 HOST=127.0.0.1 ./start.sh
   cd /Volumes/webdev/metadata-editor-fastapi-before && ./stop.sh
   ```

   It keeps its own `db/jobs.sqlite`, `jobs/` and `logs/`, so it never shares jobs with the current FastAPI. Do not `git checkout` in that folder; it must stay at `ac543ee`.

2. `cp tests/Baselines/envs.local.php.example tests/Baselines/envs.local.php` (gitignored). Env A reuses `tests/Scenarios/config.local.php`.

3. **Legacy API key** for B and C: in the legacy editor (`http://localhost/metadata-editor-release`) create an API key for an admin user, and paste it into `api_key` for both B and C in `envs.local.php`. Without it, B and C record step S1 only.

## Run

```bash
php tests/Baselines/env.php status          # which FastAPI is up, which one legacy uses, keys present

php tests/Baselines/env.php use B           # legacy -> FastAPI before (writes an untracked override)
php tests/Baselines/snapshot.php B
php tests/Baselines/env.php use C           # legacy -> its own config again
php tests/Baselines/snapshot.php C
php tests/Baselines/snapshot.php A

php tests/Baselines/diff.php B A            # writes out/diff-B-A.md; exit 1 if anything is unexplained
php tests/Baselines/diff.php B C
```

Options: `--only=csv_plain,spss_user_missings`, `--steps=S1` (snapshot); `--fixture=…`, `--step=S2` (diff); `--no-worker` if a worker for that editor is already running.

`snapshot.php` starts a job worker for the editor under test and stops it at the end. It refuses to record B or C when the legacy switch is on the wrong FastAPI, and checks that the upload's dictionary job ran on the expected FastAPI.

**Record B once and keep it.** Re-record A and C after every change and diff against B.

## Steps

| Step | What | File |
|---|---|---|
| S1 | FastAPI `/data-dictionary-queue` called directly: first-upload payload, and Frequencies ticked on every variable | `S1-first-upload.json`, `S1-ticked.json` |
| S2 | Editor: new project, upload (data) or import (DDI / ZIP), export project JSON | `S2-project-json.json` |
| S3 | Same project, DDI export | `S3-ddi.json` |

Not yet: S4 (edits + recompute), S5 (export DTA/SAV/CSV and re-read), S6 (legacy DB upgraded to v2). The two editors' edit APIs differ, so S4 needs per-editor drivers.

Fixtures are listed in `lib.php::bl_fixtures()`: Stata extended missings, SPSS user missings, frequency limits, plain CSV, the 8,000-row test `.dta`, the DDI edge-case file, and the test project ZIP.

## Reading the diff

Snapshots are normalised first: numbers in shortest round-trip form, variables keyed `fid/name`, categories keyed by value, weights by variable name, IDs dropped. Each difference is tagged:

| Tag | Meaning |
|---|---|
| `L-xx` | matches an intended change in `ledger.json` |
| `precision` | both numeric, within 1e-9 relative |
| `only-before` / `only-after` | field exists on one side only |
| `UNEXPLAINED` | a regression until someone adds a ledger rule with a reason |

Summary counts are per variable and field. A 7,000-row frequency list counts once, not 7,000 times. Lists with more than 10 differing rows are collapsed to one line.

## Files

| File | |
|---|---|
| `env.php` | status; switch legacy between B and C |
| `snapshot.php` | record one environment |
| `diff.php` | compare two environments |
| `ledger.json` | intended changes (rules) |
| `lib.php` | fixtures, env config, normalisers |
| `envs.local.php` | local URLs and keys (gitignored) |
| `out/` | snapshots and reports (regenerated) |
