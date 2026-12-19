# Metadata Editor Security Checklist

Source: static, read-only review of `application/controllers/api/` (2026-11-09), using the bug classes fixed in NADA's API permission pass. Nothing was executed against a running site.
Status tags: **[confirmed]** = re-read in the code after the review; **[reported]** = found in the review by reading the code, not re-read; **[suspected]** = depends on behaviour not traced end to end.

Work top to bottom. Tick each box when fixed and verified.

**High (H1–H15):** fixed in code; verified with `php tests/Resumable_upload_test.php`, `php tests/Security_path_helpers_test.php`, `php tests/Security_template_immutable_fields_test.php`, and `php tests/Security/api_smoke.php` (local sandbox, admin + limited API keys). **M6:** complete (admin metadata read/patch require project access).

Context that applies to many items:
- Self-registration is on (`site_user_register='yes'`), so "any logged-in user" includes accounts with no roles.
- Any logged-in user can create a project, so has `edit` on at least one project.
- Project folders are `datafiles/editor/<bucket>/nada_hash(sid)`. `nada_hash` is an unsalted SHA-256 of the id, so any project's folder path can be computed.
- Not found: constructor checks keyed on `router->fetch_method()` (NADA H11). Only `auth/*` and `widgets/*` GET are anonymous in `config/rest.php`. No controller catches the `user_has_project_access` exception and carries on.

---

## High

### No access check

- [x] **H1. Any user can delete any project version** [confirmed]
  - `Versions.php:229-271` `delete_post` (`POST api/versions/delete`, `api/editor/versions/delete`).
  - It calls `get_version_by_version`, then `unlock_project` and `delete_project`, with no `user_has_project_access`. `delete_by_id_post` in the same file correctly requires `admin`.
  - Exploit: post `{"id":<any main sid>,"version":"1.0.0"}`. Version numbers are guessable, and "Version not found" confirms which exist.
  - Fix: resolve the sid and require `admin` before the lookup.

- [x] **H2. Any user can read any project's CSV microdata** [confirmed]
  - `Data.php:1064` `read_csv_get` (`GET api/data/read_csv/{sid}/{fileid}`).
  - Only `check_id_exists`; no ACL call. File ids (`F1`, `F2`, …) are guessable; up to 100 rows per call. The error message also returns the absolute CSV path.
  - Fix: `user_has_project_access($sid,'view')`.

- [x] **H3. Any user can write or delete admin metadata on any project** [confirmed] (writes + patch: template `edit` and project `edit`; reads: M6)
  - `Admin_metadata.php:315-364` `data_post` (`POST api/admin-metadata/data`); the template check is commented out at line 341. `Admin_metadata_model::upsert` does no ACL check.
  - `Admin_metadata.php:437-463` `data_remove_post`: no check. Line 460 also references an undefined `$template_uid`.
  - Fix: require `user_has_admin_metadata_access($template_id,'edit')` and `user_has_project_access($project_id,'edit')`.

### Check on one object, action on another

- [x] **H4. Bulk issue endpoints check only the first id** [confirmed]
  - `Issues.php:670-710` `bulk_status_post`, `:717-750` `bulk_delete_post`. Access is checked on `ids[0]`'s project; `Project_issues_model::bulk_update_status` / `bulk_delete` (`:514`, `:556`) run `WHERE id IN (...)` with no project filter.
  - Exploit: `{"ids":[<own issue>,1,2,3,...]}` changes or deletes issues in any project.
  - Fix: check every id's project, or add `project_id = <checked project>` to the query.

- [x] **H5. Geospatial `read_csv` reads any project's feature CSV** [reported]
  - `Geospatial_features.php:1472-1488` (`GET api/geospatial_features/read_csv/{sid}/{feature_id}`). `view` is checked on `{sid}`; `read_feature_csv($feature_id)` never checks the feature belongs to it.
  - Fix: load the feature and check access on `feature['sid']`.

- [x] **H6. Geospatial metadata refresh overwrites any feature** [reported]
  - `Geospatial_features.php:877-1000` `metadata_refresh_status_get` (`GET …/metadata_refresh_status/{sid}?job_id=&feature_id=`). `edit` on `{sid}` only; `feature_id` isn't tied to the project and `job_id` isn't tied to the user.
  - Effect: overwrites the victim feature's metadata and bounds, deletes its characteristics, and inserts new ones with the attacker's `sid`. A GET with side effects.
  - Fix: require `feature['sid'] == $sid`; make it POST.

