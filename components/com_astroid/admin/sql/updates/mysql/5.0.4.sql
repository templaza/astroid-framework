-- Which opened front-end builder holds the lock of a layout.
ALTER TABLE `#__astroid_drafts` ADD COLUMN `checked_out_session` varchar(64) NOT NULL DEFAULT '' AFTER `checked_out_time`;
