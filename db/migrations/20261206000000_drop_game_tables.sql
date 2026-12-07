-- migrate:up
-- the games moved to raneomik/frankenette-games
DROP INDEX IF EXISTS game_events_room;
DROP TABLE IF EXISTS game_events;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS room_players;
DROP TABLE IF EXISTS game_records;

-- migrate:down
CREATE TABLE game_records (id INTEGER PRIMARY KEY, room TEXT NOT NULL, userId TEXT NOT NULL, username TEXT NOT NULL DEFAULT '', move TEXT NOT NULL, round INTEGER NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE room_players (room TEXT NOT NULL, userId TEXT NOT NULL, username TEXT NOT NULL, joinedAt INTEGER NOT NULL, pageId TEXT, PRIMARY KEY (room, userId));
CREATE TABLE rooms (id TEXT PRIMARY KEY, game TEXT NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE game_events (id INTEGER PRIMARY KEY, room TEXT NOT NULL, matchNumber INTEGER NOT NULL DEFAULT 1, userId TEXT, type TEXT NOT NULL, payload TEXT NOT NULL DEFAULT '{}', createdAt INTEGER NOT NULL);
CREATE INDEX game_events_room ON game_events (room, id);
