<?php
// ===== SETTINGS =====
date_default_timezone_set('Asia/Kuala_Lumpur');   // Malaysia time (GMT+8)

// Where the database file is saved. Keep it outside the "public" folder.
define('DATA_DIR', getenv('NURKIDZ_DATA') ?: __DIR__ . '/../data');
define('DB_FILE', DATA_DIR . '/nurkidz.sqlite');

// Roles that may send their own leave request (admin approves it)
const ROLES_CAN_APPLY_LEAVE = ['admin', 'staff'];

const SESSION_DAYS = 14;        // stay logged in

// Starting values. Admin can change all of these in the website: Settings > System settings.
// (These numbers are only used until admin saves new ones.)
const MAX_SHIFT_HOURS = 18;     // an open shift older than this means "forgot to clock out"
const PAYROLL_DAYS = 26;        // daily rate = monthly salary / 26
const OT_RATE = 1.5;            // normal working day overtime rate
const HOURS_PER_DAY = 8;        // hourly rate = daily rate / 8
const DEFAULT_SETTINGS = [
    'app_name' => 'Nurkidz Attendance',
    'payroll_days' => '26',
    'ot_rate' => '1.5',
    'hours_per_day' => '8',
    'max_shift_hours' => '18',
    'exit_form_url' => 'https://nurkidz-pelepasan-keluar.pages.dev/',   // staff request form for exit permission
];
const SCHEMA_VERSION = 2;       // raised when the database gets new tables or columns
