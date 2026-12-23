-- Missing-value declarations per variable (docs/variable-subsystem/missing-values-model.md).
-- One owner for "what is missing": discrete codes, numeric ranges, Stata extended missings.
-- Category missing flags, var_invalrng and frequency flags are derived from this table.
-- Data moves here from editor_variables.missing_codes and variable_categories.is_missing in
-- the project upgrade step 2 -> 3 (php index.php cli/migrate_variables/all).

CREATE TABLE IF NOT EXISTS `variable_missing` (
  `id`            INT          NOT NULL AUTO_INCREMENT,
  `variable_uid`  INT          NOT NULL,
  `sid`           INT          NOT NULL,
  `kind`          ENUM('value','range','extended') NOT NULL,
  `value`         VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
  `range_min`     DOUBLE       NULL,
  `range_max`     DOUBLE       NULL,
  `sort_order`    INT          NOT NULL DEFAULT 0,
  `created`       INT          NULL,
  `changed`       INT          NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_missing_value` (`variable_uid`, `kind`, `value`),
  KEY `idx_missing_sid` (`sid`),
  CONSTRAINT `fk_missing_variable` FOREIGN KEY (`variable_uid`)
    REFERENCES `editor_variables` (`uid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
