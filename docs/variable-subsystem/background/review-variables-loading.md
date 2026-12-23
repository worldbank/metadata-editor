# Review: How to Properly Change the Way Variables Are Loaded

This document reviews the current variables loading flow, all consumers of variables data, and a safe way to change to lazy/on-demand or parallel loading.

---

## 1. Current Loading Flow

### 1.1 Where variables are loaded

**Location:** `application/views/metadata_editor/index_vuetify_main_app.php`

- **`initData`** (store action, ~line 571) runs on app **created** (root component in `index_vuetify.php`):
  1. `loadTemplatesList`
  2. `loadProject`
  3. `loadDataFiles`
  4. **`loadAllVariables`** ← loads variables for **every** data file, **sequentially**
  5. `loadExternalResources`
  6. `loadVariableGroups`
  7. `loadMetadataTypesList`
  8. (if geospatial) `loadGeospatialFeatures`

- **`loadAllVariables`** (lines 685–690):
  - Loops over `state.data_files`
  - For **each** file: `await store.dispatch('loadVariables', { dataset_id, fid: file.file_id })`
  - So: File1 → wait → File2 → wait → … (fully sequential)

- **`loadVariables`** (lines 691–739):
  - Single **file** (`fid`): requests in **batches of 500** (`offset`, `limit`, `total`)
  - GET `/api/variables/{dataset_id}/{fid}?detailed=1&offset=…&limit=500`
  - Accumulates all batches for that file, then `commit('variables', { variables, fid })`
  - Already supports pagination; only the **caller** (loadAllVariables) forces “all files, one by one”

### 1.2 Store shape

- **`state.variables`**: object keyed by **file id** (`fid`), e.g. `{ "F1": [...], "F2": [...] }`
- **`state.variables_loaded`**: boolean, set true after `loadAllVariables` finishes
- **`state.variables_isloading`**: boolean during init
- **Mutation `variables`**: `Vue.set(state.variables, data.fid, data.variables)` (replaces one file’s list)

### 1.3 Getters

- **`getVariablesByFid(fid)`**: `state.variables[fid]` (one file; can be `undefined`)
- **`getVariablesAll`**: `state.variables` (all files)
- **`getMaxVariableId`**: iterates **all** `state.variables[fid]` for all `fid`, finds max numeric part of `variable.vid` (e.g. V1, V2 → max 2). **Requires all variables in store to be correct project-wide.**

---

## 2. Consumers of Variables (Who Needs What, When)

### 2.1 Per-file variables only (one `fid`)

| Consumer | How it gets data | When it’s used |
|----------|------------------|----------------|
| **vue-variables-component** | `getVariablesByFid(this.fid)`; has `reloadDataFileVariables()` → `loadVariables(..., this.fid)` | Route `/variables/:file_id`. Only needs the **current file**. Already supports reload for one file. |
| **vue-variable-edit-component** | `getVariablesAll` then `variablesByFile[this.VariableFileID]` (current file only) | Used inside Variables route. Only needs **current file** variables. |
| **vue-variable-weights-component** / **vue-dialog-weight-variable-selection-component** | Receive `Variables` as **prop** from variable-edit; variable-edit passes current file’s variables | Weight selection: only needs variables for the **current file** in context. |
| **vue-spreadmetadata-component** | Receives `variables` as **prop** (from variables component: `selectedVariables`) | Spread metadata: works on **selected variables** in current file. |
| **vue-datafiles-component** | `reloadDataFileVariables(file_id)` → `loadVariables(..., file_id)` | After import stats: reloads **one** file’s variables. Already per-file. |

**Conclusion:** Variables **list** and **edit** UIs are per-file. They only need `loadVariables(dataset_id, fid)` for the active `fid`. They do **not** require all files’ variables to be loaded up front.

### 2.2 All variables (all files)

| Consumer | How it gets data | When it’s used |
|----------|------------------|----------------|
| **vue-variable-groups-component** | `getVariablesAll`; builds list of variables (from all files) for group membership | Route `/variable-groups`. Needs **all** variables when user selects variables for a group. |
| **vue-dialog-variable-selection-component** | `getVariablesAll`; used by variable-groups to pick variables | When user opens “Select variables” dialog. Needs **all** variables. |
| **vue-publish-options-component** | `Variables()` = `state.variables` | Computed exists; actual usage in template/methods for publish flow is unclear; export may be server-side. |
| **vue-project-package-component** | `Variables()` = `state.variables` | Computed exists; `downloadZip` uses API (e.g. `/api/editor/generate_json/`, etc.) – export is **server-side**. Client may not need variables for export. |