### Publishing with another user's catalog credentials

- [x] **H7. `POST api/jobs` accepts any `payload.user_id`** [confirmed]
  - `Jobs.php:333-335` fills `user_id` only when empty. `enforce_enqueue_project_access` checks project edit but not `user_id` or `catalog_connection_id`. `libraries/Jobs/handlers/PublishProjectJob.php:101` uses `$payload['user_id']` to load the connection, so it publishes with that user's NADA API key.
  - Exploit: `{"job_type":"publish_project","payload":{"project_id":<own>,"catalog_connection_id":<admin's>,"user_id":<admin id>,"delete_nada_resources":true}}`.
  - Fix: always set `$payload['user_id'] = $this->user_id` in `index_post`.

### Collection and template takeover

- [x] **H8. Collection edit lets a user take ownership or re-parent the collection** [confirmed]
  - `Collections.php:169-181` `update_post` checks collection `edit` and passes the raw body to `Collection_model::update`, whose field list (`Collection_model.php:13-22`) includes `created_by` and `pid`.
  - `{"created_by":<self>}` makes the caller owner, so `user_can_manage_collection_acl` passes. `{"pid":<own collection>}` moves the collection under the caller's tree once `rebuild_tree` runs (any `move_post`), with no check on the destination.
  - Fix: strip `created_by`, `created`, `pid` in `update_post`; route re-parenting through `move` with admin on source and destination.

- [x] **H9. Collection edit is enough to grant project admin on every project in the collection** [confirmed]
  - `Collections.php:470-489` `user_project_access_post`, `:552-567` `remove_user_project_access_post`. Only `user_has_collection_acl_access(…,'edit')`, but the rows in `editor_collection_project_acl` grant view/edit/admin on every project in the subtree.
  - Exploit: `{collection_id, user_id:<self>, permissions:"admin"}`.
  - Fix: require `user_can_manage_collection_acl()`.

- [x] **H10. Template update whitelist strips nothing but `template_type`** [confirmed]
  - `Templates.php:338-364` `update_post` checks `user_has_template_access($uid,'edit')`. In `Editor_template_model::update` (`:765-785`), `unset($valid_fields['id'])` / `['uid']` run on a list (keys 0..n), so they remove nothing.
  - A shared-edit collaborator can set `owner_id` (then purge, re-share, rename), `is_deleted`, `deleted_by`, `created_by`, `is_private`, and also `id` and `uid`.
  - Fix: filter with `array_diff($this->fields, [...])` and exclude id, uid, owner, audit and deletion fields.

### Path traversal through stored file names

A value saved by an edit request on the caller's own project is later joined into a filesystem path.

- [x] **H11. Geospatial `data_file` reads and writes any file** [confirmed sink; reported write path]
  - Saved by `Geospatial_features.php:195-217` `update_post` (`data_file` is updatable). Read in `Geospatial_features_model.php:1039` (`project_dir.'/geospatial/'.$feature['data_file']`) via `read_csv`. Written via `csv_generate_post` (`:1142-1158`), which also creates directories with mode 0777.
  - Exploit: set `data_file` to `../../../../application/config/database.php`, then call `read_csv`.
  - Fix: `basename()` on save; realpath containment under `geospatial/` on read and write.

- [x] **H12. Data file `file_physical_name` reads and deletes any file** [reported]
  - `Datafiles.php:181-224` `index_post` (update branch), through `Editor_datafile_model::data_file_update` (`:1717`). `validate_filename` runs on insert, not on update.
  - Read: `download_get` (`:508`, `…/download/{sid}/{fid}/original`) via `get_files_info` and `force_download2`. Delete: `delete_file_post`, `delete_post` (`:452`, `:482`) via `delete_physical_file`.
  - Fix: validate on update; realpath containment in `get_files_info` and `delete_physical_file`.

