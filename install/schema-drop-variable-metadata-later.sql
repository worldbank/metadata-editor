-- Future cut: drop leftover blob columns AFTER
-- 1) `php index.php cli/migrate_variables/pending` reports 0 (every project at data_version >= 2)
-- 2) no code path reads editor_variables.metadata or user_missings
--
-- Do NOT run this as part of the table cutover / slice 0–9 migrator.
-- Slice 10 stops writing metadata for migrated projects; physical DROP is later.

-- ALTER TABLE editor_variables DROP COLUMN metadata;
-- ALTER TABLE editor_variables DROP COLUMN user_missings;