**Conclusion:** Only **Variable Groups** (and its selection dialog) clearly need **all** variables, and only when the user is on that route / opens the dialog. Publish and Project Package likely don’t need variables on the client for the actual export.

### 2.3 Global “next VID” (project-wide)

| Consumer | Usage |
|----------|--------|
| **vue-variables-component** | `MaxVariableID` = `getMaxVariableId` → `"V" + (MaxVariableID + 1)` when **adding a new variable** (line ~310). |
| **vue-datafile-import-component** | `MaxVariableID` = `getMaxVariableId` (e.g. for import flow). After import it calls `loadAllVariables` anyway. |

**Conclusion:** **`getMaxVariableId`** is used so the client can suggest a **unique** next `vid` (V1, V2, …). The backend **requires** `vid` on create (Variables API `create_post`). So:

- If we **don’t** load all variables up front, `getMaxVariableId` can be **wrong** (only sees loaded files), and we could create duplicate VIDs.
- To change loading safely we must either:
  - **Option A:** Backend provides “next VID” (e.g. GET `/api/variables/next_vid?sid=…` or backend assigns `vid` on create and returns it).
  - **Option B:** Load all variables only when the user performs an action that needs a global max (e.g. “Add variable” or “Import”), or keep loading all variables but **after** the rest of the page is usable (see below).

### 2.4 Post-import refresh

- **vue-datafile-import-component** (after import): `loadDataFiles`, `loadAllVariables`, `loadVariableGroups`. Explicitly refreshes everything. This can stay as-is (full refresh after import) regardless of how initial load works.

---

## 3. API Support

- **GET `/api/variables/{sid}/{fid}`**  
  - Query: `detailed=1`, `offset`, `limit`.  
  - Response: `variables`, and (when limit set) `total`, `offset`, `limit`.  
- So **per-file**, **paginated** loading is already supported. No API change needed for loading one file or loading in chunks.

---

## 4. Recommended Direction: Lazy / On-Demand by File + Optional “All” When Needed

### 4.1 Principle

- **Do not** call `loadAllVariables` inside `initData`.
- **Do** load variables **per file**, only when that file’s data is needed.
- **Do** load “all variables” only when a feature that needs them is used (Variable Groups, or when backend doesn’t provide next VID and we need `getMaxVariableId`).

### 4.2 initData change

- **Remove** `await store.dispatch('loadAllVariables', ...)` from `initData`.
- **Keep** `loadDataFiles` (so we have list of files and `file_id`s).
- Set `variables_loaded` semantics to “we have enough to show the UI” (e.g. true after project + datafiles), or introduce a separate flag like `variables_loaded_per_file: { F1: true, F2: false }` if you want to show “variables loading” per file.
- Optionally run **non-blocking** loads in parallel after first paint (e.g. load variables for first file only, or for no files) so the rest of the app isn’t blocked.

### 4.3 When to load variables for a **single file**

- **Route `/variables/:file_id`**  
  - In the Variables component (or its parent route), on **mount** or **when `file_id` becomes available**:  
    - If `getVariablesByFid(file_id)` is empty/undefined, call `loadVariables(dataset_id, file_id)`.  
  - Show a loading state for that tab until the request completes.  
- **Datafiles component** already has `reloadDataFileVariables(file_id)`; use the same pattern when a file’s variables are needed after import/stats.

This way, variables for F1 load only when user opens Variables for F1; same for F2, etc.

### 4.4 When to load **all** variables

- **Route `/variable-groups`**  
  - When the user **enters** the Variable Groups page (or when the “Select variables” dialog opens), call `loadAllVariables` once (or ensure all files’ variables are loaded).  
  - Alternatively: load variables for each file in parallel when entering the route (same as current `loadAllVariables` but triggered by route, not init).  
