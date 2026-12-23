-- Metadata Editor: links between data files (microdata projects)
--
-- One row per column pair. Rows that share sid + relationship_id form one link,
-- e.g. person (F1) hhid -> household (F4) hhid. A composite link has one row per
-- pair, ordered by sort_order; cardinality and notes repeat on every row of a link.
-- Variables are referenced by vid (unique per project), so links survive project
-- copies without remapping. Deleting a variable or data file removes the links
-- that use it (application code, no foreign key on vid).
--
-- Preferred: Admin > Database Migrations
--   Run migration 20261221000001_data_relationships_table
--
-- Manual: mysql ... < install/schema.mysql-update-data-relationships.sql

CREATE TABLE IF NOT EXISTS `editor_data_relationships` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sid` int NOT NULL,
  `relationship_id` varchar(45) NOT NULL COMMENT 'Groups the column pairs of one link, e.g. R1; unique within the project',
  `sort_order` int NOT NULL DEFAULT 1 COMMENT 'Pair position in a composite link (1, 2, 3)',
  `from_file_id` varchar(100) NOT NULL COMMENT 'Referencing (child) file, e.g. F1',
  `from_vid` varchar(45) NOT NULL COMMENT 'Variable in from_file_id',
  `to_file_id` varchar(100) NOT NULL COMMENT 'Referenced (parent) file, e.g. F4',
  `to_vid` varchar(45) NOT NULL COMMENT 'Variable in to_file_id',
  `cardinality` varchar(20) NOT NULL DEFAULT 'many_to_one' COMMENT 'one_to_one|many_to_one|one_to_many; same on every row of a link',
  `notes` text COMMENT 'Optional; same on every row of a link',
  `created` int DEFAULT NULL,
  `changed` int DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `changed_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edr_pair` (`sid`,`relationship_id`,`from_vid`,`to_vid`),
  UNIQUE KEY `uq_edr_order` (`sid`,`relationship_id`,`sort_order`),
  KEY `idx_edr_from_vid` (`sid`,`from_vid`),
  KEY `idx_edr_to_vid` (`sid`,`to_vid`),
  KEY `idx_edr_from_file` (`sid`,`from_file_id`),
  KEY `idx_edr_to_file` (`sid`,`to_file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
