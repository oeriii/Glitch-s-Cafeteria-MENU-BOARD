-- =============================================================
-- Seed data — Whoow Sabaw Glitch's Cafeteria (9F, CIIT)
-- Run AFTER schema.sql
-- =============================================================
SET NAMES utf8mb4;

INSERT INTO roles (code, label, description) VALUES
 ('student', 'Student',  'CIIT student customer (Google sign-in)'),
 ('staff',   'Staff',    'Cafeteria counter staff — POS access'),
 ('manager', 'Manager',  'Cafeteria manager — full dashboard access');

-- Demo accounts (local only). Passwords: StaffDemo123! / ManagerDemo123!
INSERT INTO users (role_code, email, full_name, password_hash) VALUES
 ('staff',   'staff.demo@glitchscafeteria.test',   'Demo Staff',   '$2y$10$PqoxXclYMKxxVHknknnVwe5nrU6ksTZIYgZYLwsGTTYHOKug84Ak2'),
 ('manager', 'manager.demo@glitchscafeteria.test', 'Demo Manager', '$2y$10$AfA1/XvMlcDNURyhAm2GKuD.lvEDVTsyhx2HZwAsaYf8G5MCPnhBa');

INSERT INTO menu_categories (id, slug, name, description, sort_order) VALUES
 (1, 'meals',  'Meals',  '₱80 student meal: rice, two ulam, fruit and a drink', 1),
 (2, 'snacks', 'Snacks', 'Pastries, musubi, siopao and other quick bites',     2),
 (3, 'drinks', 'Drinks', 'Shakes, canned drinks, juices and more',              3);

INSERT INTO products (id, category_id, name, description, price, image_path, is_meal, is_standard_meal, is_featured, sort_order) VALUES
 (1, 1, 'Student Meal', 'Rice, your choice of two ulam, one slice of fruit and one drink.', 80.00, 'assets/img/menu/student-meal.svg', 1, 1, 1, 1),
 (2, 2, 'Spam Musubi',            'Grilled Spam on seasoned rice wrapped in nori.',        55.00, 'assets/img/menu/musubi.svg',     0, 0, 1, 1),
 (3, 2, 'Pork Asado Siopao',      'Soft steamed bun filled with sweet pork asado.',         45.00, 'assets/img/menu/siopao.svg',     0, 0, 1, 2),
 (4, 2, 'Ensaymada',              'Buttery brioche topped with sugar and grated cheese.',   35.00, 'assets/img/menu/ensaymada.svg',  0, 0, 0, 3),
 (5, 2, 'Ube Cheese Pandesal',    'Three pieces of ube pandesal with melty cheese.',        40.00, 'assets/img/menu/pandesal.svg',   0, 0, 0, 4),
 (6, 2, 'Banana Turon',           'Crispy banana and langka spring roll with caramel.',     25.00, 'assets/img/menu/turon.svg',      0, 0, 0, 5),
 (7, 2, 'Egg Pie Slice',          'Classic Filipino custard pie, one generous slice.',      35.00, 'assets/img/menu/eggpie.svg',     0, 0, 0, 6),
 (8, 3, 'Mango Shake',            'Ripe Philippine mangoes blended with ice.',              65.00, 'assets/img/menu/mango-shake.svg',0, 0, 1, 1),
 (9, 3, 'Chocolate Shake',        'Rich chocolate blended with milk and ice.',              65.00, 'assets/img/menu/choco-shake.svg',0, 0, 0, 2),
 (10,3, 'Coke in Can',            'Coca-Cola 330 ml can, ice cold.',                        40.00, 'assets/img/menu/can-cola.svg',   0, 0, 0, 3),
 (11,3, 'Royal in Can',           'Orange soda 330 ml can, ice cold.',                      40.00, 'assets/img/menu/can-orange.svg', 0, 0, 0, 4),
 (12,3, 'Fresh Buko Juice',       'Young coconut water with strips of buko.',               45.00, 'assets/img/menu/buko.svg',       0, 0, 0, 5),
 (13,3, 'Calamansi Juice',        'Freshly squeezed calamansi, lightly sweetened.',         30.00, 'assets/img/menu/calamansi.svg',  0, 0, 0, 6),
 (14,3, 'Bottled Water',          '500 ml purified drinking water.',                        20.00, 'assets/img/menu/water.svg',      0, 0, 0, 7);

-- Stock: NULL = not tracked
INSERT INTO inventory (product_id, stock_qty) VALUES
 (1, NULL), (2, 25), (3, 30), (4, 20), (5, 15), (6, 30), (7, 12),
 (8, NULL), (9, NULL), (10, 48), (11, 48), (12, 20), (13, NULL), (14, 60);

INSERT INTO meal_components (name, description, image_path, stock_qty, sort_order) VALUES
 ('Pork Sinigang',     'Sour tamarind soup with pork and vegetables', 'assets/img/menu/ulam-sinigang.svg', 40, 1),
 ('Chicken Adobo',     'Soy-vinegar braised chicken',                  'assets/img/menu/ulam-adobo.svg',    40, 2),
 ('Chicken Tinola',    'Ginger broth with chicken and sayote',         'assets/img/menu/ulam-tinola.svg',   30, 3),
 ('Beef Caldereta',    'Tomato-braised beef with potatoes',            'assets/img/menu/ulam-caldereta.svg',25, 4),
 ('Ginisang Monggo',   'Mung bean stew with malunggay',                'assets/img/menu/ulam-monggo.svg',   30, 5),
 ('Pinakbet',          'Mixed vegetables with bagoong',                'assets/img/menu/ulam-pinakbet.svg', 25, 6),
 ('Fried Tilapia',     'Crispy whole tilapia',                         'assets/img/menu/ulam-tilapia.svg',  20, 7),
 ('Tortang Talong',    'Eggplant omelette',                            'assets/img/menu/ulam-torta.svg',    20, 8);

INSERT INTO system_settings (setting_key, setting_value) VALUES
 ('cafeteria_name',            'Whoow Sabaw Glitch''s Cafeteria'),
 ('branch_name',               'CIIT Glitch Tower — 9th Floor'),
 ('branch_address',            '9th Floor, CIIT Glitch Tower, Quezon City'),
 ('contact_number',            '0917 000 0000'),
 ('opening_hours',             'Mon–Sat, 7:00 AM – 6:00 PM'),
 ('pickup_note',               'Present your student number and order number at the counter. Pay in cash when you claim.'),
 ('accepting_orders',          '1'),
 ('standard_meal_price',       '80'),
 ('order_expiry_minutes',      '60'),
 ('max_units_per_product',     '5'),
 ('checkout_rate_limit',       '5'),
 ('checkout_rate_window_min',  '10'),
 ('cancel_limit',              '3'),
 ('cancel_window_hours',       '24'),
 ('cancel_cooldown_minutes',   '120'),
 ('notify_new_order_sound',    '1'),
 ('notify_low_stock',          '1'),
 ('low_stock_threshold',       '5'),
 ('notify_expiry_warning',     '1'),
 ('pilot_end_date',            '2027-03-31'),
 ('retention_days_after_pilot','30');