- [x] **H13. Project `thumbnail` option reads any file** [reported]
  - `Editor.php:531` `options_post` stores `thumbnail` verbatim (`Editor_model::set_project_options` `:803`). `thumbnail_get` (`Editor.php:1305`) calls `download_project_thumbnail` (`Editor_model.php:1931`), which does `readfile(project_folder.'/'.$thumbnail)`. `Files.php:446` `thumbnail_delete` uses `safe_unlink_file`, which checks the name, not containment.
  - Fix: reject client-set `thumbnail`; containment check on read and delete.

- [x] **H14. `unzip_post` extracts any zip on the server** [reported]
  - `Files.php:403`, `Editor_resource_model::unzip_file` (`:1388`) checks only that the first segment is `documentation|data|thumbnail`; `..` isn't rejected.
  - Exploit: `file_name=/documentation/../../<bucket>/<hash of victim sid>/documentation/x.zip`, then fetch the contents with `api/files/download/{own sid}?file=tmp/...`.
  - Fix: realpath the target and require it under the project's `documentation` or `data` folder.

- [x] **H15. Resumable `upload_id` is used as a path without validation** [reported; write chain suspected]
  - `Files.php:119-123`, `Data.php:109` (`datafile_post`), `Data.php:178` (`import_microdata_post`) call `Editor_resource_model::move_resumable_upload` (`:244-318`), which uses `Resumable_upload::get_upload_path` (`temp_path.'/'.$upload_id`).
  - It reads `metadata.json` from that directory, uses its `filename` unsanitised for source and destination, checks the extension against the attacker-controlled `original_filename`, then `rename()`s and deletes the directory recursively.
  - Likely chain with H14: plant `metadata.json` and a payload in the caller's own `tmp/`, then post `upload_id=../../editor/<bucket>/<hash>/tmp/<dir>` to move a `.php` file into the web root.
  - Fix: require UUID format; store and check the uploader's user id; `basename` the metadata `filename`.

---

## Medium

### Writes allowed with only view (NADA M28)

- [x] **M1. Publish actions need only project `view`** [reported]
  - `Publish.php:140, 176, 420, 459, 493, 525` and the `nada_upload_*` endpoints, including `nada_resources_delete_all`. Also `Editor.php:1324` `publish_to_catalog_post`.
  - A view-only collaborator with their own catalog key can publish or wipe remote resources, bypassing the publish-request workflow. Connection scoping itself is correct.
  - Fix: require `edit` (or a `publish` privilege).

- [x] **M2. Project delete needs only `edit`** [reported]
  - `Editor.php:678` `delete_post`. For a main project this deletes all versions; creating a version needs `admin`.
  - Fix: require `admin`.

- [x] **M3. Publish requests can be approved with global project `view`, including your own** [reported]
  - `Publish_requests.php:323-327` (`{id}/resolve`), `:359-363` (`resolve_batch`), via `user_has_publish_queue_access` (`:482-492`). `catalog_curators` is used for notifications only.
  - Fix: require curator of that catalog or an admin privilege; block self-approval.

- [x] **M4. Attaching or detaching admin metadata templates needs only view** [reported]
  - `Admin_metadata.php:687-735` `attach_post`, `:745-793` `detach_post`: `template_manager:view` or admin-metadata `view`; no project check.
  - Fix: template `edit` plus project `edit`.

- [x] **M5. `populate_category_labels_get` modifies variables on a GET with `view`** [reported]
  - `Editor.php:1431`.
  - Fix: POST and `edit`.

### Missing project check

- [x] **M6. Admin metadata patch, read and history check the template but not the project** [confirmed for patch; reported for reads]
  - `Admin_metadata.php:384-419` `data_patch_post`, `:256-291` `data_get`, `:804` `edit_history_get` (template `view` only).
  - Fix: add project `edit` for patch, project `view` for reads.
  - **Done:** `data_patch_post` → project `edit`; `data_get` and `edit_history_get` → project `view` (all branches of `data_get`).

- [x] **M7. `Publish::files_get` has no check** [reported]
  - `Publish.php:676-688` (`GET api/publish/files/{sid}`); the ACL line is commented out. Lists any project's documentation files and resource metadata.

- [x] **M8. `generate_csv_job_status_get` can delete another project's data files** [confirmed]
  - `Data.php` `generate_csv_job_status_get`. No ACL, yet `_cleanup_if_not_stored($sid,$file_id)` deletes source and CSV files when `store_data=0`.
  - Fix: require `edit` on the sid (same as `generate_csv_queue_get`).
  - **Done:** project exists + `user_has_project_access($sid,'edit')` before job status / cleanup.

