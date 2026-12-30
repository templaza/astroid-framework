CREATE TABLE IF NOT EXISTS `#__astroid_layouts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` int unsigned NOT NULL DEFAULT 0,
  `uuid` char(36) NOT NULL,
  `type` varchar(20) NOT NULL,
  `template` varchar(100) NOT NULL DEFAULT '',
  `name` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT '',
  `description` text,
  `thumbnail` varchar(255) NOT NULL DEFAULT '',
  `data` mediumtext NOT NULL,
  `schema_version` smallint NOT NULL DEFAULT 1,
  `hash` char(32) NOT NULL DEFAULT '',
  `state` tinyint NOT NULL DEFAULT 1,
  `access` int unsigned NOT NULL DEFAULT 1,
  `language` char(7) NOT NULL DEFAULT '*',
  `params` text,
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_key` (`type`, `template`, `name`),
  UNIQUE KEY `idx_uuid` (`uuid`),
  KEY `idx_state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__astroid_content_data` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `context` varchar(50) NOT NULL,
  `item_id` int unsigned NOT NULL,
  `template` varchar(100) NOT NULL DEFAULT '',
  `element_id` varchar(64) NOT NULL,
  `data` mediumtext NOT NULL,
  `modified` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_key` (`context`, `item_id`, `template`, `element_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__astroid_assignments` (
  `layout_id` int unsigned NOT NULL,
  `context` varchar(20) NOT NULL,
  `context_id` int unsigned NOT NULL,
  PRIMARY KEY (`layout_id`, `context`, `context_id`),
  KEY `idx_context` (`context`, `context_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__astroid_drafts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL,
  `template` varchar(100) NOT NULL DEFAULT '',
  `name` varchar(191) NOT NULL,
  `data` mediumtext NOT NULL,
  `base_hash` char(32) NOT NULL DEFAULT '',
  `checked_out` int unsigned DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `checked_out_session` varchar(64) NOT NULL DEFAULT '',
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_key` (`type`, `template`, `name`),
  KEY `idx_checked_out` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__astroid_ai_usage` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `task` varchar(20) NOT NULL DEFAULT '',
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_created` (`user_id`, `created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
