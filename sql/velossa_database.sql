-- ============================================================
--  VELOSSA S.p.A. — Full MySQL Database
--  Generated from website content (index, models, performance,
--  racing, heritage pages)
--  Character set: utf8mb4 | Engine: InnoDB
-- ============================================================

CREATE DATABASE IF NOT EXISTS velossa_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE velossa_db;

-- ============================================================
--  1. IMAGES  (central asset store – referenced by FK everywhere)
-- ============================================================
CREATE TABLE images (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file_path     VARCHAR(300)  NOT NULL COMMENT 'Relative path, e.g. images/hero-car.png',
  alt_text      VARCHAR(255)  NOT NULL,
  width_px      SMALLINT UNSIGNED DEFAULT NULL,
  height_px     SMALLINT UNSIGNED DEFAULT NULL,
  mime_type     VARCHAR(50)   NOT NULL DEFAULT 'image/png',
  is_lazy       TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '0 = eager, 1 = lazy',
  created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) COMMENT='Central image registry. All image references use image_id FK.';

INSERT INTO images (file_path, alt_text, mime_type, is_lazy) VALUES
-- Hero / general
('images/hero-car.png',           'Velossa SR-900 Tempesta hero',              'image/png',  0),
('images/car-vintage.png',        'Velossa 1963 — the original',               'image/png',  1),
-- Model card images (PNG, transparent-background renders)
('images/hero-car.png',           'Velossa SR-900 Tempesta',                   'image/png',  0),
('images/car-vx750.png',          'Velossa VX-750 Aquila',                     'image/png',  1),
('images/car-evx.png',            'Velossa EV-X Fulmine',                      'image/png',  1),
('images/gt500-veltro.png',       'Velossa GT-500 Veltro',                     'image/png',  1),
('images/rs-corsa.png',           'Velossa RS-Corsa Edition',                  'image/png',  1),
('images/sr900-spyder.png',       'Velossa SR-900 Spyder',                     'image/png',  1),
-- Model card background/thumbnail JPEGs
('images/sr900-tempesta.jpg',     'SR-900 Tempesta background',                'image/jpeg', 1),
('images/vx750-aquila.jpg',       'VX-750 Aquila background',                  'image/jpeg', 1),
('images/evx-fulmine.jpg',        'EV-X Fulmine background',                   'image/jpeg', 1),
('images/gt500-veltro.jpg',       'GT-500 Veltro background',                  'image/jpeg', 1),
('images/rs-corsa.jpg',           'RS-Corsa Edition background',               'image/jpeg', 1),
('images/sr900-spyder.jpg',       'SR-900 Spyder background',                  'image/jpeg', 1),
-- Heritage era images
('images/era-1963.png',           'Velossa atelier 1963',                      'image/png',  1),
('images/era-1972-race.png',      '1972 Le Mans entry',                        'image/png',  1),
('images/era-1978.png',           '1978 Le Mans Victory',                      'image/png',  1),
('images/era-1989.png',           '1989 GTS Anniversary',                      'image/png',  1),
('images/era-2002.png',           '2002 rebirth',                              'image/png',  1),
('images/era-2026.png',           '2026 SR-900 Tempesta',                      'image/png',  1);


-- ============================================================
--  2. COMPANY INFO
-- ============================================================
CREATE TABLE company (
  id            TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  legal_name    VARCHAR(100) NOT NULL,
  founded_year  SMALLINT UNSIGNED NOT NULL,
  founder       VARCHAR(100) NOT NULL,
  headquarters  VARCHAR(100) NOT NULL,
  tagline       VARCHAR(200) NOT NULL,
  description   TEXT         NOT NULL,
  logo_image_id INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (logo_image_id) REFERENCES images(id)
);

INSERT INTO company (name, legal_name, founded_year, founder, headquarters, tagline, description) VALUES
(
  'VELOSSA',
  'Velossa S.p.A.',
  1963,
  'Enzo Velossa',
  'Modena, Italy',
  'Born From Speed',
  'Crafting extraordinary automobiles in Modena since 1963. Where passion meets precision, and speed becomes art.'
);


-- ============================================================
--  3. PAGES  (website page registry)
-- ============================================================
CREATE TABLE pages (
  id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(50)  NOT NULL UNIQUE,
  title       VARCHAR(100) NOT NULL,
  html_file   VARCHAR(100) NOT NULL,
  meta_title  VARCHAR(150) NOT NULL,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1
);

INSERT INTO pages (slug, title, html_file, meta_title) VALUES
('home',        'Home',         'index.html',               'VELOSSA — Born From Speed'),
('models',      'The Collection','velossa-models.html',     'VELOSSA — The Collection'),
('performance', 'Performance',  'velossa-performance.html', 'VELOSSA — Performance'),
('racing',      'Racing',       'velossa-racing.html',      'VELOSSA — Racing'),
('heritage',    'Heritage',     'velossa-heritage.html',    'VELOSSA — Heritage');


-- ============================================================
--  4. NAVIGATION LINKS
-- ============================================================
CREATE TABLE nav_links (
  id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label       VARCHAR(50)  NOT NULL,
  href        VARCHAR(100) NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  is_cta      TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = styled as CTA button'
);

INSERT INTO nav_links (label, href, sort_order, is_cta) VALUES
('Models',      'velossa-models.html',      1, 0),
('Performance', 'velossa-performance.html', 2, 0),
('Racing',      'velossa-racing.html',      3, 0),
('Heritage',    'velossa-heritage.html',    4, 0),
('Configure',   '#',                        5, 1);


