-- ===========================================================================
-- BC BildungsCenter Cologne — Datenbank-Schema
-- Für Laragon (MySQL 5.7+ / MariaDB 10.3+) und Strato Shared Hosting
-- ===========================================================================
-- LOKAL (Laragon):
--   1) phpMyAdmin öffnen → links neue DB "bc_schweiss" anlegen (utf8mb4)
--   2) Die neue DB auswählen → Reiter "SQL" → diese Datei einfügen → "OK"
--      (oder Reiter "Importieren" → Datei wählen → "OK")
--
-- STRATO / PRODUKTION:
--   1) Im Strato-Panel ist die Datenbank "dbs15721274" bereits angelegt
--   2) phpMyAdmin öffnen → "dbs15721274" ist schon links ausgewählt
--   3) Reiter "Importieren" → diese Datei wählen → "OK"
--   → Die CREATE DATABASE und USE Zeilen unten sind auskommentiert,
--      weil Strato-Shared-User keine neuen DBs anlegen dürfen.
-- ===========================================================================

-- CREATE DATABASE IF NOT EXISTS bc_schweiss
--   CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE bc_schweiss;

-- Tabellen in umgekehrter Abhängigkeits-Reihenfolge löschen
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS employee_certificates;
DROP TABLE IF EXISTS employee_enrollments;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS certificates;
DROP TABLE IF EXISTS materials;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS modules;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ===========================================================================
-- USERS — Authentifizierungs-Tabelle (Teilnehmende, Unternehmen, Admin)
--
-- Workflow für Admin-Accounts:
--   1) Person registriert sich normal über register.php (als participant
--      oder company).
--   2) Admin (oder direkt in phpMyAdmin) ändert das ENUM-Feld user_type
--      auf 'admin' — Dropdown zeigt automatisch alle drei Rollen.
--   Alternativ: über die UI in admin-user.php → „Rolle ▾ Speichern".
-- ===========================================================================
CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_type ENUM('participant','company','admin') NOT NULL DEFAULT 'participant',
  email VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  -- Felder für Teilnehmende + Admin
  firstname VARCHAR(100) NULL,
  lastname VARCHAR(100) NULL,
  -- Felder für Unternehmen
  company_name VARCHAR(200) NULL,
  contact_person VARCHAR(150) NULL,
  phone VARCHAR(50) NULL,
  -- Gemeinsam
  language CHAR(2) NOT NULL DEFAULT 'de',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  agb_accepted TINYINT(1) NOT NULL DEFAULT 0,
  agb_accepted_at TIMESTAMP NULL,
  -- Interne Admin-Notiz (nur sichtbar im Admin-Bereich)
  internal_note TEXT NULL,
  -- Audit
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email),
  KEY idx_user_type (user_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- PASSWORD_RESETS — Passwort-vergessen-Tokens
-- ===========================================================================
CREATE TABLE password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(255) NOT NULL,
  token VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at TIMESTAMP NOT NULL,
  used_at TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_email (email),
  KEY idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- MODULES — Master-Liste M1-M6
-- ===========================================================================
CREATE TABLE modules (
  id VARCHAR(8) NOT NULL,
  iso_code VARCHAR(30) NULL,
  name_de VARCHAR(150) NOT NULL,
  name_en VARCHAR(150) NULL,
  name_tr VARCHAR(150) NULL,
  name_ru VARCHAR(150) NULL,
  name_ar VARCHAR(150) NULL,
  name_fr VARCHAR(150) NULL,
  name_es VARCHAR(150) NULL,
  duration_weeks_ft INT NULL,
  duration_weeks_pt INT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- ENROLLMENTS — Teilnehmer × Modul mit Fortschritt
-- ===========================================================================
CREATE TABLE enrollments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  module_id VARCHAR(8) NOT NULL,
  status ENUM('planned','active','completed','cancelled') NOT NULL DEFAULT 'planned',
  progress_percent INT NOT NULL DEFAULT 0,
  start_date DATE NULL,
  expected_end_date DATE NULL,
  completed_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_module (module_id),
  CONSTRAINT fk_enr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- EVENTS — Termine im Stundenplan
-- ===========================================================================
CREATE TABLE events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  module_id VARCHAR(8) NULL,
  event_date DATE NOT NULL,
  start_time TIME NULL,
  end_time TIME NULL,
  event_type ENUM('theory','practice','exam') NOT NULL DEFAULT 'theory',
  title VARCHAR(200) NOT NULL,
  subtitle VARCHAR(200) NULL,
  location VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_date (user_id, event_date),
  CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- MATERIALS — Lernmaterialien-Downloads
-- ===========================================================================
CREATE TABLE materials (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  module_id VARCHAR(8) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description VARCHAR(300) NULL,
  file_path VARCHAR(500) NOT NULL,
  file_type VARCHAR(20) NOT NULL DEFAULT 'pdf',
  file_size_kb INT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_module (module_id),
  CONSTRAINT fk_mat_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- CERTIFICATES — Zertifikate je Teilnehmer
-- ===========================================================================
CREATE TABLE certificates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  module_id VARCHAR(8) NULL,
  cert_type ENUM('completion','tuv','other') NOT NULL DEFAULT 'completion',
  title VARCHAR(200) NOT NULL,
  norm_ref VARCHAR(100) NULL,
  issued_date DATE NULL,
  valid_until DATE NULL,
  status ENUM('issued','pending','expired') NOT NULL DEFAULT 'pending',
  file_path VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  CONSTRAINT fk_cert_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- EMPLOYEES — Mitarbeitende einer Firma (Firmen-Konten verwalten ihre Mitarbeiter)
-- ===========================================================================
CREATE TABLE employees (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_user_id INT UNSIGNED NOT NULL,
  firstname VARCHAR(100) NOT NULL,
  lastname VARCHAR(100) NOT NULL,
  email VARCHAR(255) NULL,
  role VARCHAR(150) NULL,
  hire_date DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company (company_user_id),
  CONSTRAINT fk_emp_company FOREIGN KEY (company_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- EMPLOYEE_ENROLLMENTS — Mitarbeiter × Modul
-- ===========================================================================
CREATE TABLE employee_enrollments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id INT UNSIGNED NOT NULL,
  module_id VARCHAR(8) NOT NULL,
  status ENUM('planned','active','exam','completed','cancelled') NOT NULL DEFAULT 'planned',
  progress_percent INT NOT NULL DEFAULT 0,
  start_date DATE NULL,
  expected_end_date DATE NULL,
  completed_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_employee (employee_id),
  CONSTRAINT fk_eenr_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT fk_eenr_mod FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- EMPLOYEE_CERTIFICATES — Zertifikate je Mitarbeiter
-- ===========================================================================
CREATE TABLE employee_certificates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id INT UNSIGNED NOT NULL,
  cert_type ENUM('completion','tuv','other') NOT NULL DEFAULT 'tuv',
  title VARCHAR(200) NOT NULL,
  norm_ref VARCHAR(100) NULL,
  issued_date DATE NULL,
  valid_until DATE NULL,
  status ENUM('valid','expiring','expired') NOT NULL DEFAULT 'valid',
  file_path VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_employee (employee_id),
  CONSTRAINT fk_ecert_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- BOOKINGS — Schulungs-Buchungen einer Firma
-- ===========================================================================
CREATE TABLE bookings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_user_id INT UNSIGNED NOT NULL,
  module_id VARCHAR(8) NOT NULL,
  participant_count INT NOT NULL DEFAULT 1,
  start_date DATE NULL,
  end_date DATE NULL,
  status ENUM('requested','confirmed','running','completed','cancelled') NOT NULL DEFAULT 'requested',
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_company (company_user_id),
  CONSTRAINT fk_book_company FOREIGN KEY (company_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_book_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- INVOICES — Rechnungen je Firma
-- ===========================================================================
CREATE TABLE invoices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_user_id INT UNSIGNED NOT NULL,
  invoice_number VARCHAR(50) NOT NULL,
  description VARCHAR(300) NOT NULL,
  amount_eur DECIMAL(10,2) NOT NULL,
  issue_date DATE NOT NULL,
  due_date DATE NULL,
  paid_date DATE NULL,
  status ENUM('open','paid','overdue','cancelled') NOT NULL DEFAULT 'open',
  file_path VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoice_number (invoice_number),
  KEY idx_company (company_user_id),
  CONSTRAINT fk_inv_company FOREIGN KEY (company_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===========================================================================
-- SEED DATA — Module M1-M6
-- ===========================================================================
INSERT INTO modules (id, iso_code, name_de, name_en, name_tr, name_ru, name_ar, name_fr, name_es, sort_order) VALUES
('M1', NULL,             'Grundlagen Schweißtechnik',      'Welding fundamentals',         'Kaynak temelleri',          'Основы сварки',                'أساسيات اللحام',       'Fondamentaux du soudage',           'Fundamentos de soldadura',         1),
('M2', 'ISO 4063 · 111', 'Lichtbogenhand (E-Hand)',        'Manual arc (E-Hand)',          'Manuel ark (E-Hand)',       'Ручная дуговая (E-Hand)',      'القوس اليدوي',         'Arc manuel (E-Hand)',                'Arco manual (E-Hand)',             2),
('M3', 'ISO 4063 · 135', 'Metallaktivgas (MAG)',           'MAG welding',                  'MAG kaynağı',               'MAG-сварка',                   'لحام MAG',             'Soudage MAG',                        'Soldadura MAG',                    3),
('M4', 'ISO 4063 · 141', 'Wolframinertgas (WIG)',          'TIG welding',                  'WIG kaynağı',               'WIG-сварка',                   'لحام WIG',             'Soudage TIG',                        'Soldadura TIG',                    4),
('M5', NULL,             'TÜV-Prüfungsvorbereitung',       'TÜV exam preparation',         'TÜV sınav hazırlığı',       'Подготовка к TÜV',             'التحضير لامتحان TÜV',  'Préparation examen TÜV',             'Preparación examen TÜV',           5),
('M6', NULL,             'Berufsbezogene Sprachförderung', 'Job-related language support', 'Mesleğe yönelik dil desteği','Профессиональная языковая поддержка','دعم لغوي مهني','Soutien linguistique professionnel','Apoyo lingüístico profesional',  6);

-- ===========================================================================
-- Hinweis: Die users-Tabelle ist zunächst leer.
-- Die ersten Konten erstellst du über register.php in deinem Browser.
-- Demo-Konten werden NICHT vorab eingefügt, da Passwort-Hashes nur
-- mit PHP password_hash() korrekt erzeugt werden (bcrypt).
-- ===========================================================================
