-- Seed sample packages, default admin, and default voucher settings.
-- Default admin: username=admin password=admin123 (CHANGE AFTER FIRST LOGIN!)
INSERT INTO admins (username, password_hash, name) VALUES
('admin', '$2y$10$EcgRI5OZd1I5dvKaYZE.J.Sb1V0W65qSeDz.aHV9KQhxtlohH2jY.', 'Administrator')
ON DUPLICATE KEY UPDATE username = username;

-- Sample packages. mikrotik_profile harus sama persis dengan nama profile di
-- /ip hotspot user-profile pada router (durasi/kuota/rate ikut profile).
INSERT INTO packages (name, description, price, mikrotik_profile, is_active) VALUES
('2rb - 6 Jam',  '6 jam akses internet, kecepatan standar', 2000, '2rb-6jam', 1),
('5rb - 1 Hari', '24 jam akses internet',                   5000, '5rb-1hari', 1),
('15rb - 7 Hari','7 hari akses internet',                  15000, '15rb-7hari', 1),
('50rb - 30 Hari','30 hari akses internet',                50000, '50rb-30hari', 1);

-- Voucher generator defaults.
-- charset: lower | upper | mixed | alnum_lower | alnum_upper | alnum_mixed | numeric
-- mode:    same  | separate
INSERT INTO settings (k, v) VALUES
('voucher_charset', 'alnum_lower'),
('voucher_mode',    'same'),
('voucher_length',  '8')
ON DUPLICATE KEY UPDATE v = VALUES(v);
