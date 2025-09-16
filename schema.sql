-- SQLite schema for Nexus Chat
PRAGMA journal_mode = WAL;

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT UNIQUE NOT NULL,
  password TEXT NOT NULL, -- CAMPO ADICIONADO
  avatar TEXT,
  last_seen INTEGER
);

CREATE TABLE IF NOT EXISTS channels (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  is_dm INTEGER DEFAULT 0,
  participants TEXT -- Armazena IDs de usuários para DMs (ex: "1,2")
);

CREATE TABLE IF NOT EXISTS messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  channel_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  content TEXT,
  attachment TEXT, -- Caminho para o arquivo de anexo
  created_at INTEGER,
  updated_at INTEGER
);

CREATE TABLE IF NOT EXISTS reactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  emoji TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS pins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  channel_id INTEGER NOT NULL,
  message_id INTEGER NOT NULL,
  UNIQUE(channel_id, message_id)
);

-- Adiciona o canal #geral se ele não existir
INSERT OR IGNORE INTO channels (id, name, is_dm) VALUES (1, 'geral', 0);