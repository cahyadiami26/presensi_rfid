# HadirQu — Rancangan Proyek (projects.md)

> Sistem Presensi RFID Multi-Group / Multi-Institusi
> Dokumen ini adalah rancangan acuan (blueprint) proyek HadirQu.

---

## 1. Deskripsi Singkat

**HadirQu** adalah aplikasi web presensi (pencatatan kehadiran) berbasis kartu RFID
dengan terminal presensi DIY (ESP32 + LCD 20x4 + RC522). Sistem bersifat
**multi-group/multi-institusi**: satu instalasi server dapat melayani banyak
group (sekolah, kantor, pabrik, dsb) yang datanya terisolasi per group.

| Aspek            | Teknologi                                              |
|------------------|--------------------------------------------------------|
| Backend Web      | PHP Native (tanpa framework), PHP 7.4+ / 8.x           |
| Database         | MySQL / MariaDB (PDO)                                  |
| Laporan PDF      | domPDF — diinstal **manual tanpa Composer**            |
| Notifikasi WA    | Fonnte API (`https://api.fonnte.com/send`)             |
| Terminal Presensi| ESP32 + MFRC522 + LCD I2C 20x4 + Buzzer (Arduino IDE)  |
| API Mobile       | REST API v1 (JSON) untuk aplikasi Android              |
| UI               | Clean, elegan, intuitif — referensi template **Azia**  |

---

## 2. Arsitektur Sistem

```
                          +---------------------------+
                          |      Aplikasi Android     |
                          |  (login via REST API v1)  |
                          +-------------+-------------+
                                        | HTTPS/JSON (Bearer Token)
                                        v
+----------------------+     +---------------------------+     +----------------+
| Terminal Presensi    |     |      Server HadirQu       |     |   Fonnte API   |
| ESP32 + RC522 + LCD  |---->|  PHP Native + MySQL       |---->|  (WhatsApp)    |
| (tap kartu RFID)     |HTTP |  Web Dashboard + API v1   |     +----------------+
+----------------------+     +---------------------------+
                                        ^
                                        | browser
                          +-------------+-------------+
                          |  Superadmin / Admin Group |
                          |  (dashboard web)          |
                          +---------------------------+
```

**Alur inti presensi:**

1. Terminal terhubung WiFi (mode AP saat konfigurasi awal).
2. Terminal sinkron waktu via NTP.
3. User menempelkan kartu RFID → terminal membaca UID kartu.
4. Terminal mengirim `POST` JSON berisi `hwid` terminal + `rfid` ke server.
5. Server mencocokkan HWID → menentukan group → mencari data anggota dengan
   RFID tersebut **di dalam group itu** → mencatat kehadiran **dengan waktu server**.
6. Server membalas hasil (nama, status, jenis presensi, jam) → terminal
   menampilkan hasil di LCD + buzzer/LED.

---

## 3. Peran & Hak Akses

### 3.1 Superadmin
| Fitur                                   | Aksi                            |
|-----------------------------------------|---------------------------------|
| Data group / institusi                  | CRUD (tambah, ubah, hapus, lihat) |
| Data admin group                        | CRUD                             |
| Data anggota seluruh group              | Lihat (read-only)                |
| Rekap data group                        | Lihat & cetak per group          |
| Log aktivitas seluruh sistem            | Lihat (immutable)                |
| API                                     | Login + seluruh endpoint superadmin |

### 3.2 Admin Group
| Fitur                                            | Aksi                            |
|--------------------------------------------------|---------------------------------|
| Terminal presensi (HWID, nama, lokasi)           | CRUD + pengaturan               |
| Data anggota/karyawan                            | CRUD                            |
|                                                  | (nama, alamat, no. telp, email, |
|                                                  | jabatan, divisi/bagian,         |
|                                                  | rfid1, rfid2)                   |
| Pengaturan group                                 | Ubah nama, alamat, no. telp, logo |
| Perubahan data kartu anggota                     | CRUD + riwayat (audit trail)    |
| Setting notifikasi WhatsApp (Fonnte)             | Token, template, aktif/nonaktif |
| Rekap kehadiran                                  | Harian / mingguan / bulanan / custom |
| Cetak kehadiran                                  | Per anggota / keseluruhan → PDF |
| Log aktivitas group-nya sendiri                  | Lihat (immutable)               |
| API                                              | Login + seluruh endpoint admin group |

