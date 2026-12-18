-- Who changed the working copy of a layout last.
ALTER TABLE `#__astroid_drafts` ADD COLUMN `modified_by` int unsigned NOT NULL DEFAULT 0 AFTER `modified`;
