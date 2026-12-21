-- The requests to the AI provider, counted for the limit of requests an hour.
CREATE TABLE IF NOT EXISTS "#__astroid_ai_usage" (
  "id" serial NOT NULL,
  "user_id" integer NOT NULL DEFAULT 0,
  "task" varchar(20) NOT NULL DEFAULT '',
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__astroid_ai_usage_idx_user_created" ON "#__astroid_ai_usage" ("user_id", "created");
