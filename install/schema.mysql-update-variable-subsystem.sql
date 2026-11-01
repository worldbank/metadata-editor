-- Metadata Editor: variable subsystem tables (slice 1)
--
-- Additive columns + new tables. Nothing in the app reads these yet.
-- See docs/variable-subsystem/plan.md §3.
--
-- Preferred: php index.php cli/migrate latest
--   Run migration 20260915120000_variable_subsystem_tables
--
-- Manual: mysql ... < install/schema.mysql-update-variable-subsystem.sql
-- Duplicate column/key/table errors are safe to ignore if re-running.

-- ---------------------------------------------------------------------------
-- editor_data_files: bump only when CSV/source bytes change
-- ---------------------------------------------------------------------------

ALTER TABLE `editor_data_files`
  ADD COLUMN `data_changed` INT NULL AFTER `changed`;

-- ---------------------------------------------------------------------------
-- editor_variables: typed columns, show_*, doc bag, audit
-- ---------------------------------------------------------------------------

ALTER TABLE `editor_variables` ADD COLUMN `var_dcml` TINYINT NULL;
ALTER TABLE `editor_variables` ADD COLUMN `missing_codes` JSON NULL;
ALTER TABLE `editor_variables` ADD COLUMN `show_wgt` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_freq` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_missing` TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE `editor_variables` ADD COLUMN `show_vald` TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE `editor_variables` ADD COLUMN `show_invd` TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE `editor_variables` ADD COLUMN `show_min` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_max` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_mean` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_mean_wgt` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_stdev` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `show_stdev_wgt` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `editor_variables` ADD COLUMN `doc` JSON NULL;
ALTER TABLE `editor_variables` ADD COLUMN `created` INT NULL;
ALTER TABLE `editor_variables` ADD COLUMN `created_by` INT NULL;
ALTER TABLE `editor_variables` ADD COLUMN `changed` INT NULL;
ALTER TABLE `editor_variables` ADD COLUMN `changed_by` INT NULL;

ALTER TABLE `editor_variables` MODIFY COLUMN `name` VARCHAR(255) DEFAULT '';
ALTER TABLE `editor_variables` MODIFY COLUMN `labl` VARCHAR(300) DEFAULT '';

ALTER TABLE `editor_variables` ADD KEY `idx_var_file_order` (`fid`, `sort_order`, `uid`);
ALTER TABLE `editor_variables` ADD KEY `idx_var_labl` (`sid`, `labl`(64));

-- ---------------------------------------------------------------------------
-- New tables (no editor_ prefix). FKs → editor_variables.uid
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `variable_stats` (
  `variable_uid`         INT          NOT NULL,
  `sid`                  INT          NOT NULL,
  `sum_stats`            JSON         NULL,
  `min_value`            VARCHAR(100) NULL,
  `max_value`            VARCHAR(100) NULL,
  `distinct_value_count` BIGINT       NULL,
  `labelled_value_count` BIGINT       NULL,
  `sysmiss_count`        BIGINT       NULL,
  `frequencies_skipped_reason` VARCHAR(40) NULL,
  `source`               ENUM('computed','imported') NOT NULL DEFAULT 'computed',
  `computed_weight_uid`  INT          NULL,
  `is_stale`             TINYINT(1)   NOT NULL DEFAULT 0,
  `created`              INT          NULL,
  `changed`              INT          NULL,
  PRIMARY KEY (`variable_uid`),
  KEY `idx_stats_stale` (`sid`, `is_stale`),
  CONSTRAINT `fk_stats_variable` FOREIGN KEY (`variable_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE CASCADE,
  CONSTRAINT `fk_stats_weight` FOREIGN KEY (`computed_weight_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `variable_categories` (
  `id`            BIGINT       NOT NULL AUTO_INCREMENT,
  `variable_uid`  INT          NOT NULL,
  `sid`           INT          NOT NULL,
  `value`         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `labl`          VARCHAR(300) NULL,
  `txt`           TEXT         NULL,
  `is_missing`    TINYINT(1)   NOT NULL DEFAULT 0,
  `sort_order`    INT          NOT NULL DEFAULT 0,
  `created`       INT          NULL,
  `created_by`    INT          NULL,
  `changed`       INT          NULL,
  `changed_by`    INT          NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cat_value` (`variable_uid`, `value`),
  KEY `idx_cat_order` (`variable_uid`, `sort_order`, `id`),
  KEY `idx_cat_labl` (`variable_uid`, `labl`(64)),
  CONSTRAINT `fk_cat_variable` FOREIGN KEY (`variable_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `variable_categories_source` (
  `variable_uid`  INT          NOT NULL,
  `sid`           INT          NOT NULL,
  `value`         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `labl`          VARCHAR(300) NULL,
  PRIMARY KEY (`variable_uid`, `value`),
  CONSTRAINT `fk_catsrc_variable` FOREIGN KEY (`variable_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `variable_frequencies` (
  `variable_uid`  INT          NOT NULL,
  `sid`           INT          NOT NULL,
  `value`         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `freq`          BIGINT       NOT NULL,
  `freq_wgtd`     DOUBLE       NULL,
  PRIMARY KEY (`variable_uid`, `value`),
  KEY `idx_freq_top` (`variable_uid`, `freq`),
  CONSTRAINT `fk_freq_variable` FOREIGN KEY (`variable_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