### Moving objects between projects

- [ ] **M9. Metadata import can move a data-file row into another project** [reported]
  - `ImportJsonMetadata.php:1220-1231` calls `Editor_datafile_model::update()`, which whitelists `sid` (`:17-19`, `:1261-1292`). Reached via `POST api/import_metadata/{sid}` and project-package import.
  - Fix: unset `sid` and `id` before `update()`.

- [ ] **M10. Geospatial characteristics can be moved to another project or feature** [reported]
  - `Geospatial_features.php:406-428` `update_characteristic_post`, `:1333-1351` `chars_put` (model allows `sid`, `feature_id`); `add_characteristic_post` `:351-370` takes `sid` from the body.
  - Fix: force `sid` and `feature_id` from the checked parent feature.

- [ ] **M11. Geospatial service is sent unconstrained server paths** [suspected]
  - `extract_layers_post` `:515-537` (no project check), `geospatial_analyze_post` `:635-680`, `metadata_queue_post` `:578-617`. Depends on what the FastAPI service does with the path.
  - Fix: resolve and require the path under the project folder.

### Registry locks

- [ ] **M12. Data structure imports overwrite locked or archived codelists** [reported]
  - `Data_structures.php:366-399` `import_json` with `overwrite` (`Data_structure_json_import.php:345-350`); `:496-540` `import_sdmx` with `overwrite_codelists=1` (`Sdmx_structure_xml_import.php:104-109`). Both call `delete_all_items_for_codelist()` without `is_content_mutable()`.
  - Fix: `require_content_mutable($cid)` before overwrite.

- [ ] **M13. A registry editor can lock a data structure that nothing can unlock** [reported]
  - `Data_structures.php:202-249` create/update accept `status` (`Data_structure_model::update_structure` `:652-662`). Codelists require registry admin for this; `update_structure_status` is never called.
  - Fix: require `is_registry_admin('data_structure')` for locked-status transitions.

### SSRF

- [ ] **M14. Codelist import by URL** [reported]
  - `Codelists.php:496-607` `import_sdmx` with `{"url":…}`. Follows redirects without re-checking, IPv6 literals pass, check-then-fetch allows DNS rebinding, and curl errors allow port scanning.
  - Fix: disable redirects or re-check each hop; pin the resolved IP with `CURLOPT_RESOLVE`; handle IPv6.

- [ ] **M15. Catalog connection URLs** [reported]
  - `Catalog_connections_model.php:144-161` doesn't restrict the host. Requests in `Editor_publish_model.php:1508-1525` (Guzzle follows redirects); raw error bodies come back (`get_study_info_from_nada` `:1211-1217`, `catalog_error_details_payload`).
  - Fix: block private and link-local addresses after resolution, disable redirects, stop returning raw bodies.

### Users and authentication

- [x] **M16. Any logged-in user can list every user's email** [confirmed]
  - `Users.php` / `Share.php` list + search + `user/{id}`; `project_owner_get` had no project ACL; `%` not escaped in LIKE.
  - Fix: omit email from discovery and collaborator list payloads; search still matches email (exact when query has `@`) but does not return it; min length 2 + limit 25; `project_owner_get` requires project `view`. Catalog admin search may still include email. SPA pickers/member UIs show name/username only.
  - **Done:** `Editor_owners_model` list/search/user_by_id/select_all; ACL member lists; `Editor_acl` collection permissions query; Share `project_owner_get` ACL; Vue share/filter/transfer/template/collection UIs.

- [x] **M17. API login skips lockout, captcha and admin OTP** [reported]
  - Removed `application/controllers/api/Auth.php` (`POST api/auth/login`, `POST api/auth/create_api_key`). No in-repo callers; API keys via profile `auth/generate_api_key` after web login.
  - **Open:** session-based API use still bypasses OTP (see M18).

- [ ] **M18. OTP not enforced on session-authenticated API calls** [suspected]
  - `MY_REST_Controller.php:91-103` `get_api_user_id` accepts any session `user_id` without the `verify_otp` flag.
  - Fix: check `verify_otp` for admins in `is_authenticated_or_die` / `is_admin_or_die`.

### Templates

