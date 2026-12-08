-- database/schema.sql
-- Faculty Subject Room Scheduling System (SQLite)
-- This is a copy of the schema that api/db.php creates automatically.
-- Use it to read the structure or to build the database by hand in DB Browser for SQLite.
-- NOTE: the admin account (admin@faculty.local) is NOT in this file, because its
-- password must be hashed by PHP. api/db.php creates it on the first run.

PRAGMA foreign_keys = ON;

-- Logins: one admin, plus faculty members who sign up on register.html.
CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name     TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL DEFAULT 'admin' CHECK (role IN ('admin','faculty')),
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Faculty members. Added by the admin, or automatically when a faculty member signs up.
-- user_id links a faculty member to their login (empty when they have no account).
CREATE TABLE IF NOT EXISTS faculty (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name  TEXT NOT NULL,
    email      TEXT,
    department TEXT,
    user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_faculty_user ON faculty(user_id);

CREATE TABLE IF NOT EXISTS subjects (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_code TEXT NOT NULL UNIQUE,
    subject_name TEXT NOT NULL,
    units        INTEGER DEFAULT 3
);

CREATE TABLE IF NOT EXISTS rooms (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    room_name TEXT NOT NULL UNIQUE,
    building  TEXT,
    capacity  INTEGER,
    room_type TEXT DEFAULT 'Lecture'
);

CREATE TABLE IF NOT EXISTS sections (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    section_name TEXT NOT NULL UNIQUE,
    year_level   TEXT,
    program      TEXT
);

-- The real schedule (created by the admin)
CREATE TABLE IF NOT EXISTS schedules (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    faculty_id  INTEGER NOT NULL REFERENCES faculty(id)  ON DELETE CASCADE,
    subject_id  INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
    room_id     INTEGER NOT NULL REFERENCES rooms(id)    ON DELETE CASCADE,
    section_id  INTEGER NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
    day_of_week TEXT NOT NULL CHECK (day_of_week IN ('Mon','Tue','Wed','Thu','Fri','Sat','Sun')),
    start_time  TEXT NOT NULL,   -- 'HH:MM' 24-hour
    end_time    TEXT NOT NULL,
    semester    TEXT,
    school_year TEXT,
    created_by  INTEGER REFERENCES users(id),
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    CHECK (start_time < end_time)
);
CREATE INDEX IF NOT EXISTS idx_sched_room ON schedules(room_id, day_of_week);
CREATE INDEX IF NOT EXISTS idx_sched_fac  ON schedules(faculty_id, day_of_week);

-- Schedule requests sent by faculty, reviewed by the admin. Approving one creates a schedule.
CREATE TABLE IF NOT EXISTS requests (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    faculty_id  INTEGER NOT NULL REFERENCES faculty(id)  ON DELETE CASCADE,
    subject_id  INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    room_id     INTEGER REFERENCES rooms(id) ON DELETE SET NULL,
    section_id  INTEGER REFERENCES sections(id) ON DELETE SET NULL,
    day_of_week TEXT NOT NULL CHECK (day_of_week IN ('Mon','Tue','Wed','Thu','Fri','Sat','Sun')),
    start_time  TEXT NOT NULL,
    end_time    TEXT NOT NULL,
    notes       TEXT,
    status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
    ip          TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    CHECK (start_time < end_time)
);

-- Failed login tracking (5 tries per 15 minutes)
CREATE TABLE IF NOT EXISTS login_attempts (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    email        TEXT NOT NULL,
    ip           TEXT,
    attempted_at TEXT NOT NULL DEFAULT (datetime('now'))
);

PRAGMA user_version = 2;