- **“Add variable” (and optionally import)**  
  - **If** you keep client-side VID generation:  
    - Either ensure all variables are loaded before “Add variable” is allowed (e.g. load all when opening Variables tab for the first time, or when clicking “Add variable”),  
    - Or add a backend endpoint that returns the next available VID and use that instead of `getMaxVariableId`.  
  - **If** backend is changed to assign or validate `vid` on create, you can avoid loading all variables for VID.

### 4.5 getMaxVariableId

- **Option 1 (preferred):** Backend endpoint, e.g. `GET /api/variables/next_vid?sid=818` (and optionally `fid=F1` if VID is per-file), returning e.g. `{ "next_vid": "V101" }`. Then:
  - Variables component calls this when user clicks “Add variable” instead of using `getMaxVariableId`.
  - You can remove or narrow the use of `getMaxVariableId` (e.g. only for datafile-import if needed).
- **Option 2:** When user clicks “Add variable”, if current file’s variables are loaded but you need project-wide max, dispatch `loadAllVariables` once (or load only “light” list of VIDs from an API), then compute max and create variable. Less ideal: slower and still loads a lot.
- **Option 3:** Keep loading all variables, but **after** the rest of the page (e.g. after `loadProject`, `loadDataFiles`, and maybe resources/templates) so the UI appears faster; variables load in background or when user opens Variables/Variable Groups. Easiest short-term improvement without changing VID logic.

### 4.6 Publish / Project Package

- They use API for export (generate_json, generate_ddi, packager, etc.). If no template or code path uses `Variables` for building the request body, you can leave them as-is and they will work with “variables loaded only when needed.” If any code path does use `Variables`, trigger a load (e.g. load all variables when entering Publish or Project Package, or when user clicks Export) so data is ready when needed.

---

## 5. Implementation Checklist (High Level)

1. **initData**  
   - [ ] Remove `loadAllVariables` from the initial `await` chain.  
   - [ ] Adjust `variables_loaded` / `variables_isloading` so the app doesn’t depend on “all variables loaded” for first paint.

2. **Variables route (`/variables/:file_id`)**  
   - [ ] On mount (or when `file_id` is set), if `getVariablesByFid(file_id)` is missing/empty, call `loadVariables(dataset_id, file_id)`.  
   - [ ] Show loading state in the variables list until that file’s variables are in the store.

3. **Variable Groups**  
   - [ ] When entering `/variable-groups` (or opening the variable selection dialog), ensure all variables are loaded (e.g. dispatch `loadAllVariables` once, or parallel `loadVariables` for each file).  
   - [ ] Optionally show a short “Loading variables…” when opening the dialog if not yet loaded.

4. **“Add variable” and getMaxVariableId**  
   - [ ] **Preferred:** Add backend `next_vid` (or equivalent) and use it in the Variables component instead of `getMaxVariableId`.  
   - [ ] **Alternative:** Load all variables when user first clicks “Add variable” (or when entering Variables tab) so `getMaxVariableId` is correct; document that Variable Groups and Add variable are the two “all variables” triggers.

5. **datafile-import**  
   - [ ] Keep post-import `loadAllVariables` (or equivalent) as today.  
   - [ ] If import uses `MaxVariableID`, either rely on backend for next VID or ensure all variables are loaded before that step.

6. **Optional: parallelize per-file**  
   - [ ] If you ever need “all variables” (e.g. Variable Groups), call `loadVariables` for each file in **parallel** (e.g. `Promise.all(files.map(f => loadVariables(..., f.file_id)))`) instead of sequential `await` in a loop, so total time is “max per file” instead of “sum of all files.”

---

## 6. Summary

- **Current:** Variables for **all** files are loaded **sequentially** in `initData`, which dominates project edit page load for microdata with many variables.
- **Consumers:** Most UIs (variables list, variable edit, weights, spread metadata, datafiles reload) need only **one file’s** variables; only Variable Groups (and possibly Add variable VID) need **all** variables.
- **Safe change:**  
  - Stop loading all variables in `initData`.  
  - Load **per file** when the user opens Variables for that file.  
  - Load **all** variables only when user opens Variable Groups (or the variable selection dialog) and when “Add variable” needs a global next VID (or replace that with a backend “next VID” endpoint).  
- **API** already supports per-file paginated GET; no change required for basic lazy loading.  
- **Critical dependency:** Resolve **getMaxVariableId** for new variable creation (backend next_vid vs. loading all variables when needed) so VID remains unique and backend validation still passes.