- [ ] **M19. Template duplicate doesn't check access to the source** [reported]
  - `Templates.php:267-271`: only `template_manager:duplicate`. The copy's owner is the caller, so a private template's contents are exposed.
  - Fix: also require `user_has_template_access($uid,'view')`.

### Uploads

- [ ] **M20. Uploads aren't bound to the uploader** [reported]
  - `Uploads.php`: `chunk_post` (117), `status_get` (212), `download_get` (267), `index_delete` / `delete_delete` (309, 340), `cleanup_post` (351). Anyone with an `upload_id` can download, append to or delete it; `status_get` / `chunk_post` return the absolute path; any user can call `cleanup_post`. Also `Importproject.php:561`, `Indicator_dsd.php:1360`, `Data_structures.php:843-854` (`import_components_csv`, `upload_id` concatenated into the path). Ids are UUIDv4, so this needs a leaked id.
  - Fix: store `user_id` at init and check it; admin-only `cleanup_post`.

- [ ] **M21. Summary-stats job id isn't tied to the project** [suspected]
  - `Data.php:408` `summary_stats_queue_status_get`. An edit user on project A who knows B's job id can import B's dictionary and frequencies into A.
  - Fix: record job, sid and file id at enqueue time and verify them.

---

## Low

- [ ] **L1. Existence checks before the access check** [reported]: every `Validation.php` method (e.g. 41-48, 132-139, 317-324, 640-647; `get_sid` echoes `IDNO-NOT-FOUND: <idno>`); `Templates.php` delete/restore/purge/`uid_post` (386-404, 426-440, 463-477, 830-849); `uid_get` (791) has no check; `Admin_metadata.php:116` `templates_by_project_get` reveals `is_attached` / `has_data`; `Editor.php` create overwrite branch (326), `patch_post`; `Data.php` (958-967, 1014).
- [ ] **L2. Validation template override skips template access** [reported]: `Validation.php:393-397` (`{sid}/template`, `{sid}/template_extra_fields` with `template_uid`). Fix: `user_has_template_access($uid,'view')`.
- [ ] **L3. Server paths in responses** [reported]: `Schemas.php:226, 282, 358, 438, 532, 645, 700, 792-809`; `Resources::file_get` (`full_path`); `Files::index_post` (`uploaded_path`); `Data::generate_summary_stats_variable_post`; `upload_file` errors; `EDITOR_FOLDER_NOT_FOUND:`; Packager `generate_post` / `generate_zip_get`; geospatial `csv_download_get`.
- [ ] **L4. Schema files keep any extension in a web-accessible folder** [reported, admin-only]: `Schemas.php:1119` `sanitize_filename`; files go to `datafiles/editor/user-schemas/{uid}/` with no deny rule. JSON content like `{"a":"<?php …?>"}` passes. Fix: `.json` only, and deny web access to `datafiles/`.
- [ ] **L5. Template create accepts `template_type`** [reported]: `Templates.php:290-298`, `Editor_template_model::create_template` (850-880). An editor can create `core` / `generated` rows that can't be edited or purged. Fix: force `custom`.
- [ ] **L6. Codelist import can create locked or archived codelists** [reported]: `Codelists.php:1536`, `Codelists_model.php:2456`; `index_post` (336-341) restricts this to admins, import doesn't.
- [ ] **L7. Template UID rename onto a soft-deleted UID** [suspected]: `Templates.php:825`, `replace_uid` (1378) checks active conflicts only; duplicate `uid` rows could confuse owner and share checks.
- [ ] **L8. Job deduplication returns another user's job** [reported]: `Job_queue_model.php:108-115` hash ignores `user_id`; `Jobs.php:373-384` returns the full row.
- [ ] **L9. Arbitrary FastAPI job id** [suspected]: `Jobs.php:343-351` `metadata_assessment_result` via generic `index_post`; cancelling forwards to FastAPI. Geospatial job ids are also unbound (`job_status_get` 551-563, `analysis_status_post` 1624-1643, `metadata_import_get` 719-775, `csv_download_get` 1180-1240), and `job_id` goes straight into `/jobs/{id}`.
- [ ] **L10. Data file reordering hits other projects' rows** [reported]: `Datafiles.php:302` `sequence_post` updates by unscoped primary key. Fix: `data_file_by_pk_id($id,$sid)`.
- [ ] **L11. File-existence oracle across projects** [reported]: `Files.php:276` `exists_post`, `doc_type` not whitelisted.
- [ ] **L12. `file_type` folder name is arbitrary** [reported]: `Files.php:104`; can't escape the project folder. Whitelist it.
- [ ] **L13. Generation endpoints write files with `view`** [reported]: `Editor.php` `generate_json_get` (1049), `generate_ddi_get` (1106), `generate_pdf_get` (1207, also any `template_uid`); `Resources.php` `write_json_get` (33), `write_rdf_get` (63); Packager `generate_post` / `generate_zip_get`.
- [ ] **L14. Collection edit can detach any project** [reported]: `Collections.php:368-402` `remove_projects_post`, no project-level check; removes other users' inherited access.
- [ ] **L15. Geospatial `update_post` touches an arbitrary project** [reported]: `Geospatial_features.php:219` calls `set_project_options($options['sid'], …)` with the body's `sid`.
- [ ] **L16. Unbounded inputs** [reported]: `Analytics.php:42` `track` (unlimited events, arbitrary `session_id`); `Dashboard.php:64-65` `activity` `limit`; `Jobs.php` `priority` / `max_attempts`.
- [ ] **L17. Personal catalog URL change sends other users' keys to the new host** [reported, edge case]: when a catalog that was official is made personal and its URL changed.
- [ ] **L18. Registry structures readable through Indicator DSD binding** [suspected]: `Indicator_dsd` `bind_global_post`, `binding_get` don't call `registry_can('data_structure','browse')`.
- [ ] **L19. Sdmx template endpoints have no template check** [reported]: `template_msd_get`, `template_to_array_get`. Matches `Templates` reads, may be intended.
- [ ] **L20. Template reads ignore per-template ACL** [by design?]: `Templates.php:45-236, 664, 750, 879` check only global `template_manager:view`; `is_private` is ignored and `share_get` lists collaborators. The ACL config describes the role as "Global access to all templates".

