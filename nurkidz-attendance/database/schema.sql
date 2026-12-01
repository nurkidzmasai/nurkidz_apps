-- ============================================================
-- NURKIDZ ATTENDANCE DATABASE (SQLite)
-- The website creates these tables automatically on first run.
-- All dates and times are saved in Malaysia time.
-- ============================================================

-- Branches shown on the maps
CREATE TABLE IF NOT EXISTS branches (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  address TEXT NOT NULL,
  map_query TEXT NOT NULL,              -- text or "lat,lng" used to place the map pin
  phone TEXT NOT NULL DEFAULT ''
);

-- Work schedules: HQ, Nurkidz, Nurkidz 2
CREATE TABLE IF NOT EXISTS schedules (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  start_time TEXT NOT NULL,             -- HH:MM
  end_time TEXT NOT NULL,
  break_minutes INTEGER NOT NULL DEFAULT 60,
  work_days TEXT NOT NULL DEFAULT '1,2,3,4,5'  -- 0=Sunday ... 6=Saturday
);

-- Members and their login details (passwords are hashed, never plain text)
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  staff_code TEXT NOT NULL DEFAULT '',
  full_name TEXT NOT NULL,
  username TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL CHECK (role IN ('admin','staff','user')),
  active INTEGER NOT NULL DEFAULT 1,
  email TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  ic_no TEXT NOT NULL DEFAULT '',
  position TEXT NOT NULL DEFAULT '',
  join_date TEXT NOT NULL DEFAULT '',
  branch_id INTEGER REFERENCES branches(id) ON DELETE SET NULL,
  schedule_id INTEGER REFERENCES schedules(id) ON DELETE SET NULL,
  basic_salary REAL NOT NULL DEFAULT 0,
  emergency_name TEXT NOT NULL DEFAULT '',
  emergency_phone TEXT NOT NULL DEFAULT '',
  is_supervisor INTEGER NOT NULL DEFAULT 0,   -- 1 = can approve leave of their team and record exit permission forms
  is_hr INTEGER NOT NULL DEFAULT 0,           -- 1 = gives the HR approval on leave requests
  supervisor_id INTEGER REFERENCES users(id) ON DELETE SET NULL,  -- this person's own supervisor
  must_change_password INTEGER NOT NULL DEFAULT 0,
  session_version INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL
);

-- Activities and projects chosen when clocking in
CREATE TABLE IF NOT EXISTS activities (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS projects (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT ''
);

-- Every clock in, break and clock out
CREATE TABLE IF NOT EXISTS time_entries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  type TEXT NOT NULL CHECK (type IN ('in','break_start','break_end','out')),
  at TEXT NOT NULL,                     -- YYYY-MM-DD HH:MM:SS
  activity_id INTEGER REFERENCES activities(id) ON DELETE SET NULL,
  project_id INTEGER REFERENCES projects(id) ON DELETE SET NULL,
  added_by INTEGER REFERENCES users(id) ON DELETE SET NULL  -- filled only for admin corrections
);
CREATE INDEX IF NOT EXISTS idx_entries_user_at ON time_entries(user_id, at);

-- Leave types and requests
CREATE TABLE IF NOT EXISTS leave_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  days_per_year REAL NOT NULL DEFAULT 0,
  limited INTEGER NOT NULL DEFAULT 1,          -- 0 = no balance limit
  paid INTEGER NOT NULL DEFAULT 1,
  calendar_days INTEGER NOT NULL DEFAULT 0     -- 1 = count weekends and holidays too
);
CREATE TABLE IF NOT EXISTS leave_entitlements ( -- personal allowance that replaces the default
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  leave_type_id INTEGER NOT NULL REFERENCES leave_types(id) ON DELETE CASCADE,
  days REAL NOT NULL,
  PRIMARY KEY (user_id, leave_type_id)
);
CREATE TABLE IF NOT EXISTS leave_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  leave_type_id INTEGER NOT NULL REFERENCES leave_types(id),
  start_date TEXT NOT NULL,
  end_date TEXT NOT NULL,
  half_day INTEGER NOT NULL DEFAULT 0,
  days REAL NOT NULL,
  reason TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  decided_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  -- Two approvals are needed: supervisor and HR. "status" above becomes approved only when BOTH are approved,
  -- and rejected as soon as one of them rejects.
  sup_status TEXT NOT NULL DEFAULT 'pending',
  sup_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  sup_at TEXT,
  sup_note TEXT NOT NULL DEFAULT '',
  hr_status TEXT NOT NULL DEFAULT 'pending',
  hr_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  hr_at TEXT,
  hr_note TEXT NOT NULL DEFAULT ''
);

-- Exit permission (staff leaving work during working hours).
-- The supervisor signs the form first, then it is recorded here and admin gives the final approval.
CREATE TABLE IF NOT EXISTS exit_permissions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  exit_date TEXT NOT NULL,
  start_time TEXT NOT NULL,             -- HH:MM
  end_time TEXT NOT NULL,
  purpose TEXT NOT NULL,
  has_doctor_note INTEGER NOT NULL DEFAULT 0,
  supervisor_name TEXT NOT NULL DEFAULT '',   -- supervisor who approved and signed the form
  recorded_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  form_image TEXT NOT NULL DEFAULT '',        -- file name of the signed form picture (saved in data/exitpass)
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  admin_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  admin_at TEXT,
  admin_note TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_exit_date ON exit_permissions(exit_date);

-- Holidays added by admin
CREATE TABLE IF NOT EXISTS holidays (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  date TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL
);

-- Weekly timesheet approvals (week_start is always a Sunday)
CREATE TABLE IF NOT EXISTS approvals (
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  week_start TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('approved','rejected')),
  note TEXT NOT NULL DEFAULT '',
  decided_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  decided_at TEXT NOT NULL,
  PRIMARY KEY (user_id, week_start)
);

-- Company details
CREATE TABLE IF NOT EXISTS organization (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

-- Wrong password attempts (to block guessing)
CREATE TABLE IF NOT EXISTS login_attempts (
  username TEXT NOT NULL,
  ip TEXT NOT NULL,
  at INTEGER NOT NULL
);