### 3.3 Terminal Presensi (perangkat)
- Tidak memiliki kredensial user — otentikasi berdasarkan **HWID** yang
  terdaftar pada tabel `terminals` (dan status `is_active`).

### Matriks ringkas

| Modul                     | Superadmin | Admin Group |
|---------------------------|:----------:|:-----------:|
| Group                     | CRUD       | Ubah miliknya saja |
| Admin group               | CRUD       | -           |
| Anggota                   | Lihat semua| CRUD miliknya |
| Terminal                  | Lihat semua| CRUD miliknya |
| Kartu (perubahan)         | Lihat log  | CRUD + riwayat |
| Presensi (tap)            | -          | - (dilakukan terminal) |
| Rekap & cetak PDF         | Per group  | Miliknya    |
| Pengaturan WA (Fonnte)    | -          | Miliknya    |
| Log aktivitas             | Semua      | Miliknya    |

---

## 4. Struktur Direktori

```
presensi_rfid/
├── index.php                  # Redirect ke dashboard / login
├── login.php                  # Halaman login web
├── logout.php
├── dashboard.php              # Dashboard utama (sesuai role)
│
├── config/
│   ├── config.php             # Konfigurasi app (base url, timezone, dsb)
│   └── database.php           # Koneksi PDO MySQL
│
├── includes/
│   ├── auth.php               # Session, guard role, cek login
│   ├── functions.php          # Helper (flash, redirect, sanitasi, format)
│   ├── activity_log.php       # Penulis log aktivitas (immutable)
│   ├── header.php             # Layout atas (navbar ala Azia)
│   └── footer.php             # Layout bawah
│
├── superadmin/                # Modul khusus superadmin
│   ├── groups.php             # CRUD group
│   ├── group_form.php
│   ├── admins.php             # CRUD admin group
│   ├── admin_form.php
│   ├── members_view.php       # Lihat anggota per group
│   ├── rekap.php              # Rekap data group
│   └── logs.php               # Log aktivitas global
│
├── admin/                     # Modul khusus admin group
│   ├── members.php            # CRUD anggota/karyawan
│   ├── member_form.php
│   ├── terminals.php          # CRUD terminal presensi
│   ├── terminal_form.php
│   ├── card_changes.php       # Perubahan kartu + riwayat
│   ├── card_change_form.php
│   ├── settings_group.php     # Setting group (nama, alamat, telp, logo)
│   ├── settings_wa.php        # Setting WhatsApp Fonnte
│   ├── rekap.php              # Rekap harian/mingguan/bulanan/custom
│   ├── cetak.php              # Cetak PDF (per anggota / keseluruhan)
│   └── logs.php               # Log aktivitas group
│
├── api/
│   ├── index.php              # Router API v1
│   └── v1/
│       ├── auth.php           # login/logout/profil
│       ├── groups.php         # CRUD group (superadmin)
│       ├── admins.php         # CRUD admin (superadmin)
│       ├── members.php        # CRUD anggota
│       ├── terminals.php      # CRUD terminal
│       ├── attendance.php     # Data & rekap kehadiran
│       ├── card_changes.php   # Perubahan kartu
│       ├── logs.php           # Log aktivitas
│       └── terminal.php       # Endpoint khusus presensi dari ESP32
│
├── lib/
│   └── dompdf/                # domPDF + dependensi (instal manual, tanpa composer)
│       └── bootstrap.php      # Autoloader manual PSR-4
│
├── assets/
│   ├── css/app.css            # Style utama (tema Azia-like)
│   ├── js/app.js              # Script UI (konfirmasi, dsb)
│   └── vendor/                # Chart.js, dll (vendored lokal)
│
├── uploads/                   # Logo group, foto anggota
│   └── .htaccess
│
├── database/
│   └── hadirqu.sql            # Skema + data awal (seed)
│
├── firmware/
│   └── presensi_terminal/
│       └── presensi_terminal.ino   # Firmware ESP32 (Arduino IDE)
│
├── projects.md                # Dokumen rancangan ini
├── progress.md                # Catatan progress per batch
└── README.md                  # Panduan penggunaan sistem
```

---

