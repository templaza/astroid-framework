-- Working copies of layouts that are being edited, with the check-out lock.
CREATE TABLE IF NOT EXISTS "#__astroid_drafts" (
  "id" serial NOT NULL,
  "type" varchar(20) NOT NULL,
  "template" varchar(100) NOT NULL DEFAULT '',
  "name" varchar(191) NOT NULL,
  "data" text NOT NULL,
  "base_hash" char(32) NOT NULL DEFAULT '',
  "checked_out" integer DEFAULT NULL,
  "checked_out_time" timestamp without time zone DEFAULT NULL,
  "modified" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__astroid_drafts_idx_key" UNIQUE ("type", "template", "name")
);
CREATE INDEX IF NOT EXISTS "#__astroid_drafts_idx_checked_out" ON "#__astroid_drafts" ("checked_out");
