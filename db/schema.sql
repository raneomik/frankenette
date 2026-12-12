CREATE TABLE IF NOT EXISTS "schema_migrations" (version varchar(128) primary key);
CREATE TABLE push_subscriptions (endpoint TEXT NOT NULL, topic TEXT NOT NULL, p256dh TEXT NOT NULL, auth TEXT NOT NULL, createdAt INTEGER NOT NULL, locale varchar(64) NOT NULL DEFAULT 'en', PRIMARY KEY (endpoint, topic));
CREATE INDEX push_subscriptions_topic ON push_subscriptions (topic);
CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL);
CREATE INDEX messenger_messages_queue ON messenger_messages (queue_name, available_at, delivered_at, id);
-- Dbmate schema migrations
INSERT INTO "schema_migrations" (version) VALUES
  ('20261105000000'),
  ('20261108000000'),
  ('20261111180204'),
  ('20261201000000'),
  ('20261206000000'),
  ('20261211000000');