## 5. Skema Database (MySQL)

Nama database: **`hadirqu`** (charset `utf8mb4`).
Catatan: tabel group dinamai `app_groups` karena `GROUPS` adalah reserved word
di MySQL 8.

### 5.1 `app_groups` — Group / Institusi

```sql
CREATE TABLE app_groups (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name               VARCHAR(100)  NOT NULL,
  address            VARCHAR(255)  DEFAULT NULL,
  phone              VARCHAR(30)   DEFAULT NULL,
  email              VARCHAR(100)  DEFAULT NULL,
  logo               VARCHAR(255)  DEFAULT NULL,
  jam_masuk          TIME          NOT NULL DEFAULT '08:00:00',
  jam_pulang         TIME          NOT NULL DEFAULT '17:00:00',
  toleransi_terlambat SMALLINT UNSIGNED NOT NULL DEFAULT 15, -- menit
  is_active          TINYINT(1)    NOT NULL DEFAULT 1,
  created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.2 `users` — Superadmin & Admin Group

```sql
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  DEFAULT NULL,        -- NULL = superadmin
  username      VARCHAR(50)   NOT NULL UNIQUE,
  password_hash VARCHAR(255)  NOT NULL,            -- password_hash() PHP
  name          VARCHAR(100)  NOT NULL,
  email         VARCHAR(100)  DEFAULT NULL,
  phone         VARCHAR(30)   DEFAULT NULL,
  role          ENUM('superadmin','admin') NOT NULL DEFAULT 'admin',
  api_token     VARCHAR(64)   DEFAULT NULL UNIQUE, -- token REST API (Android)
  last_login    DATETIME      DEFAULT NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.3 `members` — Anggota / Karyawan per Group

