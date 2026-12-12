-- migrate:up
-- Symfony Messenger Doctrine transport (config/common.neon, messenger: transport: async), auto_setup off: created here.
-- DDL as DBAL generates it for SQLite (Connection::setup())
CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL);
CREATE INDEX messenger_messages_queue ON messenger_messages (queue_name, available_at, delivered_at, id);

-- migrate:down
DROP TABLE messenger_messages;
