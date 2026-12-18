-- Who changed the working copy of a layout last.
ALTER TABLE "#__astroid_drafts" ADD COLUMN IF NOT EXISTS "modified_by" integer NOT NULL DEFAULT 0;