```sql
CREATE TABLE members (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id       INT UNSIGNED  NOT NULL,
  employee_code  VARCHAR(30)   DEFAULT NULL,
  name           VARCHAR(100)  NOT NULL,
  address        VARCHAR(255)  DEFAULT NULL,
  phone          VARCHAR(30)   DEFAULT NULL,
  email          VARCHAR(100)  DEFAULT NULL,
  position       VARCHAR(60)   DEFAULT NULL,       -- jabatan
  division       VARCHAR(60)   DEFAULT NULL,       -- divisi/bagian
  rfid1          VARCHAR(30)   DEFAULT NULL,       -- kartu RFID utama
  rfid2          VARCHAR(30)   DEFAULT NULL,       -- kartu RFID cadangan
  photo          VARCHAR(255)  DEFAULT NULL,
  is_active      TINYINT(1)    NOT NULL DEFAULT 1,
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_rfid1 (group_id, rfid1),
  UNIQUE KEY uniq_rfid2 (group_id, rfid2),
  KEY idx_members_group (group_id),
  CONSTRAINT fk_members_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.4 `terminals` — Terminal Presensi (ESP32)

```sql
CREATE TABLE terminals (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  NOT NULL,
  hwid          CHAR(4)       NOT NULL UNIQUE,     -- 4 digit hex, di-set di firmware
  name          VARCHAR(100)  NOT NULL,
  location      VARCHAR(150)  DEFAULT NULL,
  ip_address    VARCHAR(45)   DEFAULT NULL,
  firmware_ver  VARCHAR(20)   DEFAULT NULL,
  last_seen     DATETIME      DEFAULT NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_terminals_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.5 `attendance` — Log Kehadiran (immutable)

```sql
CREATE TABLE attendance (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id     INT UNSIGNED  NOT NULL,
  member_id    INT UNSIGNED  NOT NULL,
  terminal_id  INT UNSIGNED  DEFAULT NULL,
  hwid         CHAR(4)       DEFAULT NULL,
  rfid         VARCHAR(30)   NOT NULL,             -- snapshot kartu saat tap
  member_name  VARCHAR(100)  NOT NULL,             -- snapshot nama saat tap
  tap_date     DATE          NOT NULL,             -- tanggal (waktu server)
  tap_time     DATETIME      NOT NULL,             -- waktu server saat tap
  tap_type     ENUM('masuk','pulang') NOT NULL,
  status       ENUM('hadir','terlambat','pulang_cepat','lembur') NOT NULL DEFAULT 'hadir',
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_tap (member_id, tap_date, tap_type),
  KEY idx_att_group_date (group_id, tap_date),
  KEY idx_att_member_date (member_id, tap_date),
  CONSTRAINT fk_att_group  FOREIGN KEY (group_id)  REFERENCES app_groups(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_member FOREIGN KEY (member_id) REFERENCES members(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

> **Immutability:** baris `attendance` hanya boleh di-**INSERT**. Tidak ada
> proses UPDATE/DELETE dari aplikasi. Setiap baris menyimpan snapshot
> `rfid` dan `member_name` sehingga perubahan data kartu/anggota **tidak
> mengubah data kehadiran historis**.

### 5.6 `card_changes` — Riwayat Perubahan Kartu (append-only)

```sql
CREATE TABLE card_changes (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id    INT UNSIGNED  NOT NULL,
  member_id   INT UNSIGNED  NOT NULL,
  member_name VARCHAR(100)  NOT NULL,              -- snapshot nama
  slot        ENUM('rfid1','rfid2') NOT NULL,
  old_rfid    VARCHAR(30)   DEFAULT NULL,
  new_rfid    VARCHAR(30)   DEFAULT NULL,
  reason      VARCHAR(255)  DEFAULT NULL,
  changed_by  INT UNSIGNED  DEFAULT NULL,          -- users.id pelaku
  changed_by_name VARCHAR(100) DEFAULT NULL,
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.7 `activity_logs` — Log Aktivitas Sistem (immutable)

```sql
CREATE TABLE activity_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED  DEFAULT NULL,
  username    VARCHAR(50)   DEFAULT NULL,
  group_id    INT UNSIGNED  DEFAULT NULL,          -- NULL = aksi superadmin/global
  action      VARCHAR(50)   NOT NULL,              -- create, update, delete, login, logout,
                                                    -- export, print, send_wa, tap, change_card ...
  entity      VARCHAR(50)   NOT NULL,              -- group, user, member, terminal,
                                                    -- attendance, card_change, settings ...
  entity_id   VARCHAR(30)   DEFAULT NULL,
  detail      LONGTEXT      DEFAULT NULL,          -- JSON: ringkasan before/after
  ip_address  VARCHAR(45)   DEFAULT NULL,
  user_agent  VARCHAR(255)  DEFAULT NULL,
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_group (group_id),
  KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

> **Immutability:** tabel ini murni **append-only**. Tidak ada API/halaman yang
> melakukan UPDATE/DELETE pada log.

### 5.8 `settings` — Pengaturan (global & per group)

```sql
CREATE TABLE settings (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id      INT UNSIGNED  DEFAULT NULL,        -- NULL = global (superadmin)
  setting_key   VARCHAR(50)   NOT NULL,
  setting_value TEXT          DEFAULT NULL,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_setting (group_id, setting_key),
  CONSTRAINT fk_settings_group FOREIGN KEY (group_id)
    REFERENCES app_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Kunci pengaturan per group (WhatsApp Fonnte, dsb):

| setting_key            | Keterangan                                     |
|------------------------|-------------------------------------------------|
| `wa_enabled`           | `1`/`0` — aktifkan notifikasi WhatsApp          |
| `fonnte_token`         | Token API Fonnte                                |
| `wa_template_masuk`    | Template pesan saat presensi masuk              |
| `wa_template_pulang`   | Template pesan saat presensi pulang             |
| `wa_template_terlambat`| Template pesan saat terlambat                   |

Template mendukung placeholder: `{nama}`, `{group}`, `{tanggal}`, `{jam}`,
`{status}`, `{jabatan}`.

### 5.9 `wa_notifications` — Log Pengiriman WhatsApp

```sql
CREATE TABLE wa_notifications (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id   INT UNSIGNED  NOT NULL,
  member_id  INT UNSIGNED  DEFAULT NULL,
  phone      VARCHAR(30)   NOT NULL,
  template   VARCHAR(50)   DEFAULT NULL,
  message    TEXT          NOT NULL,
  status     ENUM('sent','failed','queued') NOT NULL DEFAULT 'queued',
  response   TEXT          DEFAULT NULL,           -- balasan API Fonnte
  created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wa_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.10 Data Awal (Seed)

- 1 akun **superadmin** (username: `superadmin`, password default tercantum di README).
- 1 group demo + 1 akun admin group + beberapa anggota contoh + 1 terminal contoh.

---

## 6. Aturan Bisnis Presensi

### 6.1 Penentuan jenis & status tap

Dilakukan **sepenuhnya di sisi server** berdasarkan **waktu server**:

| Kondisi hari ini                            | tap_type | status                                    |
|---------------------------------------------|----------|-------------------------------------------|
| Belum ada presensi                          | `masuk`  | `hadir` jika ≤ jam_masuk + toleransi, selain itu `terlambat` |
| Sudah ada `masuk`, belum `pulang`           | `pulang` | `pulang_cepat` jika < jam_pulang; `hadir` jika ≤ jam_pulang + toleransi; `lembur` jika melebihi jam_pulang + toleransi |
| Sudah `masuk` + `pulang`                    | ditolak  | Balasan: `SUDAH_LENGKAP` — "Anda sudah presensi lengkap hari ini" |
| Tap ganda selisih < 60 detik                | ditolak  | **Guard anti-double-tap** (RC522 sering membaca 2×) → balasan `SUDAH_MASUK`/`SUDAH_PULANG` tanpa insert |

- Satu anggota maksimal **1× masuk** dan **1× pulang** per hari
  (dijamin unique key `(member_id, tap_date, tap_type)`).
- **Guard anti-double-tap 60 detik**: kartu yang terbaca ulang dalam < 60 detik
  dari tap terakhir (apa pun jenisnya) dijawab info konfirmasi tanpa insert,
  mencegah double-read RC522 maupun tap ganda yang tidak disengaja.
- Tap ulang saat sudah tercatat → server tetap membalas info data yang sudah
  ada (agar LCD menampilkan konfirmasi), tanpa insert baru.
- Semua keputusan waktu memakai **zona waktu server** (`Asia/Jakarta` default).

### 6.2 Pencocokan terminal & kartu

1. Cari `terminals` berdasarkan `hwid` → harus `is_active = 1`, dapat `group_id`.
2. Cari `members` pada group tersebut dengan `rfid1 = rfid` **atau** `rfid2 = rfid`
   dan `is_active = 1`.
3. Jika HWID tidak terdaftar → balasan `TERMINAL_TIDAK_TERDAFTAR`.
4. Jika kartu tidak ditemukan di group → balasan `KARTU_TIDAK_DITEMUKAN`.
5. Jika anggota nonaktif → balasan `ANGGOTA_NONAKTIF`.
6. Sukses → INSERT `attendance` (snapshot rfid + nama), catat `activity_logs`,
   kirim notifikasi WA (jika aktif), balas JSON hasil ke terminal.

### 6.3 Perubahan kartu (immutability kehadiran)

- Perubahan `rfid1`/`rfid2` menulis baris baru ke `card_changes`
  (old_rfid → new_rfid) **tanpa menyentuh** tabel `attendance`.
- Karena `attendance` menyimpan snapshot `rfid` + `member_id` + `member_name`,
  riwayat kehadiran lama tetap utuh walaupun kartu dipakai ulang oleh orang lain.

---

## 7. Protokol Terminal Presensi (ESP32 → Server)

### 7.1 Request

```
POST /api/v1/terminal/presensi
Content-Type: application/json

{ "hwid": "A1B2", "rssi": -55, "rfid": "04A1B2C3D4" }
```

- `hwid`  : 4 digit hex yang di-set dalam firmware (unik per unit).
- `rfid`  : UID kartu hasil baca MFRC522 (huruf kapital hex).

### 7.2 Response (sukses)

```json
{
  "code": "OK",
  "message": "Presensi MASUK berhasil",
  "data": {
    "nama": "Budi Santoso",
    "jabatan": "Operator",
    "divisi": "Produksi",
    "jenis": "masuk",
    "status": "hadir",
    "status_label": "HADIR",
    "tanggal": "07/12/2026",
    "jam": "07:52:11",
    "group": "PT Maju Jaya"
  }
}
```

### 7.3 Response (gagal)

```json
{ "code": "KARTU_TIDAK_DITEMUKAN", "message": "Kartu tidak terdaftar di group ini" }
```

| code                        | arti                                  |
|-----------------------------|---------------------------------------|
| `OK`                        | Presensi tercatat                     |
| `SUDAH_MASUK`               | Sudah presensi masuk (info ulang)     |
| `SUDAH_PULANG`              | Sudah presensi pulang (info ulang)    |
| `SUDAH_LENGKAP`             | Sudah masuk + pulang hari ini         |
| `TERMINAL_TIDAK_TERDAFTAR`  | HWID tidak ditemukan / nonaktif       |
| `KARTU_TIDAK_DITEMUKAN`     | RFID tidak ada di group               |
| `ANGGOTA_NONAKTIF`          | Anggota dinonaktifkan                 |
| `SERVER_ERROR`              | Kesalahan internal server             |

### 7.4 LCD terminal (20 kolom × 4 baris)

Contoh tampilan sukses (baris):

```
[1] >> PRESENSI MASUK <<
[2] Budi Santoso
[3] Status : HADIR
[4] 07:52  07/12/2026
```

Buzzer: 1 bip pendek = sukses, 3 bip = gagal. LED `ledPin` berkedip sukses,
`busyledPin` menyala saat terminal sibuk (request berjalan).

---

## 8. REST API v1 (untuk Aplikasi Android)

Base URL: `https://<domain>/api/v1/`
Autentikasi: header `Authorization: Bearer <api_token>` (diperoleh saat login).

> Dokumentasi API lengkap untuk developer (contoh request/response, kode
> error, panduan Retrofit Android): [`docs/API.md`](docs/API.md).

| Method | Endpoint                  | Role          | Fungsi                                  |
|--------|---------------------------|---------------|-----------------------------------------|
| POST   | `/auth/login`             | publik        | Login → `api_token` + profil            |
| POST   | `/auth/logout`            | terautentikasi| Hapus token sesi                        |
| GET    | `/auth/profile`           | terautentikasi| Profil user login                       |
| GET    | `/groups`                 | superadmin    | Daftar group                            |
| POST   | `/groups`                 | superadmin    | Tambah group                            |
| PUT    | `/groups/{id}`            | superadmin    | Ubah group                              |
| DELETE | `/groups/{id}`            | superadmin    | Hapus group                             |
| GET    | `/admins`                 | superadmin    | Daftar admin group                      |
| POST   | `/admins`                 | superadmin    | Tambah admin group                      |
| PUT    | `/admins/{id}`            | superadmin    | Ubah admin group                        |
| DELETE | `/admins/{id}`            | superadmin    | Hapus admin group                       |
| GET    | `/members`                | sa            | Daftar anggota (filter `group_id`)      |
| POST   | `/members`                | admin         | Tambah anggota                          |
| PUT    | `/members/{id}`           | admin         | Ubah anggota                            |
| DELETE | `/members/{id}`           | admin         | Hapus anggota                           |
| GET    | `/terminals`              | sa            | Daftar terminal                         |
| POST   | `/terminals`              | admin         | Tambah terminal                         |
| PUT    | `/terminals/{id}`         | admin         | Ubah terminal                           |
| DELETE | `/terminals/{id}`         | admin         | Hapus terminal                          |
| GET    | `/attendance`             | sa/admin      | Data kehadiran (`?from=&to=&member_id=`)|
| GET    | `/attendance/rekap`       | sa/admin      | Rekap harian/mingguan/bulanan/custom    |
| GET    | `/card-changes`           | sa/admin      | Riwayat perubahan kartu                 |
| POST   | `/card-changes`           | admin         | Catat perubahan kartu                   |
| GET    | `/logs`                   | sa/admin      | Log aktivitas                           |
| GET/PUT| `/settings/wa`            | sa/admin      | Pengaturan notifikasi WhatsApp (Fonnte) |
| POST   | `/terminal/presensi`      | terminal      | Tap presensi (HWID + RFID)              |

Catatan:

- **Seluruh endpoint di atas sudah aktif** (implementasi Batch 5–6).
- Superadmin boleh mengoperasikan `members`/`terminals`/`attendance` lintas
  group (read + filter); aksi tulis pada data anggota/terminal dilakukan
  admin group (kecuali jika superadmin menentukan `group_id` secara eksplisit).
- Perluasan: admin group boleh `PUT /groups/{id}` untuk **identitas group
  sendiri** saja (nama, alamat, telp, email) — jadwal & toleransi tetap milik superadmin.
- Semua endpoint mengembalikan JSON `{code, message, data}`; error: 401
  `UNAUTHORIZED`, 403 `FORBIDDEN`, 404 `NOT_FOUND`, 405 `METHOD_NOT_ALLOWED`,
  409 `IMMUTABLE_DATA`, 422 `VALIDATION_ERROR`, 429 `RATE_LIMITED`.
- Rate limiting sederhana (per file): 20 login/menit/IP, 240 request/menit/token.
- Token Fonnte tidak pernah dikembalikan API (hanya versi ter-mask).

---

## 9. Notifikasi WhatsApp (Fonnte)

- Setiap group memiliki pengaturan sendiri: `fonnte_token`, `wa_enabled`,
  dan template pesan (masuk / pulang / terlambat).
- Pengiriman memakai `POST https://api.fonnte.com/send` dengan header
  `Authorization: <token>` dan body `target=<nomor>&message=<pesan>&countryCode=62`.
- Setiap percobaan pengiriman dicatat ke `wa_notifications` (sukses/gagal +
  respons API) — bersifat append-only.
- Pengiriman dilakukan **setelah** presensi tercatat; kegagalan kirim WA tidak
  membatalkan presensi.
- Template memakai variabel `{nama} {tanggal} {jam} {status} {group}`;
  pemilihan template: masuk+tepat → `wa_template_masuk`, masuk+terlambat →
  `wa_template_terlambat`, pulang → `wa_template_pulang`.
- Endpoint pengiriman bisa dioverride untuk pengujian lokal
  (env `HADIRQU_WA_ENDPOINT`, mis. `dev-mock-wa.php` yang meniru respons Fonnte).

---

## 10. Firmware ESP32 (Arduino IDE)

### 10.1 Perangkat & Pinout

| Perangkat          | Pin                                            |
|--------------------|------------------------------------------------|
| MFRC522 (RFID)     | `SS_PIN 5`, `RST_PIN 2` (SPI default VSPI)     |
| Buzzer             | `PIN_BUZZER 12`                                |
| LED indikator      | `ledPin 13`                                    |
| LED sibuk          | `busyledPin 14`                                |
| LCD I2C 20×4       | alamat `0x27` (SDA/SCL default board)          |

### 10.2 Konstanta firmware

```cpp
#define HWID "A1B2"          // 4 digit HEX, unik per unit terminal
#define SERVER_URL "http://<alamat-server>/api/v1/terminal/presensi"
```

### 10.3 Mode kerja

1. **Mode AP (konfigurasi awal)** — jika `ssid`/`password` masih kosong di NVS
   (Preferences):
   - ESP32 membuat hotspot: **SSID `presensiterminal_<HWID>`** (tanpa password).
   - LCD menampilkan: nama AP, IP AP (`192.168.4.1`), SSID, dan petunjuk.
   - Halaman web konfigurasi (`http://192.168.4.1`) menyediakan:
     - Pemindaian (scan) daftar WiFi di sekitar → pilih SSID.
     - Input password WiFi.
     - Input URL server.
     - Tombol **Simpan** → tersimpan ke NVS → ESP32 restart → mode STA.
   - (Tersedia juga tombol "Reset pengaturan" di halaman web; **tahan tombol
     BOOT (GPIO0) ±3 detik saat power-on** untuk kembali ke mode AP.)
2. **Mode STA (operasional)** — menyambung ke WiFi tersimpan:
   - Sinkron waktu NTP (`pool.ntp.org`, zona `WIB`), tampilkan jam di LCD.
   - Menunggu tap kartu: `SIAP — TEMPEL KARTU`.
3. **Tap kartu** → baca UID → HTTP POST JSON (hwid + rfid) → tampilkan hasil
   balasan server di LCD (nama, status, jenis, jam) + buzzer + LED.
4. **Offline / server gagal** → LCD menampilkan pesan galat, buzzer 3 bip;
   percobaan ulang otomatis pada tap berikutnya. Jika WiFi putus lama →
   koneksi ulang otomatis; jika gagal total → kembali ke mode AP.

---

## 11. Desain UI (referensi: template Azia)

- **Nuansa:** clean, elegan, modern — gradasi ungu–violet sebagai aksen,
  latar terang, kartu (`card`) dengan sudut membulat dan bayangan lembut.
- **Navbar atas**: logo HadirQu, menu utama (Dashboard, Group, Anggota,
  Terminal, Presensi/Laporan, Pengaturan), menu profil di kanan.
- **Dashboard**: kartu statistik (Hadir hari ini, Terlambat, Total anggota,
  Terminal aktif), grafik tren kehadiran (line), perbandingan per divisi
  (bar), tabel presensi terbaru.
- **Tabel**: header bersih, badge status berwarna (hijau hadir, kuning
  terlambat, merah pulang cepat), tombol aksi ikon, paginasi.
- **Form**: layout rapi 2 kolom, validasi jelas, feedback flash message.
- Aset frontend (Chart.js, ikon, font) di-**vendor lokal** — tanpa CDN.

---

## 12. Keamanan

- Password di-hash dengan `password_hash()` (bcrypt) — tidak pernah plain text.
- Prepared statement (PDO) di semua query — anti SQL injection.
- Output di-escape (`htmlspecialchars`) — anti XSS.
- Guard halaman berbasis session + role (superadmin / admin) di `includes/auth.php`.
- Token API bersifat acak (`bin2hex(random_bytes(32))`), bisa di-regenerasi.
- Endpoint terminal divalidasi ketat (hwid harus terdaftar & aktif).
- Log aktivitas append-only untuk audit (siapa, apa, kapan, dari IP mana).
- Upload logo/foto divalidasi tipe & ukuran file.
- `.htaccess` melindungi folder `uploads/` dan `config/` dari akses langsung.

---

## 13. Rencana Pengerjaan per Batch

| Batch | Isi | Status |
|-------|-----|--------|
| **1** | Rancangan proyek: `projects.md`, `progress.md`, `README.md` | ✅ selesai |
| **2** | Fondasi web app: struktur folder, `config/`, `database/hadirqu.sql` (skema + seed), `includes/` (auth, functions, layout Azia-like), halaman login & dashboard awal, assets (CSS/JS/vendor) | ✅ selesai |
| **3** | Modul Superadmin: CRUD group, CRUD admin group, lihat anggota group, rekap group, log global | ✅ selesai |
| **4** | Modul Admin Group: setting group (nama/alamat/telp/logo), CRUD terminal, CRUD anggota (rfid1 & rfid2), perubahan kartu + riwayat | ✅ selesai |
| **5** | Mesin presensi + rekap + cetak: endpoint tap terminal, aturan status, rekap harian/mingguan/bulanan/custom, cetak PDF (**domPDF instal manual**) per anggota/keseluruhan | ✅ selesai |
| **6** | REST API v1 untuk Android + integrasi notifikasi WhatsApp Fonnte + log pengiriman | ✅ selesai |
| **7** | Firmware ESP32 Arduino IDE: mode AP + portal konfigurasi WiFi, NTP, baca RFID, kirim ke server, tampilan LCD, buzzer/LED | ✅ selesai |
| **8** | Finalisasi: pengujian menyeluruh, penyempurnaan README (panduan instalasi, flashing, API), rapikan progress | ✅ selesai |

> Pengerjaan dilakukan **per batch**. Setelah satu batch selesai, pengerjaan
> berhenti dan menunggu konfirmasi sebelum lanjut ke batch berikutnya.

---

## 14. Catatan Teknis Tambahan

- **domPDF manual (tanpa Composer):** sumber `dompdf/dompdf` + dependensi
  (`phenx/php-font-lib`, `phenx/php-svg-lib`, `sabberworm/php-css-parser`)
  ditempatkan di `lib/dompdf/` lengkap dengan `bootstrap.php` (autoloader
  PSR-4 manual). Dokumentasi instal ada di README.
- **Format nomor WA:** disimpan dalam format lokal/nasional; Fonnte memakai
  `countryCode=62` sehingga nomor `08xxx` cukup dikirim apa adanya.
- **Timezone:** `Asia/Jakarta` (WIB) — dikonfigurasi di `config/config.php`.
- **Kompatibilitas:** diuji untuk XAMPP/LAMP (PHP 7.4–8.3, MySQL 5.7+/MariaDB 10.4+).
