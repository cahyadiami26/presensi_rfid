-- =====================================================================
-- HadirQu — Skema Database MySQL / MariaDB
-- Sistem Presensi RFID Multi-Group
-- Import file ini via phpMyAdmin atau: mysql -u root -p < hadirqu.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS hadirqu
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hadirqu;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS wa_notifications;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS card_changes;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS terminals;
DROP TABLE IF EXISTS members;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS app_groups;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Group / Institusi
-- ---------------------------------------------------------------------
CREATE TABLE app_groups (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                VARCHAR(100)  NOT NULL,
  address             VARCHAR(255)  DEFAULT NULL,
  phone               VARCHAR(30)   DEFAULT NULL,
  email               VARCHAR(100)  DEFAULT NULL,
  logo                VARCHAR(255)  DEFAULT NULL,
  jam_masuk           TIME          NOT NULL DEFAULT '08:00:00',
  jam_pulang          TIME          NOT NULL DEFAULT '17:00:00',
  toleransi_terlambat SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  is_active           TINYINT(1)    NOT NULL DEFAULT 1,
  created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Users (superadmin & admin group)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  DEFAULT NULL,
  username      VARCHAR(50)   NOT NULL UNIQUE,
  password_hash VARCHAR(255)  NOT NULL,
  name          VARCHAR(100)  NOT NULL,
  email         VARCHAR(100)  DEFAULT NULL,
  phone         VARCHAR(30)   DEFAULT NULL,
  role          ENUM('superadmin','admin') NOT NULL DEFAULT 'admin',
  api_token     VARCHAR(64)   DEFAULT NULL UNIQUE,
  last_login    DATETIME      DEFAULT NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Anggota / Karyawan per group
-- ---------------------------------------------------------------------
CREATE TABLE members (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  NOT NULL,
  employee_code VARCHAR(30)   DEFAULT NULL,
  name          VARCHAR(100)  NOT NULL,
  address       VARCHAR(255)  DEFAULT NULL,
  phone         VARCHAR(30)   DEFAULT NULL,
  email         VARCHAR(100)  DEFAULT NULL,
  position      VARCHAR(60)   DEFAULT NULL,
  division      VARCHAR(60)   DEFAULT NULL,
  rfid1         VARCHAR(30)   DEFAULT NULL,
  rfid2         VARCHAR(30)   DEFAULT NULL,
  photo         VARCHAR(255)  DEFAULT NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_rfid1 (group_id, rfid1),
  UNIQUE KEY uniq_rfid2 (group_id, rfid2),
  KEY idx_members_group (group_id),
  CONSTRAINT fk_members_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Terminal presensi (ESP32)
-- ---------------------------------------------------------------------
CREATE TABLE terminals (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id     INT UNSIGNED  NOT NULL,
  hwid         CHAR(4)       NOT NULL UNIQUE,
  name         VARCHAR(100)  NOT NULL,
  location     VARCHAR(150)  DEFAULT NULL,
  ip_address   VARCHAR(45)   DEFAULT NULL,
  firmware_ver VARCHAR(20)   DEFAULT NULL,
  last_seen    DATETIME      DEFAULT NULL,
  is_active    TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_terminals_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Log kehadiran (IMMUTABLE — hanya INSERT, simpan snapshot rfid + nama)
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id    INT UNSIGNED  NOT NULL,
  member_id   INT UNSIGNED  NOT NULL,
  terminal_id INT UNSIGNED  DEFAULT NULL,
  hwid        CHAR(4)       DEFAULT NULL,
  rfid        VARCHAR(30)   NOT NULL,
  member_name VARCHAR(100)  NOT NULL,
  tap_date    DATE          NOT NULL,
  tap_time    DATETIME      NOT NULL,
  tap_type    ENUM('masuk','pulang') NOT NULL,
  status      ENUM('hadir','terlambat','pulang_cepat','lembur') NOT NULL DEFAULT 'hadir',
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_tap (member_id, tap_date, tap_type),
  KEY idx_att_group_date (group_id, tap_date),
  KEY idx_att_member_date (member_id, tap_date),
  CONSTRAINT fk_att_group  FOREIGN KEY (group_id)  REFERENCES app_groups(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_member FOREIGN KEY (member_id) REFERENCES members(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Riwayat perubahan kartu (append-only)
-- ---------------------------------------------------------------------
CREATE TABLE card_changes (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id        INT UNSIGNED  NOT NULL,
  member_id       INT UNSIGNED  NOT NULL,
  member_name     VARCHAR(100)  NOT NULL,
  slot            ENUM('rfid1','rfid2') NOT NULL,
  old_rfid        VARCHAR(30)   DEFAULT NULL,
  new_rfid        VARCHAR(30)   DEFAULT NULL,
  reason          VARCHAR(255)  DEFAULT NULL,
  changed_by      INT UNSIGNED  DEFAULT NULL,
  changed_by_name VARCHAR(100)  DEFAULT NULL,
  created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Log aktivitas sistem (IMMUTABLE / append-only)
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED  DEFAULT NULL,
  username   VARCHAR(50)   DEFAULT NULL,
  group_id   INT UNSIGNED  DEFAULT NULL,
  action     VARCHAR(50)   NOT NULL,
  entity     VARCHAR(50)   NOT NULL,
  entity_id  VARCHAR(30)   DEFAULT NULL,
  detail     LONGTEXT      DEFAULT NULL,
  ip_address VARCHAR(45)   DEFAULT NULL,
  user_agent VARCHAR(255)  DEFAULT NULL,
  created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_group (group_id),
  KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Pengaturan (global & per group)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  DEFAULT NULL,
  setting_key   VARCHAR(50)   NOT NULL,
  setting_value TEXT          DEFAULT NULL,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_setting (group_id, setting_key),
  CONSTRAINT fk_settings_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Log pengiriman WhatsApp (append-only)
-- ---------------------------------------------------------------------
CREATE TABLE wa_notifications (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id   INT UNSIGNED  NOT NULL,
  member_id  INT UNSIGNED  DEFAULT NULL,
  phone      VARCHAR(30)   NOT NULL,
  template   VARCHAR(50)   DEFAULT NULL,
  message    TEXT          NOT NULL,
  status     ENUM('sent','failed','queued') NOT NULL DEFAULT 'queued',
  response   TEXT          DEFAULT NULL,
  created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wa_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- DATA AWAL (SEED)
-- =====================================================================

-- Superadmin
INSERT INTO users (id, group_id, username, password_hash, name, email, phone, role, api_token, is_active) VALUES
  (1, NULL, 'superadmin', '$2y$12$mI4SZ9D8okxJHGYXER67O.dRds9kbu/MhzZU7Wl/bHvejowqC2jPq', 'Superadmin', 'superadmin@hadirqu.id', '08110000001', 'superadmin', '0ee1eb15101494b98fb3fa08359c87d6a7ce371cd0bffd8c549552727e0cbf40', 1);

-- Group demo
INSERT INTO app_groups (id, name, address, phone, email, logo, jam_masuk, jam_pulang, toleransi_terlambat, is_active, created_at, updated_at) VALUES
  (1, 'PT Maju Jaya', 'Jl. Industri Raya No. 1, Bandar Lampung', '0721-555-1234', 'info@ptmajujaya.co.id', NULL, '08:00:00', '17:00:00', 15, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00');

-- Admin group demo
INSERT INTO users (id, group_id, username, password_hash, name, email, phone, role, api_token, is_active) VALUES
  (2, 1, 'admin.demo', '$2y$12$E8C3resLVTrbERYf6SV6SuZwiGdBu06rqoBnDMhHEx6ay98d/O7AC', 'Admin Demo', 'admin@ptmajujaya.co.id', '08110000002', 'admin', 'b90faedd6d0e37ca1a3558507c09fc600b83c97de0d5542fc0e49434e0b3a008', 1);

-- Anggota demo
INSERT INTO members (id, group_id, employee_code, name, address, phone, email, position, division, rfid1, rfid2, photo, is_active, created_at, updated_at) VALUES
  (1, 1, 'EMP-001', 'Budi Santoso', 'Jl. P. Diponegoro No. 12, Bandar Lampung', '081277889901', 'budi@ptmajujaya.co.id', 'Operator', 'Produksi', '04A1B2C3D4', NULL, NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00'),
  (2, 1, 'EMP-002', 'Siti Aminah', 'Jl. Kartini No. 5, Bandar Lampung', '081277889902', 'siti@ptmajujaya.co.id', 'Staff HRD', 'HRD', '04B2C3D4E5', NULL, NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00'),
  (3, 1, 'EMP-003', 'Agus Wijaya', 'Jl. A. Yani No. 21, Bandar Lampung', '081277889903', 'agus@ptmajujaya.co.id', 'Supervisor', 'Produksi', '04C3D4E5F6', NULL, NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00'),
  (4, 1, 'EMP-004', 'Dewi Lestari', 'Jl. R.A. Kartini No. 9, Bandar Lampung', '081277889904', 'dewi@ptmajujaya.co.id', 'Admin', 'Keuangan', '04D4E5F6A7', '04D4E5F6B8', NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00'),
  (5, 1, 'EMP-005', 'Rudi Hartono', 'Jl. Gajah Mada No. 33, Bandar Lampung', '081277889905', 'rudi@ptmajujaya.co.id', 'Teknisi', 'Maintenance', '04E5F6A7B8', NULL, NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00'),
  (6, 1, 'EMP-006', 'Maya Sari', 'Jl. Wolter Monginsidi No. 7, Bandar Lampung', '081277889906', 'maya@ptmajujaya.co.id', 'Kasir', 'Keuangan', '04F6A7B8C9', NULL, NULL, 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00');

-- Terminal demo
INSERT INTO terminals (id, group_id, hwid, name, location, ip_address, firmware_ver, last_seen, is_active, created_at, updated_at) VALUES
  (1, 1, 'A1B2', 'Terminal Pintu Utama', 'Lobi Utama', '192.168.1.50', '1.0.0', '2026-12-07 07:52:11', 1, '2026-11-20 08:00:00', '2026-11-20 08:00:00');

-- Pengaturan WhatsApp group demo
INSERT INTO settings (group_id, setting_key, setting_value) VALUES
  (1, 'wa_enabled', '0'),
  (1, 'fonnte_token', ''),
  (1, 'wa_template_masuk', 'Halo {nama}, presensi MASUK Anda pada {tanggal} pukul {jam} tercatat ({status}). Salam, {group}'),
  (1, 'wa_template_pulang', 'Halo {nama}, presensi PULANG Anda pada {tanggal} pukul {jam} tercatat. Terima kasih, {group}'),
  (1, 'wa_template_terlambat', 'Halo {nama}, Anda tercatat TERLAMBAT hadir pada {tanggal} pukul {jam}. Mohon perhatikan jam masuk. Salam, {group}');

-- Contoh data kehadiran (2026-12-01 s/d 2026-12-07)
INSERT INTO attendance (group_id, member_id, terminal_id, hwid, rfid, member_name, tap_date, tap_time, tap_type, status) VALUES
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-01', '2026-12-01 07:50:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-01', '2026-12-01 17:05:00', 'pulang', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-01', '2026-12-01 07:55:00', 'masuk', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-01', '2026-12-01 17:10:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-01', '2026-12-01 07:45:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-01', '2026-12-01 17:30:00', 'pulang', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-01', '2026-12-01 07:58:00', 'masuk', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-01', '2026-12-01 17:15:00', 'pulang', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-01', '2026-12-01 08:05:00', 'masuk', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-01', '2026-12-01 17:00:00', 'pulang', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-01', '2026-12-01 07:52:00', 'masuk', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-01', '2026-12-01 17:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-02', '2026-12-02 07:50:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-02', '2026-12-02 17:05:00', 'pulang', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-02', '2026-12-02 08:25:00', 'masuk', 'terlambat'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-02', '2026-12-02 17:10:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-02', '2026-12-02 07:45:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-02', '2026-12-02 17:30:00', 'pulang', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-02', '2026-12-02 07:58:00', 'masuk', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-02', '2026-12-02 17:15:00', 'pulang', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-02', '2026-12-02 08:05:00', 'masuk', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-02', '2026-12-02 17:00:00', 'pulang', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-02', '2026-12-02 07:52:00', 'masuk', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-02', '2026-12-02 17:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-03', '2026-12-03 07:50:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-03', '2026-12-03 17:05:00', 'pulang', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-03', '2026-12-03 07:55:00', 'masuk', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-03', '2026-12-03 17:10:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-03', '2026-12-03 07:45:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-03', '2026-12-03 17:30:00', 'pulang', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-03', '2026-12-03 07:58:00', 'masuk', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-03', '2026-12-03 17:15:00', 'pulang', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-03', '2026-12-03 08:05:00', 'masuk', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-03', '2026-12-03 17:00:00', 'pulang', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-03', '2026-12-03 08:20:00', 'masuk', 'terlambat'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-03', '2026-12-03 17:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-04', '2026-12-04 07:50:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-04', '2026-12-04 17:05:00', 'pulang', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-04', '2026-12-04 07:55:00', 'masuk', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-04', '2026-12-04 17:10:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-04', '2026-12-04 07:45:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-04', '2026-12-04 17:30:00', 'pulang', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-04', '2026-12-04 07:58:00', 'masuk', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-04', '2026-12-04 16:30:00', 'pulang', 'pulang_cepat'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-04', '2026-12-04 08:05:00', 'masuk', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-04', '2026-12-04 17:00:00', 'pulang', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-04', '2026-12-04 07:52:00', 'masuk', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-04', '2026-12-04 17:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-05', '2026-12-05 08:02:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-05', '2026-12-05 12:05:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-05', '2026-12-05 08:02:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-05', '2026-12-05 12:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-06', '2026-12-06 08:02:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-06', '2026-12-06 12:05:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-06', '2026-12-06 08:02:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-06', '2026-12-06 12:05:00', 'pulang', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-07', '2026-12-07 07:50:00', 'masuk', 'hadir'),
  (1, 1, 1, 'A1B2', '04A1B2C3D4', 'Budi Santoso', '2026-12-07', '2026-12-07 17:05:00', 'pulang', 'hadir'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-07', '2026-12-07 08:25:00', 'masuk', 'terlambat'),
  (1, 2, 1, 'A1B2', '04B2C3D4E5', 'Siti Aminah', '2026-12-07', '2026-12-07 17:10:00', 'pulang', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-07', '2026-12-07 07:45:00', 'masuk', 'hadir'),
  (1, 3, 1, 'A1B2', '04C3D4E5F6', 'Agus Wijaya', '2026-12-07', '2026-12-07 17:30:00', 'pulang', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-07', '2026-12-07 07:58:00', 'masuk', 'hadir'),
  (1, 4, 1, 'A1B2', '04D4E5F6A7', 'Dewi Lestari', '2026-12-07', '2026-12-07 17:15:00', 'pulang', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-07', '2026-12-07 08:05:00', 'masuk', 'hadir'),
  (1, 5, 1, 'A1B2', '04E5F6A7B8', 'Rudi Hartono', '2026-12-07', '2026-12-07 17:00:00', 'pulang', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-07', '2026-12-07 07:52:00', 'masuk', 'hadir'),
  (1, 6, 1, 'A1B2', '04F6A7B8C9', 'Maya Sari', '2026-12-07', '2026-12-07 17:05:00', 'pulang', 'hadir');

-- Contoh log aktivitas
INSERT INTO activity_logs (user_id, username, group_id, action, entity, entity_id, detail, ip_address, created_at) VALUES
  (1, 'superadmin', NULL, 'create', 'group', '1', '{"name":"PT Maju Jaya"}', '127.0.0.1', '2026-11-20 08:00:00'),
  (1, 'superadmin', NULL, 'create', 'user', '2', '{"username":"admin.demo","role":"admin"}', '127.0.0.1', '2026-11-20 08:05:00'),
  (2, 'admin.demo', 1, 'create', 'terminal', '1', '{"hwid":"A1B2","name":"Terminal Pintu Utama"}', '127.0.0.1', '2026-11-20 08:10:00');
