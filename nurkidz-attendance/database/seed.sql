-- ============================================================
-- STARTING DATA (loaded once). Admin can change it in the website.
-- ============================================================

INSERT INTO branches (name, address, map_query) VALUES
 ('Nurkidz', 'No. 2-03, Jalan Kempas 1A, Bandar Kota Puteri, Masai, Johor', '2-03, Jalan Kempas 1A, Bandar Kota Puteri, Masai, Johor'),
 ('Nurkidz 2', 'No. 41-01, Jalan Adda 3/1, Johor', '41-01, Jalan Adda 3/1, Johor');

-- Sample working hours: please check and edit in Settings > Work schedules
INSERT INTO schedules (name, start_time, end_time, break_minutes, work_days) VALUES
 ('HQ', '09:00', '18:00', 60, '1,2,3,4,5'),
 ('Nurkidz', '08:00', '17:00', 60, '1,2,3,4,5'),
 ('Nurkidz 2', '08:00', '17:00', 60, '1,2,3,4,5');

-- Default leave allowance: please check against your company policy
INSERT INTO leave_types (name, days_per_year, limited, paid, calendar_days) VALUES
 ('Annual leave', 8, 1, 1, 0),
 ('Medical leave', 14, 1, 1, 0),
 ('Emergency leave', 3, 1, 1, 0),
 ('Maternity leave', 98, 1, 1, 1),
 ('Paternity leave', 7, 1, 1, 1),
 ('Unpaid leave', 0, 0, 0, 0);

-- Only fixed-date holidays. Add the others from the official Johor holiday list.
INSERT INTO holidays (date, name) VALUES
 ('2026-12-25', 'Christmas Day'),
 ('2027-05-01', 'Labour Day'),
 ('2027-08-31', 'National Day'),
 ('2027-09-16', 'Malaysia Day');

INSERT INTO activities (name, description) VALUES
 ('Teaching', 'Class and learning time'),
 ('Childcare', 'Supervision, meals and nap time'),
 ('Administration', 'Office work and records');

INSERT INTO projects (name, description) VALUES
 ('Daily operations', 'Normal day-to-day work'),
 ('School events', 'Concerts, sports day and trips');

INSERT INTO organization (key, value) VALUES
 ('name', 'Nurkidz Sdn. Bhd.'), ('registration_no', ''), ('email', ''), ('phone', ''),
 ('website', ''), ('about', ''), ('timezone', 'Asia/Kuala_Lumpur (GMT+8)');