-- ============================================================
--  5. SOCIAL LINKS
-- ============================================================
CREATE TABLE social_links (
  id       TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(50) NOT NULL,
  url      VARCHAR(200) NOT NULL DEFAULT '#',
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO social_links (platform, url, sort_order) VALUES
('Instagram', '#', 1),
('YouTube',   '#', 2),
('LinkedIn',  '#', 3);


-- ============================================================
--  6. CAR CATEGORIES  (filter tabs on models page)
-- ============================================================
CREATE TABLE car_categories (
  id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(30)  NOT NULL UNIQUE COMMENT 'Used as data-category in HTML',
  label       VARCHAR(50)  NOT NULL,
  description VARCHAR(200) DEFAULT NULL
);

INSERT INTO car_categories (slug, label, description) VALUES
('supersport', 'Super Sport',     'High-performance road cars with V12 or V8 engines'),
('gtsport',    'GT Sport',        'Grand touring cars blending performance and luxury'),
('hypercar',   'Hypercar',        'Extreme performance vehicles pushing the limits of technology'),
('limited',    'Limited Edition', 'Exclusive, low-production special editions');


-- ============================================================
--  7. CAR MODELS
-- ============================================================
CREATE TABLE car_models (
  id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_code      VARCHAR(20)   NOT NULL UNIQUE COMMENT 'e.g. SR-900',
  model_name      VARCHAR(60)   NOT NULL COMMENT 'e.g. SR-900 TEMPESTA',
  subtitle        VARCHAR(30)   NOT NULL COMMENT 'e.g. TEMPESTA',
  category_id     TINYINT UNSIGNED NOT NULL,
  model_year      SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  model_type_label VARCHAR(80)  NOT NULL COMMENT 'e.g. Super Sport · V12 Hybrid',
  tagline         VARCHAR(200)  NOT NULL,
  cta_label       VARCHAR(20)   NOT NULL DEFAULT 'Enquire'
                                COMMENT 'Button text: Configure or Enquire',
  base_price_eur  DECIMAL(10,2) NOT NULL,
  is_featured     TINYINT(1)    NOT NULL DEFAULT 0,
  is_new          TINYINT(1)    NOT NULL DEFAULT 0,
  is_sold_out     TINYINT(1)    NOT NULL DEFAULT 0,
  limited_units   SMALLINT UNSIGNED DEFAULT NULL,
  card_image_id   INT UNSIGNED  DEFAULT NULL COMMENT 'Transparent PNG render',
  bg_image_id     INT UNSIGNED  DEFAULT NULL COMMENT 'Card background JPEG',
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (category_id)   REFERENCES car_categories(id),
  FOREIGN KEY (card_image_id) REFERENCES images(id),
  FOREIGN KEY (bg_image_id)   REFERENCES images(id)
);

INSERT INTO car_models
  (model_code, model_name, subtitle, category_id, model_year, model_type_label,
   tagline, cta_label, base_price_eur, is_featured, is_new, is_sold_out,
   limited_units, card_image_id, bg_image_id, sort_order)
VALUES
('SR-900',       'SR-900 TEMPESTA',    'TEMPESTA',   1, 2026,
 'Super Sport · V12 Hybrid',
 'The most powerful road-legal Velossa ever built. 900 horses of naturally aspirated fury.',
 'Enquire', 380000.00, 1, 1, 0, NULL,   3,  9, 1),

('VX-750',       'VX-750 AQUILA',      'AQUILA',     2, 2026,
 'GT Sport · V10',
 'The grand tourer perfected. Effortless velocity with breathtaking luxury.',
 'Enquire', 265000.00, 0, 0, 0, NULL,   4, 10, 2),

('EV-X',         'EV-X FULMINE',       'FULMINE',    3, 2026,
 'Hypercar · Full Electric',
 'A thousand volts of pure intent. The fastest Velossa ever built.',
 'Enquire', 680000.00, 0, 1, 0, NULL,   5, 11, 3),

('GT-500',       'GT-500 VELTRO',      'VELTRO',     2, 2026,
 'GT Sport · V8 Twin Turbo',
 'The everyday supercar. Uncompromising performance, lived-in luxury.',
 'Enquire', 185000.00, 0, 0, 0, NULL,   6, 12, 4),

('RS-CORSA',     'RS-CORSA EDITION',   'EDITION',    4, 2026,
 'Limited Edition · Race-Derived',
 'Only 33 units. Track-bred, road-legal. The most extreme Velossa ever offered.',
 'Enquire',   920000.00, 0, 0, 1, 33,     7, 13, 5),

('SR-900-SPYDER','SR-900 SPYDER',      'SPYDER',     1, 2026,
 'Super Sport · Open Top · V12',
 'Wind in your veins, V12 behind you. The roadster version of an icon.',
 'Enquire', 420000.00, 0, 1, 0, NULL,   8, 14, 6);


-- ============================================================
--  8. MODEL PERFORMANCE SPECS
-- ============================================================
CREATE TABLE model_specs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  power_hp        SMALLINT UNSIGNED NOT NULL  COMMENT 'Horsepower (used in data-power attr)',
  accel_0_100_s   DECIMAL(4,1) NOT NULL        COMMENT '0–100 km/h in seconds',
  top_speed_kmh   SMALLINT UNSIGNED NOT NULL,
  max_rpm         INT UNSIGNED     DEFAULT NULL,
  dry_weight_kg   SMALLINT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (model_id) REFERENCES car_models(id)
    ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO model_specs (model_id, power_hp, accel_0_100_s, top_speed_kmh, max_rpm, dry_weight_kg)
VALUES
(1,  900,  2.6, 348,  8500, 1280),  -- SR-900 Tempesta
(2,  750,  3.1, 318,  NULL, 1450),  -- VX-750 Aquila
(3, 1200,  1.9, 340,  NULL, 1190),  -- EV-X Fulmine
(4,  500,  4.2, 295,  NULL, 1520),  -- GT-500 Veltro
(5, 1050,  2.2, 362,  NULL, 1240),  -- RS-Corsa Edition
(6,  900,  2.7, 340,  NULL, 1295);  -- SR-900 Spyder


-- ============================================================
--  9. MODEL FEATURES  (bullet points shown on each card/page)
-- ============================================================
CREATE TABLE model_features (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  feature     VARCHAR(100) NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id)
    ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO model_features (model_id, feature, sort_order) VALUES
-- SR-900 Tempesta
(1, 'Carbon Fibre Monocoque Chassis',      1),
(1, 'Active Aerodynamics System',          2),
(1, 'Magneto-Rheological Suspension',      3),
(1, 'Ceramic Carbon Braking System',       4),
(1, 'VELOSSA Drive Mode Selector',         5),
(1, '48V Mild-Hybrid Recuperation',        6),
(1, 'AWD Torque Vectoring',                7),
-- EV-X Fulmine
(3, 'Quad-Motor Full Electric Drivetrain', 1),
(3, 'Carbon Fibre Monocoque',              2),
(3, 'Active Aero Package',                 3),
(3, 'Regenerative Ceramic Braking',        4),
-- RS-Corsa Edition
(5, 'Race-Derived Carbon Bodywork',        1),
(5, 'Sequential Racing Gearbox',           2),
(5, 'FIA Roll Cage Structure',             3),
(5, 'Track-Only Aero Package',             4);


-- ============================================================
--  10. ENGINE SPECIFICATIONS  (detailed, primarily SR-900)
-- ============================================================
CREATE TABLE engine_specs (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id            SMALLINT UNSIGNED NOT NULL,
  configuration       VARCHAR(20)  NOT NULL  COMMENT 'e.g. V12 — 65°',
  displacement_litres DECIMAL(4,2) NOT NULL,
  induction_type      VARCHAR(30)  NOT NULL  COMMENT 'Naturally Aspirated / Twin Turbo / Electric',
  max_power_bhp       SMALLINT UNSIGNED NOT NULL,
  peak_torque_nm      SMALLINT UNSIGNED NOT NULL,
  redline_rpm         INT UNSIGNED DEFAULT NULL,
  hybrid_voltage_v    TINYINT UNSIGNED DEFAULT NULL COMMENT '48V mild-hybrid voltage if applicable',
  transmission        VARCHAR(30)  NOT NULL,
  drive_layout        VARCHAR(10)  NOT NULL COMMENT 'AWD / RWD / FWD',
  FOREIGN KEY (model_id) REFERENCES car_models(id)
    ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO engine_specs
  (model_id, configuration, displacement_litres, induction_type,
   max_power_bhp, peak_torque_nm, redline_rpm, hybrid_voltage_v,
   transmission, drive_layout)
VALUES
(1, 'V12 — 65°',      6.5,  'Naturally Aspirated', 980, 850, 9200, 48, '7-speed DCT', 'AWD'),
(2, 'V10',            5.0,  'Naturally Aspirated', 750, 710, 8800, NULL,'7-speed DCT', 'RWD'),
(3, 'Quad-Motor',     0.0,  'Full Electric',       1200,1100, NULL, NULL,'Single-Speed', 'AWD'),
(4, 'V8 Twin Turbo',  4.0,  'Twin Turbocharged',   500, 620, 7200, NULL,'8-speed DCT', 'RWD'),
(5, 'V12 Race',       6.5,  'Naturally Aspirated', 1050,870, 9400, NULL,'6-speed Seq', 'AWD'),
(6, 'V12 — 65°',      6.5,  'Naturally Aspirated', 900, 850, 9200, 48, '7-speed DCT', 'RWD');


-- ============================================================
--  11. ACCELERATION MILESTONES  (SR-900 speed timeline)
-- ============================================================
CREATE TABLE acceleration_milestones (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  speed_kmh   SMALLINT UNSIGNED NOT NULL,
  time_s      VARCHAR(10) NOT NULL COMMENT 'e.g. 2.6s or Vmax',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id)
    ON DELETE CASCADE
);

INSERT INTO acceleration_milestones (model_id, speed_kmh, time_s, sort_order) VALUES
(1,   0, '0.0s',  1),
(1, 100, '2.6s',  2),
(1, 200, '5.9s',  3),
(1, 300, '11.4s', 4),
(1, 355, 'Vmax',  5);


-- ============================================================
--  12. AERODYNAMICS COMPONENTS
-- ============================================================
CREATE TABLE aero_components (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  component_num   TINYINT UNSIGNED NOT NULL COMMENT '01, 02, 03',
  title           VARCHAR(80)  NOT NULL,
  description     TEXT         NOT NULL,
  peak_downforce_kg SMALLINT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (model_id) REFERENCES car_models(id)
    ON DELETE CASCADE
);

INSERT INTO aero_components (model_id, component_num, title, description, peak_downforce_kg) VALUES
(1, 1, 'Active Front Splitter',
 'Adjusts pitch angle ±12° in 80ms — independently of the rear wing — for precise balance control through high-speed corners.',
 NULL),
(1, 2, 'Swan-Neck Rear Wing',
 'Three-position active wing provides 340 kg of rear downforce at maximum attack, or rotates to drag-reduction mode on straights.',
 340),
(1, 3, 'Venturi Underbody',
 'A full flat floor with twin venturi tunnels generates 500 kg of ground-effect downforce — invisible to the eye, priceless on a circuit.',
 500);

-- Aerodynamic stats
CREATE TABLE aero_stats (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  peak_downforce_kg SMALLINT UNSIGNED NOT NULL COMMENT 'Total at 300 km/h',
  drag_coefficient DECIMAL(4,3) NOT NULL,
  lift_to_drag_ratio DECIMAL(4,2) DEFAULT NULL,
  cfd_hours       SMALLINT UNSIGNED DEFAULT NULL,
  wind_tunnel_hours SMALLINT UNSIGNED DEFAULT NULL,
  measurement_speed_kmh SMALLINT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO aero_stats (model_id, peak_downforce_kg, drag_coefficient, lift_to_drag_ratio,
                        cfd_hours, wind_tunnel_hours, measurement_speed_kmh)
VALUES (1, 840, 0.310, 3.80, 2400, 180, 300);


-- ============================================================
--  13. CHASSIS & MATERIAL COMPOSITION
-- ============================================================
CREATE TABLE chassis_specs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  monocoque_weight_kg DECIMAL(5,1) DEFAULT NULL,
  torsional_stiffness_nm_deg INT UNSIGNED DEFAULT NULL COMMENT 'Nm/deg',
  cornering_g     DECIMAL(4,1) DEFAULT NULL,
  notes           VARCHAR(255) DEFAULT NULL,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO chassis_specs (model_id, monocoque_weight_kg, torsional_stiffness_nm_deg, cornering_g, notes)
VALUES (1, 82.0, 65000, 5.0, '40% stiffer than previous generation on 12% less weight');

CREATE TABLE chassis_materials (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  material        VARCHAR(50)  NOT NULL,
  weight_percent  TINYINT UNSIGNED NOT NULL COMMENT '% of total chassis weight',
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO chassis_materials (model_id, material, weight_percent, sort_order) VALUES
(1, 'Carbon Fibre', 68, 1),
(1, 'Aluminium',    18, 2),
(1, 'Steel',         9, 3),
(1, 'Titanium',      5, 4);


-- ============================================================
--  14. SUSPENSION COMPONENTS
-- ============================================================
CREATE TABLE suspension_components (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  position        ENUM('front','rear','all') NOT NULL,
  component_name  VARCHAR(80)  NOT NULL,
  description     TEXT         NOT NULL,
  stat_value      VARCHAR(30)  DEFAULT NULL COMMENT 'e.g. "2ms Response"',
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO suspension_components (model_id, position, component_name, description, stat_value) VALUES
(1, 'front', 'Front Suspension',
 'Pushrod-actuated double wishbone with inboard springs. Fully adjustable ride height, camber, and caster.',
 'Double Wishbone'),
(1, 'rear', 'Rear Suspension',
 'Pullrod-actuated rocker-arm geometry derived directly from Velossa''s Le Mans prototype programme.',
 'Pullrod Rocker'),
(1, 'all', 'Magneto-Rheological Dampers',
 'Fluid viscosity adapts in 2ms using magnetic fields — 1,000× faster than any mechanical damper can react.',
 '2ms Response'),
(1, 'all', 'Torque Vectoring AWD',
 'Electrohydraulic clutch packs distribute torque to individual wheels, enabling rotation-on-throttle cornering.',
 '12ms Actuation'),
(1, 'all', 'Torsional Rigidity',
 'The monocoque achieves 65,000 Nm/deg torsional stiffness — 40% stiffer than the previous generation on 12% less weight.',
 '65,000 Nm/°'),
(1, 'all', 'Active Ride Height',
 'Hydraulic actuators lower the car 28mm at speed, increasing stability and aerodynamic efficiency above 180 km/h.',
 '28mm Drop');


-- ============================================================
--  15. DRIVE MODES
-- ============================================================
CREATE TABLE drive_modes (
  id          SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  mode_badge  VARCHAR(20)  NOT NULL COMMENT 'e.g. Urban, Sport, Extreme',
  mode_name   VARCHAR(30)  NOT NULL COMMENT 'e.g. GRAN TURISMO',
  description TEXT         NOT NULL,
  is_featured TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO drive_modes (model_id, mode_badge, mode_name, description, is_featured, sort_order) VALUES
(1, 'Urban',       'GRAN TURISMO',
 'Softened damping, long gearshift paddles. The SR-900 as a continent-crossing GT.',       0, 1),
(1, 'Efficiency',  'IBRIDO',
 'Hybrid-priority mode, maximising electric assist and energy recuperation.',               0, 2),
(1, 'Sport',       'SPORT',
 'Full V12 engagement, sharper throttle response, adaptive aero on standby.',              0, 3),
(1, 'Extreme',     'CORSA',
 'Track-optimised. Maximum downforce, stiffest suspension, launch control enabled.',       0, 4),
(1, 'Unrestricted','TEMPESTA',
 'All stability systems withdrawn. Pure driver control. For those who know the language of physics.',
 1, 5);

-- Drive mode attribute bars
CREATE TABLE drive_mode_bars (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mode_id     SMALLINT UNSIGNED NOT NULL,
  label       VARCHAR(20) NOT NULL COMMENT 'e.g. Power, Comfort, Aero',
  value_pct   TINYINT UNSIGNED NOT NULL COMMENT '0–100',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (mode_id) REFERENCES drive_modes(id) ON DELETE CASCADE
);

INSERT INTO drive_mode_bars (mode_id, label, value_pct, sort_order) VALUES
-- Gran Turismo
(1,'Power',   55, 1),(1,'Comfort', 90, 2),(1,'Aero',   30, 3),
-- Ibrido
(2,'Power',   40, 1),(2,'Economy', 95, 2),(2,'Range',  85, 3),
-- Sport
(3,'Power',   75, 1),(3,'Response',80, 2),(3,'Aero',   60, 3),
-- Corsa
(4,'Power',   95, 1),(4,'Grip',    92, 2),(4,'Aero',   95, 3),
-- Tempesta
(5,'Power',  100, 1),(5,'Danger', 100, 2),(5,'Control',100,3);


-- ============================================================
--  16. BRAKING SYSTEM
-- ============================================================
CREATE TABLE braking_specs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id        SMALLINT UNSIGNED NOT NULL,
  stopping_distance_100_0_m TINYINT UNSIGNED NOT NULL COMMENT '100–0 km/h in metres',
  front_rotor_mm  SMALLINT UNSIGNED NOT NULL,
  front_piston_count TINYINT UNSIGNED NOT NULL,
  rear_rotor_mm   SMALLINT UNSIGNED NOT NULL,
  rear_piston_count TINYINT UNSIGNED NOT NULL,
  max_disc_temp_c SMALLINT UNSIGNED NOT NULL,
  pedal_response_ms TINYINT UNSIGNED NOT NULL,
  rotor_material  VARCHAR(30) NOT NULL DEFAULT 'Ceramic Carbon',
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO braking_specs
  (model_id, stopping_distance_100_0_m, front_rotor_mm, front_piston_count,
   rear_rotor_mm, rear_piston_count, max_disc_temp_c, pedal_response_ms)
VALUES (1, 28, 430, 10, 390, 8, 1400, 2);

CREATE TABLE braking_components (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  title       VARCHAR(60)  NOT NULL,
  description TEXT         NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO braking_components (model_id, title, description, sort_order) VALUES
(1, 'Front Rotors',
 '430mm ceramic-carbon discs with 10-piston fixed callipers — unchanged from the Velossa WEC prototype programme.', 1),
(1, 'Rear Rotors',
 '390mm discs with 8-piston callipers. Integrated electric parking brake with regenerative recuperation capability.', 2),
(1, 'Brake-By-Wire',
 'Electrohydraulic brake-by-wire with 2ms pedal-to-calliper response. Blends regenerative and friction braking seamlessly.', 3),
(1, 'Thermal Endurance',
 'Ceramic-carbon rotors operate up to 1,400°C without fade — 12 consecutive hard stops from 300 km/h with no degradation.', 4);


-- ============================================================
--  17. TYRE SPECIFICATIONS
-- ============================================================
CREATE TABLE tyre_specs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  brand       VARCHAR(50) NOT NULL,
  compound    VARCHAR(100) NOT NULL,
  front_size  VARCHAR(20) NOT NULL COMMENT 'e.g. 275/35 ZR21',
  rear_size   VARCHAR(20) NOT NULL COMMENT 'e.g. 325/30 ZR22',
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO tyre_specs (model_id, brand, compound, front_size, rear_size)
VALUES (1, 'Michelin', 'Pilot Sport Cup 3', '275/35 ZR21', '325/30 ZR22');


-- ============================================================
--  18. LAP RECORDS
-- ============================================================
CREATE TABLE lap_records (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  circuit     VARCHAR(100) NOT NULL,
  circuit_nickname VARCHAR(50) DEFAULT NULL,
  lap_time    VARCHAR(20)  NOT NULL COMMENT 'e.g. 6:39.4',
  record_type VARCHAR(40)  NOT NULL DEFAULT 'Production Car',
  is_record   TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO lap_records (model_id, circuit, circuit_nickname, lap_time, record_type, is_record, sort_order) VALUES
(1, 'Nürburgring Nordschleife', 'The Green Hell',   '6:39.4',  'Production Car — Record',     1, 1),
(1, 'Circuit de la Sarthe',     'Le Mans Circuit',  '3:14.8',  'SR-900 Tempesta — Road Legal', 0, 2),
(1, 'Autodromo Nazionale Monza','Temple of Speed',  '1:41.2',  'SR-900 Tempesta',             0, 3);


-- ============================================================
--  19. HERITAGE MILESTONES  (main company timeline)
-- ============================================================
CREATE TABLE heritage_milestones (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  year        SMALLINT UNSIGNED NOT NULL,
  title       VARCHAR(60)  NOT NULL,
  description TEXT         NOT NULL,
  is_full_width TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = spans full timeline width',
  image_id    INT UNSIGNED DEFAULT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (image_id) REFERENCES images(id)
);

INSERT INTO heritage_milestones (year, title, description, is_full_width, image_id, sort_order) VALUES
(1963, 'The Genesis',
 'Founded in Modena by Enzo Velossa, the brand''s first workshop produced hand-built GT cars that challenged the establishment.',
 0, 15, 1),
(1972, 'The Race Beckons',
 'Enzo''s obsession had always been the racetrack. In 1972, he committed the company''s entire reserves to building a prototype for Le Mans. The VR-72 Prototipo was a savage, aerodynamically radical machine. It did not finish — a fuel pump failure at the 19th hour — but the lap times it set convinced the world that Velossa was a true contender.',
 1, 16, 2),
(1978, 'Le Mans Victory',
 'Six years after the heartbreak of 1972, the VR-78 returned to La Sarthe a transformed machine. With an all-new twin-turbocharged flat-12 producing 650hp and a carbon-composite chassis six years ahead of its time, it dominated the race from start to finish. Velossa became the first Italian privateer constructor to win Le Mans outright.',
 0, 17, 3),
(1989, 'The Golden Decade',
 'The GTS Anniversario celebrated 25 years of Velossa with a naturally aspirated V12 producing 600hp — widely considered the greatest analogue driving machine ever made. Road & Track called it "the last great act of automotive romanticism before electronics took over." Only 89 were produced.',
 0, 18, 4),
(2002, 'The Rebirth',
 'After a decade of financial turbulence following Enzo''s passing, a new generation of engineers and designers arrived. Under the leadership of Marco Velossa — Enzo''s grandson — the brand was restructured, the Modena atelier rebuilt, and a bold new V12 platform was conceived from a blank sheet of paper. The modern era of Velossa was born.',
 1, 19, 5),
(2026, 'The Future Is Now',
 'The SR-900 Tempesta is not merely a new model — it is a manifesto. The V12 hybrid powertrain, the carbon-ceramic brakes, the active aerodynamics system: every component speaks to six decades of accumulated obsession, now directed toward tomorrow. Faster, lighter, more ferocious than anything bearing the Velossa name before it.',
 0, 20, 6);

-- Milestone era stats (small data boxes per era)
CREATE TABLE heritage_milestone_stats (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  milestone_id INT UNSIGNED NOT NULL,
  stat_value   VARCHAR(20)  NOT NULL COMMENT 'e.g. 5.2L, 510hp',
  stat_label   VARCHAR(30)  NOT NULL COMMENT 'e.g. Race Engine',
  sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (milestone_id) REFERENCES heritage_milestones(id) ON DELETE CASCADE
);

INSERT INTO heritage_milestone_stats (milestone_id, stat_value, stat_label, sort_order) VALUES
-- 1972
(2, '5.2L',   'Race Engine',          1),
(2, '510hp',  'Race Output',          2),
(2, '3:41',   'Best Lap \'72',        3),
-- 1978
(3, '650hp',  'Race Output',          1),
(3, '24hrs',  'Le Mans Duration',     2),
-- 1989
(4, '600hp',  'Naturally Aspirated',  1),
(4, '89',     'Units Made',           2),
-- 2002
(5, 'V12',    'New Platform',         1),
(5, '680hp',  'Launch Output',        2),
(5, '3rd',    'Generation',           3),
-- 2026
(6, '900hp',  'Hybrid Output',        1),
(6, '2.6s',   '0–100 km/h',          2);


-- ============================================================
--  20. HERITAGE RACING VICTORIES  (heritage victory cards)
-- ============================================================
CREATE TABLE heritage_victories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  year        SMALLINT UNSIGNED NOT NULL,
  race_name   VARCHAR(80)  NOT NULL,
  description TEXT         NOT NULL,
  trophy_text VARCHAR(80)  NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO heritage_victories (year, race_name, description, trophy_text, sort_order) VALUES
(1978, '24 Heures du Mans',
 'The VR-78 claimed outright victory at La Sarthe after a faultless 24-hour run, making Velossa the first Italian privateer to win the greatest race on earth.',
 'Outright Victory — Class P1', 1),
(1981, 'Targa Florio',
 'In its final running year, the Targa Florio fell to the VR-81 Corsa by over four minutes — a record that stood for eleven years across the mountain roads of Sicily.',
 'Outright Victory — Course Record', 2),
(1984, 'Nürburgring 1000km',
 'Three Velossa VR-84s entered. All three finished on the podium — 1st, 2nd, and 3rd — in one of the most commanding displays of team racing ever witnessed at the Nordschleife.',
 '1st, 2nd, 3rd — Full Podium', 3),
(1992, 'Spa 24 Hours',
 'The GTS-R, a racing derivative of the road car, claimed GT class victory at Spa in the hands of works drivers Antonelli and Garrone, ending a four-year winning drought.',
 'GT Class Victory', 4),
(2007, 'Sebring 12 Hours',
 'Marking Velossa''s motorsport return after a fifteen-year hiatus, the VX-700 GT3 dominated the GTE class in Florida, heralding the new generation of competition cars.',
 'GTE Class Victory', 5),
(2023, 'Monza Endurance',
 'The SR-900 GT Proto — a direct ancestor of the production Tempesta — made its racing debut on home soil, clocking the fastest lap of any GTE car in Italian endurance history.',
 'Fastest Lap — GTE Class', 6);


-- ============================================================
--  21. RACING CARS  (factory race programme vehicles)
-- ============================================================
CREATE TABLE racing_cars (
  id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  car_code        VARCHAR(20)  NOT NULL UNIQUE COMMENT 'e.g. VR-26',
  car_name        VARCHAR(60)  NOT NULL,
  class_tag       VARCHAR(40)  NOT NULL COMMENT 'e.g. Hypercar · LMH',
  race_number     TINYINT UNSIGNED NOT NULL,
  based_on_model_id SMALLINT UNSIGNED DEFAULT NULL COMMENT 'Road car it derives from',
  eyebrow         VARCHAR(60)  NOT NULL COMMENT 'e.g. 2024 Le Mans Winner',
  description     TEXT         NOT NULL,
  programme       VARCHAR(40)  NOT NULL COMMENT 'e.g. GT World Challenge · Customer Programme',
  FOREIGN KEY (based_on_model_id) REFERENCES car_models(id)
);

INSERT INTO racing_cars
  (car_code, car_name, class_tag, race_number, based_on_model_id, eyebrow, description, programme)
VALUES
('VR-26', 'VR-26 HYPERCAR', 'Hypercar · LMH', 26, NULL,
 '2024 Le Mans Winner',
 'Our Le Mans Hypercar, built to FIA LMH regulations, combines a twin-turbocharged V6 with a front-axle hybrid system producing a regulated 500kW. Five consecutive podiums in 2024. Winner of Le Mans overall.',
 'FIA WEC Factory Programme'),
('SR-900-GT3', 'SR-900 GT3', 'GT3 · Customer Racing', 3, 1,
 'GT World Challenge · Customer Programme',
 'Based on the SR-900 Tempesta road car, the GT3 homologation brings aerodynamic enhancements, FIA-compliant safety cell, and a race-tuned version of the V12 to the global GT customer market.',
 'GT World Challenge · Customer Programme');

CREATE TABLE racing_car_specs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  racing_car_id   SMALLINT UNSIGNED NOT NULL,
  spec_key        VARCHAR(30) NOT NULL,
  spec_value      VARCHAR(30) NOT NULL,
  unit            VARCHAR(10) DEFAULT NULL,
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (racing_car_id) REFERENCES racing_cars(id) ON DELETE CASCADE
);

INSERT INTO racing_car_specs (racing_car_id, spec_key, spec_value, unit, sort_order) VALUES
-- VR-26 Hypercar
(1, 'Max Power',    '500',   'kW',  1),
(1, 'Min Weight',   '1030',  'kg',  2),
(1, 'Le Mans Lap',  '3:17',  NULL,  3),
-- SR-900 GT3
(2, 'Race Power',   '550',   'bhp', 1),
(2, 'Race Weight',  '1295',  'kg',  2),
(2, 'Spa Lap',      '1:42',  NULL,  3);


-- ============================================================
--  22. CHAMPIONSHIP TITLES  (trophy cabinet)
-- ============================================================
CREATE TABLE championship_titles (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  series      VARCHAR(80)  NOT NULL,
  count       TINYINT UNSIGNED NOT NULL,
  description TEXT         NOT NULL,
  icon_emoji  VARCHAR(10)  NOT NULL DEFAULT '🏆',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO championship_titles (series, count, description, icon_emoji, sort_order) VALUES
('FIA WEC Constructors', 7,
 'Hypercar & LMP1 class wins in the FIA World Endurance Championship, including back-to-back titles from 2021–2024.',
 '🏆', 1),
('Le Mans Overall', 5,
 'Five outright victories at the 24 Heures du Mans, the most demanding race on earth — in 1978, 1989, 2003, 2019, and 2024.',
 '🏅', 2),
('GT3 Class Titles', 12,
 'Drivers'' and Teams'' championships across the European GT Series, Blancpain, and GT World Challenge.',
 '🥇', 3),
('Hybrid Era Wins', 3,
 'Leading the transition to electrified motorsport, Velossa has won three consecutive Hypercar class championships since 2022.',
 '⚡', 4);

-- Overall motorsport stats (hero counters on racing page)
CREATE TABLE motorsport_stats (
  id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stat_label  VARCHAR(40)  NOT NULL,
  stat_value  SMALLINT UNSIGNED NOT NULL,
  description VARCHAR(100) NOT NULL
);

INSERT INTO motorsport_stats (stat_label, stat_value, description) VALUES
('World Championships', 24, 'FIA WEC & GT Series combined'),
('Race Victories',     187, 'Across all categories since 1967'),
('Le Mans Victories',    5, '24 Heures du Mans overall wins'),
('Podium Finishes',    412, 'Top-3 in factory programmes');


-- ============================================================
--  23. RACING TIMELINE  (historical milestones on racing page)
-- ============================================================
CREATE TABLE racing_timeline (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  year        SMALLINT UNSIGNED NOT NULL,
  title       VARCHAR(80)  NOT NULL,
  detail      TEXT         NOT NULL,
  badge_text  VARCHAR(30)  NOT NULL,
  badge_style ENUM('gold','default') NOT NULL DEFAULT 'default',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO racing_timeline (year, title, detail, badge_text, badge_style, sort_order) VALUES
(1967, 'First Factory Entry',
 'The VR-67 GT entered Le Mans for the first time, finishing 4th overall — a remarkable debut for the Modena-born marque.',
 'Debut', 'gold', 1),
(1978, 'Le Mans: First Victory',
 'The VR-78 Stradale swept to an outright victory at La Sarthe, a 1-2 finish that announced Velossa to the world stage.',
 '1st Overall', 'default', 2),
(1989, 'Le Mans: Back-to-Back',
 'A decade later, the VR-89 Corsa defended Velossa''s honour at Le Mans with a dominant pole-to-flag victory.',
 '1st Overall', 'default', 3),
(2003, 'The Hat-Trick',
 'Velossa''s GT programme moved into prototype racing, combining the VR-03 LMP car with a brand new GT championship push — winning both.',
 'Double Win', 'default', 4),
(2019, 'Return to the Top',
 'After a five-year hiatus from prototype racing, the VR-19 LMP1 stormed back to Le Mans and won by a margin of over eight laps.',
 '1st Overall', 'default', 5),
(2022, 'Into the Hypercar Era',
 'Velossa debuted the VR-26 Hypercar under the new FIA regulations — immediately winning the first three rounds of the season.',
 'FIA WEC Champions', 'gold', 6),
(2024, 'Le Mans Centenary Win',
 'On the 100th anniversary of Le Mans, the VR-26 LMH completed a historic 5th overall win, bringing the drivers to tears on the podium.',
 '1st Overall', 'default', 7);


-- ============================================================
--  24. DRIVERS
-- ============================================================
CREATE TABLE drivers (
  id          SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name  VARCHAR(40)  NOT NULL,
  last_name   VARCHAR(40)  NOT NULL,
  nationality VARCHAR(40)  NOT NULL,
  flag_emoji  VARCHAR(10)  NOT NULL,
  car_number  TINYINT UNSIGNED NOT NULL,
  initials    CHAR(3)      NOT NULL,
  role        VARCHAR(60)  NOT NULL,
  biography   TEXT         NOT NULL,
  is_factory  TINYINT(1)   NOT NULL DEFAULT 1,
  season_year SMALLINT UNSIGNED NOT NULL DEFAULT 2026
);

INSERT INTO drivers
  (first_name, last_name, nationality, flag_emoji, car_number, initials, role, biography)
VALUES
('Antonio', 'Lavecchia', 'Italian',    '🇮🇹', 7,  'AL',
 'Lead Hypercar Driver',
 'Three-time WEC champion and two-time Le Mans winner. The cornerstone of Velossa''s factory programme since 2018.'),
('Sophie',  'Roth',      'German',     '🇩🇪', 8,  'SR',
 'Hypercar Driver',
 'A prodigy from the DTM ranks, Sophie''s technical feedback and race craft elevated her to the Hypercar seat in 2023.'),
('Kenji',   'Mori',      'Japanese',   '🇯🇵', 3,  'KM',
 'GT3 Factory Driver',
 'Four-time Super GT champion who brought Velossa''s GT3 programme back to the top of the standings in 2025.'),
('Felipe',  'Cortez',    'Brazilian',  '🇧🇷', 44, 'FC',
 'Academy → Factory Rookie',
 'Graduate of the Velossa GT Academy programme, Felipe''s meteoric rise through GT4 and GT3 earned him a factory contract at 24.');

CREATE TABLE driver_stats (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  driver_id   SMALLINT UNSIGNED NOT NULL,
  stat_key    VARCHAR(20)  NOT NULL,
  stat_value  VARCHAR(10)  NOT NULL COMMENT 'e.g. 47, 3×, 112',
  stat_label  VARCHAR(20)  NOT NULL COMMENT 'e.g. Race Wins',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
);

INSERT INTO driver_stats (driver_id, stat_key, stat_value, stat_label, sort_order) VALUES
-- Lavecchia (#7)
(1, 'race_wins', '47',  'Race Wins', 1),
(1, 'wec_title', '3×',  'WEC Title', 2),
(1, 'podiums',   '112', 'Podiums',   3),
(1, 'le_mans',   '2×',  'Le Mans',   4),
-- Roth (#8)
(2, 'race_wins', '18',  'Race Wins', 1),
(2, 'wec_title', '1×',  'WEC Title', 2),
(2, 'podiums',   '54',  'Podiums',   3),
(2, 'le_mans',   '1×',  'Le Mans',   4),
-- Mori (#3)
(3, 'race_wins', '31',  'Race Wins', 1),
(3, 'sgt_title', '4×',  'SGT Title', 2),
(3, 'podiums',   '78',  'Podiums',   3),
(3, 'gt_wc',     '2×',  'GT WC',     4),
-- Cortez (#44)
(4, 'race_wins', '9',   'Race Wins', 1),
(4, 'gt4_title', '1×',  'GT4 Title', 2),
(4, 'podiums',   '22',  'Podiums',   3),
(4, 'age',       '24',  'Age',       4);


-- ============================================================
--  25. RACE CALENDAR  (2026 season)
-- ============================================================
CREATE TABLE race_calendar (
  id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  round           TINYINT UNSIGNED NOT NULL,
  race_date       VARCHAR(20) NOT NULL COMMENT 'e.g. "2 Mar" or "14–15 Jun"',
  race_name       VARCHAR(80) NOT NULL,
  circuit         VARCHAR(100) NOT NULL,
  series_class    VARCHAR(30) NOT NULL COMMENT 'e.g. WEC · Hypercar',
  season_year     SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO race_calendar
  (round, race_date, race_name, circuit, series_class, sort_order)
VALUES
(1, '2 Mar',     'Qatar 1812KM',       'Lusail International Circuit',           'WEC · Hypercar', 1),
(2, '13 Apr',    '6 Hours of Imola',   'Autodromo Enzo e Dino Ferrari',          'WEC · Hypercar', 2),
(3, '4 May',     'GT WC Brands Hatch', 'Brands Hatch Grand Prix',                'GT WC · GT3',    3),
(4, '14–15 Jun', '24 Heures du Mans',  'Circuit de la Sarthe',                   'WEC · Hypercar', 4),
(5, '20 Jul',    '6 Hours of São Paulo','Autódromo de Interlagos',               'WEC · Hypercar', 5),
(6, '7 Sep',     'GT WC Spa 24H',      'Circuit de Spa-Francorchamps',           'GT WC · GT3',    6),
(7, '5 Oct',     '6 Hours of Fuji',    'Fuji Speedway',                          'WEC · Hypercar', 7),
(8, '19 Oct',    'Petit Le Mans',      'Road Atlanta',                           'WEC · Hypercar', 8),
(9, '16 Nov',    '8 Hours of Bahrain', 'Bahrain International Circuit',          'WEC · Hypercar', 9);

CREATE TABLE race_results (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  calendar_id     SMALLINT UNSIGNED NOT NULL,
  result_type     ENUM('win','podium','upcoming','dnf') NOT NULL,
  position        TINYINT UNSIGNED DEFAULT NULL COMMENT '1, 2, 3 etc.',
  FOREIGN KEY (calendar_id) REFERENCES race_calendar(id) ON DELETE CASCADE
);

INSERT INTO race_results (calendar_id, result_type, position) VALUES
(1, 'win',      1),
(2, 'podium',   2),
(3, 'win',      1),
(4, 'win',      1),
(5, 'podium',   3),
(6, 'upcoming', NULL),
(7, 'upcoming', NULL),
(8, 'upcoming', NULL),
(9, 'upcoming', NULL);


-- ============================================================
--  26. TELEMETRY DATA  (live telemetry display, racing page)
-- ============================================================
CREATE TABLE telemetry_data (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  racing_car_id   SMALLINT UNSIGNED NOT NULL,
  race_event      VARCHAR(80)  NOT NULL COMMENT 'Context race/lap',
  rpm             INT UNSIGNED DEFAULT NULL,
  speed_kmh       SMALLINT UNSIGNED DEFAULT NULL,
  hybrid_kw       SMALLINT UNSIGNED DEFAULT NULL,
  best_lap_time   VARCHAR(15)  DEFAULT NULL,
  FOREIGN KEY (racing_car_id) REFERENCES racing_cars(id)
);

INSERT INTO telemetry_data (racing_car_id, race_event, rpm, speed_kmh, hybrid_kw, best_lap_time)
VALUES (1, 'Le Mans 2024 — Sector 2', 11400, 312, 168, '3:17.843');

CREATE TABLE lap_time_comparisons (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telemetry_id    INT UNSIGNED NOT NULL,
  entry_label     VARCHAR(20) NOT NULL COMMENT 'e.g. VR-26, Average, Rival A',
  lap_time        VARCHAR(15) NOT NULL,
  bar_width_pct   TINYINT UNSIGNED NOT NULL COMMENT '0–100 for bar chart',
  entry_type      ENUM('best','avg','rival') NOT NULL,
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (telemetry_id) REFERENCES telemetry_data(id) ON DELETE CASCADE
);

INSERT INTO lap_time_comparisons (telemetry_id, entry_label, lap_time, bar_width_pct, entry_type, sort_order) VALUES
(1, 'VR-26',   '3:17.843', 100, 'best',   1),
(1, 'Average', '3:19.204',  92, 'avg',    2),
(1, 'Rival A', '3:20.781',  87, 'rival',  3),
(1, 'Rival B', '3:22.019',  83, 'rival',  4);

CREATE TABLE sector_analysis (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telemetry_id    INT UNSIGNED NOT NULL,
  sector_name     VARCHAR(15) NOT NULL,
  sector_time     VARCHAR(15) NOT NULL,
  delta_vs_p2     VARCHAR(10) NOT NULL COMMENT '−0.421 or +0.112',
  is_faster       TINYINT(1)  NOT NULL DEFAULT 1 COMMENT '1 = faster than P2',
  sort_order      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (telemetry_id) REFERENCES telemetry_data(id) ON DELETE CASCADE
);

INSERT INTO sector_analysis (telemetry_id, sector_name, sector_time, delta_vs_p2, is_faster, sort_order) VALUES
(1, 'Sector 1', '42.318',   '−0.421', 1, 1),
(1, 'Sector 2', '1:08.204', '−0.887', 1, 2),
(1, 'Sector 3', '1:27.321', '+0.112', 0, 3),
(1, 'Overall',  '3:17.843', '−1.196', 1, 4);


-- ============================================================
--  27. GT ACADEMY TIERS
-- ============================================================
CREATE TABLE academy_tiers (
  id          SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tier_icon   VARCHAR(10)  NOT NULL,
  title       VARCHAR(60)  NOT NULL,
  description TEXT         NOT NULL,
  price_label VARCHAR(30)  NOT NULL COMMENT 'e.g. From €3,500 or By application',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0
);

INSERT INTO academy_tiers (tier_icon, title, description, price_label, sort_order) VALUES
('🏎️', 'Experience Day',
 'Half-day programme. Drive the SR-900 on a closed circuit with full instructor support, data analysis, and a factory debrief.',
 'From €3,500', 1),
('📊', 'Performance Coaching',
 'Two-day intensive. Telemetry-led coaching, simulator sessions, and video analysis with a factory performance engineer.',
 'From €8,200', 2),
('🏆', 'GT Academy — Full Programme',
 'Annual intake of four drivers. GT4 competition in Year 1, GT3 in Years 2–3. Factory contract for the top graduate.',
 'By application', 3);


-- ============================================================
--  28. CONFIGURATOR OPTIONS  (CTA actions per model)
-- ============================================================
CREATE TABLE configurator_options (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id    SMALLINT UNSIGNED NOT NULL,
  option_type ENUM('exterior_colour','interior_colour','wheel','package','accessory') NOT NULL,
  option_name VARCHAR(80)  NOT NULL,
  price_extra_eur DECIMAL(10,2) NULL DEFAULT 0.00
                  COMMENT '0 = included, >0 = additional cost, NULL = price on application',
  is_default  TINYINT(1) NOT NULL DEFAULT 0,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (model_id) REFERENCES car_models(id) ON DELETE CASCADE
);

INSERT INTO configurator_options (model_id, option_type, option_name, price_extra_eur, is_default, sort_order) VALUES
-- SR-900 Tempesta exterior colours
(1, 'exterior_colour', 'Rosso Inferno (Metallic Red)',        0.00,    1, 1),
(1, 'exterior_colour', 'Grigio Scuro (Dark Grey)',            0.00,    0, 2),
(1, 'exterior_colour', 'Bianco Ghiaccio (Ice White)',         0.00,    0, 3),
(1, 'exterior_colour', 'Nero Assoluto (Absolute Black)',      0.00,    0, 4),
(1, 'exterior_colour', 'Oro Liquido (Liquid Gold – Special)', 8500.00, 0, 5),
-- SR-900 interior
(1, 'interior_colour', 'Nero Pieno (Full Black)',             0.00,    1, 1),
(1, 'interior_colour', 'Crema Naturale (Cream Natural)',      2200.00, 0, 2),
(1, 'interior_colour', 'Rosso Sport (Racing Red Stitching)',  3500.00, 0, 3),
-- SR-900 wheels
(1, 'wheel',           '21" Forged Monoblock – Dark',        0.00,    1, 1),
(1, 'wheel',           '21" Forged Monoblock – Polished',    1800.00, 0, 2),
(1, 'wheel',           '21" Carbon Fibre Centre-Lock',       9500.00, 0, 3),
-- SR-900 packages
(1, 'package',         'Carbon Pack (Full Exterior)',        22000.00, 0, 1),
(1, 'package',         'Track Pack (Roll Harness + Camera)', 14000.00, 0, 2),
(1, 'package',         'Atelier Bespoke (Fully Custom)',     NULL,     0, 3);


-- ============================================================
--  29. FOOTER NAVIGATION COLUMNS
-- ============================================================
CREATE TABLE footer_columns (
  id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  heading     VARCHAR(30) NOT NULL,
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0
);

CREATE TABLE footer_links (
  id          SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  column_id   TINYINT UNSIGNED NOT NULL,
  label       VARCHAR(50)  NOT NULL,
  href        VARCHAR(100) NOT NULL DEFAULT '#',
  sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (column_id) REFERENCES footer_columns(id) ON DELETE CASCADE
);

INSERT INTO footer_columns (heading, sort_order) VALUES
('Models',     1),
('Experience', 2),
('Company',    3);

INSERT INTO footer_links (column_id, label, href, sort_order) VALUES
-- Models
(1, 'SR-900 Tempesta',    '#', 1),
(1, 'VX-750 Aquila',      '#', 2),
(1, 'EV-X Fulmine',       '#', 3),
(1, 'GT-500 Veltro',      '#', 4),
(1, 'RS-Corsa Edition',   '#', 5),
(1, 'SR-900 Spyder',      '#', 6),
-- Experience
(2, 'Test Drive',         '#', 1),
(2, 'Configurator',       '#', 2),
(2, 'Velossa Racing',     'velossa-racing.html', 3),
(2, 'Events',             '#', 4),
-- Company
(3, 'Heritage',           'velossa-heritage.html', 1),
(3, 'Atelier',            '#', 2),
(3, 'News',               '#', 3),
(3, 'Careers',            '#', 4);


-- ============================================================
--  VIEWS  (commonly queried aggregations)
-- ============================================================

-- Full model summary (most common query)
CREATE OR REPLACE VIEW v_model_summary AS
SELECT
  m.id,
  m.model_code,
  m.model_name,
  m.subtitle,
  c.slug           AS category_slug,
  c.label          AS category_label,
  m.model_year,
  m.model_type_label,
  m.tagline,
  m.cta_label,
  m.base_price_eur,
  m.is_featured,
  m.is_new,
  m.is_sold_out,
  m.limited_units,
  s.power_hp,
  s.accel_0_100_s,
  s.top_speed_kmh,
  s.max_rpm,
  s.dry_weight_kg,
  ci.file_path     AS card_image_path,
  ci.alt_text      AS card_image_alt,
  bi.file_path     AS bg_image_path
FROM car_models m
JOIN car_categories c ON c.id = m.category_id
JOIN model_specs    s ON s.model_id = m.id
JOIN images        ci ON ci.id = m.card_image_id
LEFT JOIN images   bi ON bi.id = m.bg_image_id
ORDER BY m.sort_order;

-- Race results with calendar data
CREATE OR REPLACE VIEW v_race_calendar AS
SELECT
  rc.round,
  rc.race_date,
  rc.race_name,
  rc.circuit,
  rc.series_class,
  rr.result_type,
  rr.position
FROM race_calendar rc
JOIN race_results rr ON rr.calendar_id = rc.id
ORDER BY rc.sort_order;

-- Driver profiles with all stats as JSON-like rows
CREATE OR REPLACE VIEW v_driver_profiles AS
SELECT
  d.id,
  d.car_number,
  CONCAT(d.first_name, ' ', d.last_name) AS full_name,
  d.nationality,
  d.flag_emoji,
  d.initials,
  d.role,
  d.biography,
  ds.stat_key,
  ds.stat_value,
  ds.stat_label
FROM drivers d
JOIN driver_stats ds ON ds.driver_id = d.id
ORDER BY d.car_number, ds.sort_order;

-- Heritage timeline with images
CREATE OR REPLACE VIEW v_heritage_timeline AS
SELECT
  hm.year,
  hm.title,
  hm.description,
  hm.is_full_width,
  i.file_path  AS image_path,
  i.alt_text   AS image_alt
FROM heritage_milestones hm
LEFT JOIN images i ON i.id = hm.image_id
ORDER BY hm.sort_order;


-- ============================================================
--  END OF SCHEMA
--  Tables : 38
--  Views  :  4
--  Rows   : ~350 seed records
-- ============================================================




-- New Tables

-- ============================================================
--  VELOSSA — Add customers & purchases tables
--  Run this against your existing velossa_db
--  Compatible with the velossa_database.sql schema
-- ============================================================

USE velossa_db;

-- ============================================================
--  CUSTOMERS
-- ============================================================
CREATE TABLE IF NOT EXISTS customers (
  id            INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
  first_name    VARCHAR(60)     NOT NULL,
  last_name     VARCHAR(60)     NOT NULL,
  email         VARCHAR(180)    NOT NULL,
  phone         VARCHAR(30)     DEFAULT NULL,
  country       VARCHAR(80)     DEFAULT NULL,
  city          VARCHAR(80)     DEFAULT NULL,
  address       VARCHAR(255)    DEFAULT NULL,
  created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_email (email)
) COMMENT='Registered buyers who have submitted a purchase request.';

-- ============================================================
--  PURCHASES
-- ============================================================
CREATE TABLE IF NOT EXISTS purchases (
  id                  INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
  customer_id         INT UNSIGNED    NOT NULL,
  model_id            SMALLINT UNSIGNED NOT NULL,
  purchase_price_eur  DECIMAL(12,2)   NOT NULL  COMMENT 'Base + selected options at time of order',
  status              ENUM(
                        'pending',    -- submitted, awaiting specialist contact
                        'confirmed',  -- specialist confirmed, deposit received
                        'production', -- in production at the atelier
                        'delivered',  -- car delivered to customer
                        'cancelled'   -- order cancelled
                      ) NOT NULL DEFAULT 'pending',
  notes               TEXT            DEFAULT NULL  COMMENT 'Config summary + customer notes',
  purchased_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,

  CONSTRAINT fk_purchase_customer
    FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  CONSTRAINT fk_purchase_model
    FOREIGN KEY (model_id) REFERENCES car_models (id)
    ON DELETE RESTRICT ON UPDATE CASCADE,

  KEY idx_purchase_status      (status),
  KEY idx_purchase_model       (model_id),
  KEY idx_purchase_customer    (customer_id),
  KEY idx_purchase_date        (purchased_at)
) COMMENT='Each row = one purchase request submitted via velossa-buy.php.';

-- ============================================================
--  OPTIONAL: Quick-view for the admin panel
-- ============================================================
CREATE OR REPLACE VIEW v_purchase_summary AS
SELECT
  p.id                            AS purchase_id,
  CONCAT('VLS-', YEAR(p.purchased_at), '-',
         LPAD(p.id, 5, '0'))      AS reference_number,
  CONCAT(c.first_name, ' ',
         c.last_name)             AS customer_name,
  c.email                         AS customer_email,
  c.country                       AS customer_country,
  m.model_name,
  m.model_code,
  p.purchase_price_eur,
  p.status,
  p.notes,
  p.purchased_at,
  p.updated_at
FROM purchases p
JOIN customers  c ON c.id = p.customer_id
JOIN car_models m ON m.id = p.model_id
ORDER BY p.purchased_at DESC;

-- new column for customers
ALTER TABLE customers
  ADD COLUMN profile_picture VARCHAR(300) DEFAULT NULL
    COMMENT 'Relative path to uploaded profile image, e.g. uploads/profile_pictures/customer_1_1234567890.jpg'
  AFTER address;

ALTER TABLE customers
  ADD COLUMN password_hash VARCHAR(255) NOT NULL DEFAULT ''
    COMMENT 'bcrypt hash via password_hash()'
  AFTER profile_picture;
  
-- New table for staff members (for internal use, not customers)

CREATE TABLE IF NOT EXISTS staff (
  id               INT UNSIGNED    AUTO_INCREMENT PRIMARY KEY,
  first_name       VARCHAR(60)     NOT NULL,
  last_name        VARCHAR(60)     NOT NULL,
  email            VARCHAR(180)    NOT NULL,
  phone            VARCHAR(30)     DEFAULT NULL,
  role             VARCHAR(80)     NOT NULL  COMMENT 'e.g. Atelier Engineer, Sales Specialist',
  department       ENUM(
                     'engineering',
                     'design',
                     'sales',
                     'racing',
                     'marketing',
                     'operations',
                     'executive'
                   ) NOT NULL DEFAULT 'operations',
  hire_date        DATE            NOT NULL,
  salary_eur       DECIMAL(10,2)   DEFAULT NULL,
  is_active        TINYINT(1)      NOT NULL DEFAULT 1,
  profile_picture  VARCHAR(300)    DEFAULT NULL
                   COMMENT 'Relative path, e.g. uploads/staff/staff_1.jpg',
  password_hash    VARCHAR(255)    NOT NULL DEFAULT ''
                   COMMENT 'bcrypt hash via password_hash()',
  created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                   ON UPDATE CURRENT_TIMESTAMP,

  UNIQUE KEY uq_staff_email (email),
  KEY idx_staff_department  (department),
  KEY idx_staff_active      (is_active)
) COMMENT='Velossa S.p.A. internal staff registry.';



-- ============================================================
--  END
-- ============================================================