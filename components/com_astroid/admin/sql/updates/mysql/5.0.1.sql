-- Working copies of layouts that are being edited, with the check-out lock.
CREATE TABLE IF NOT EXISTS `#__astroid_drafts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL,
  `template` varchar(100) NOT NULL DEFAULT '',
  `name` varchar(191) NOT NULL,
  `data` mediumtext NOT NULL,
  `base_hash` char(32) NOT NULL DEFAULT '',
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_key` (`type`, `template`, `name`),
  KEY `idx_checked_out` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
