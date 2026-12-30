CREATE TABLE IF NOT EXISTS "#__astroid_layouts" (
  "id" serial NOT NULL,
  "asset_id" integer NOT NULL DEFAULT 0,
  "uuid" char(36) NOT NULL,
  "type" varchar(20) NOT NULL,
  "template" varchar(100) NOT NULL DEFAULT '',
  "name" varchar(191) NOT NULL,
  "title" varchar(255) NOT NULL DEFAULT '',
  "description" text,
  "thumbnail" varchar(255) NOT NULL DEFAULT '',
  "data" text NOT NULL,
  "schema_version" smallint NOT NULL DEFAULT 1,
  "hash" char(32) NOT NULL DEFAULT '',
  "state" smallint NOT NULL DEFAULT 1,
  "access" integer NOT NULL DEFAULT 1,
  "language" char(7) NOT NULL DEFAULT '*',
  "params" text,
  "checked_out" integer DEFAULT NULL,
  "checked_out_time" timestamp without time zone DEFAULT NULL,
  "created" timestamp without time zone NOT NULL,
  "created_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__astroid_layouts_idx_key" UNIQUE ("type", "template", "name"),
  CONSTRAINT "#__astroid_layouts_idx_uuid" UNIQUE ("uuid")
);
CREATE INDEX IF NOT EXISTS "#__astroid_layouts_idx_state" ON "#__astroid_layouts" ("state");

CREATE TABLE IF NOT EXISTS "#__astroid_content_data" (
  "id" serial NOT NULL,
  "context" varchar(50) NOT NULL,
  "item_id" integer NOT NULL,
  "template" varchar(100) NOT NULL DEFAULT '',
  "element_id" varchar(64) NOT NULL,
  "data" text NOT NULL,
  "modified" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__astroid_content_data_idx_key" UNIQUE ("context", "item_id", "template", "element_id")
);

CREATE TABLE IF NOT EXISTS "#__astroid_assignments" (
  "layout_id" integer NOT NULL,
  "context" varchar(20) NOT NULL,
  "context_id" integer NOT NULL,
  PRIMARY KEY ("layout_id", "context", "context_id")
);
CREATE INDEX IF NOT EXISTS "#__astroid_assignments_idx_context" ON "#__astroid_assignments" ("context", "context_id");

CREATE TABLE IF NOT EXISTS "#__astroid_drafts" (
  "id" serial NOT NULL,
  "type" varchar(20) NOT NULL,
  "template" varchar(100) NOT NULL DEFAULT '',
  "name" varchar(191) NOT NULL,
  "data" text NOT NULL,
  "base_hash" char(32) NOT NULL DEFAULT '',
  "checked_out" integer DEFAULT NULL,
  "checked_out_time" timestamp without time zone DEFAULT NULL,
  "checked_out_session" varchar(64) NOT NULL DEFAULT '',
  "modified" timestamp without time zone NOT NULL,
  "modified_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__astroid_drafts_idx_key" UNIQUE ("type", "template", "name")
);
CREATE INDEX IF NOT EXISTS "#__astroid_drafts_idx_checked_out" ON "#__astroid_drafts" ("checked_out");

CREATE TABLE IF NOT EXISTS "#__astroid_ai_usage" (
  "id" serial NOT NULL,
  "user_id" integer NOT NULL DEFAULT 0,
  "task" varchar(20) NOT NULL DEFAULT '',
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__astroid_ai_usage_idx_user_created" ON "#__astroid_ai_usage" ("user_id", "created");