---

## Not security, noted

- `Editor_acl::user_has_shared_project_access` throws when a share row exists with too little permission, so collection access is never tried (over-denial).
- `user_has_project_access($sid,'delete')` (geospatial delete) always fails for shared and collection users; `delete` is never granted in those ACLs.
- `Variable_groups::variable_create_post` calls models that aren't loaded.

## Reviewed and looked correct

- **Editor:** reads, `update_post`, `patch_post`, `template_post` (admin), `duplicate_post`, imports (scoped to the checked sid; the file's idno doesn't redirect), `transfer_ownership_post` (admin), `refresh_metadata_post`; `?version=` lookups are scoped by `pid`.
- **Resources, Variables, Variable_groups:** every endpoint checks access and models filter by sid.
- **Files:** `index_get`, `size_get`, `tree_get`, `download_get` and `index_delete` (realpath containment), `delete_resource_file_post`, `unzip_resource_post`.
- **Datafiles:** gets, `replace_metadata_post`, `batch_export_zip_post`, `download_tmp_file_get`, insert path.
- **Collections:** `single_get`, `delete` (admin), `add_projects_post` (edit on every collection, admin on every project), `template_post`, `user_acl_*`, `index_post` / `copy` / `move` / `tree_refresh` (global admin); listings filtered per user.
- **Share:** `list_get` (view), `index_post` / `index_delete` (admin).
- **Catalog_connections:** scoped by `user_can_see_catalog` / `user_can_edit_identity`; `api_key` never returned.
- **Importproject:** never overwrites an existing IDNO.
- **Packager, Croissant, Sdmx, Indicator_dsd:** project `view`/`edit` on `{sid}`.
- **Jobs:** list, status, cancel, retry scoped to owner; hold/release/delete admin-only; convenience endpoints hard-set `user_id`.
- **Configurations, Audit_logs:** constructor `is_admin_or_die()` (runs for every method). **Dashboard, Analytics:** `dashboard:view` / `dashboard:edit`.
- **Notifications, Translations, Languages, Tags:** scoped correctly.
- **Schemas:** writes admin-only, core schemas protected, no traversal.
- **Codelists, Data_structures:** browse/edit/import/delete used consistently; lock checks on normal edit paths.
