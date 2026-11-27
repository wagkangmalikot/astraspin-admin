CREATE TABLE staff (
  id            INTEGER PRIMARY KEY,
  name          TEXT NOT NULL,
  email         TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  role          TEXT NOT NULL CHECK (role IN ('admin', 'support', 'viewer')),
  active        INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT NOT NULL
);

CREATE TABLE players (
  id            INTEGER PRIMARY KEY,
  username      TEXT NOT NULL,
  full_name     TEXT NOT NULL,
  email         TEXT NOT NULL,
  region        TEXT NOT NULL,
  vip_level     INTEGER NOT NULL DEFAULT 0,
  status        TEXT NOT NULL CHECK (status IN ('active', 'suspended', 'self_excluded')),
  kyc_status    TEXT NOT NULL CHECK (kyc_status IN ('verified', 'pending', 'rejected')),
  balance       REAL NOT NULL DEFAULT 0,
  bonus         REAL NOT NULL DEFAULT 0,
  registered_at TEXT NOT NULL,
  last_login_at TEXT NOT NULL
);

CREATE TABLE transactions (
  id         INTEGER PRIMARY KEY,
  player_id  INTEGER NOT NULL REFERENCES players(id),
  type       TEXT NOT NULL CHECK (type IN ('deposit', 'withdrawal', 'bet', 'win', 'bonus', 'adjustment')),
  amount     REAL NOT NULL,
  method     TEXT,
  game       TEXT,
  status     TEXT NOT NULL CHECK (status IN ('completed', 'pending', 'failed', 'rejected')),
  note       TEXT,
  created_at TEXT NOT NULL
);
CREATE INDEX idx_tx_player ON transactions(player_id);
CREATE INDEX idx_tx_created ON transactions(created_at);

CREATE TABLE games (
  id       INTEGER PRIMARY KEY,
  slug     TEXT NOT NULL UNIQUE,
  name     TEXT NOT NULL,
  provider TEXT NOT NULL,
  category TEXT NOT NULL,
  rtp      REAL NOT NULL,
  enabled  INTEGER NOT NULL DEFAULT 1,
  featured INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE promos (
  id          INTEGER PRIMARY KEY,
  code        TEXT NOT NULL UNIQUE,
  name        TEXT NOT NULL,
  type        TEXT NOT NULL CHECK (type IN ('percent', 'fixed')),
  value       REAL NOT NULL,
  max_bonus   REAL NOT NULL,
  min_deposit REAL NOT NULL DEFAULT 0,
  uses        INTEGER NOT NULL DEFAULT 0,
  max_uses    INTEGER,
  starts_at   TEXT NOT NULL,
  ends_at     TEXT NOT NULL,
  active      INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL
);

-- Every change a staff member makes is recorded here.
CREATE TABLE audit_log (
  id          INTEGER PRIMARY KEY,
  staff_id    INTEGER NOT NULL REFERENCES staff(id),
  action      TEXT NOT NULL,
  target_type TEXT NOT NULL,
  target_id   INTEGER,
  details     TEXT NOT NULL,
  created_at  TEXT NOT NULL
);
CREATE INDEX idx_audit_target ON audit_log(target_type, target_id);
