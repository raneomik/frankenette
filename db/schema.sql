CREATE TABLE IF NOT EXISTS "schema_migrations" (version varchar(128) primary key);
CREATE TABLE push_subscriptions (endpoint TEXT NOT NULL, topic TEXT NOT NULL, p256dh TEXT NOT NULL, auth TEXT NOT NULL, createdAt INTEGER NOT NULL, locale varchar(64) NOT NULL DEFAULT 'en', PRIMARY KEY (endpoint, topic));
CREATE INDEX push_subscriptions_topic ON push_subscriptions (topic);
-- Dbmate schema migrations
INSERT INTO "schema_migrations" (version) VALUES
  ('20261105000000'),
  ('20261108000000'),
  ('20261111180204'),
  ('20261201000000'),
  ('20261206000000');
