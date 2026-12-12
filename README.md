# HadirQu — Sistem Presensi RFID Multi-Group

**HadirQu** adalah aplikasi web presensi (pencatatan kehadiran) berbasis kartu
RFID dengan terminal presensi DIY (ESP32 + LCD 20×4 + RC522). Satu instalasi
server dapat melayani **banyak group/institusi** (sekolah, kantor, pabrik, dll)
dengan isolasi data per group.

> 📄 Rancangan teknis lengkap: [`projects.md`](projects.md)
> 📌 Catatan progress pengerjaan: [`progress.md`](progress.md)

---

## Daftar Isi

1. [Fitur Utama](#1-fitur-utama)
2. [Teknologi](#2-teknologi)
3. [Persyaratan Sistem](#3-persyaratan-sistem)
4. [Instalasi](#4-instalasi)
5. [Instalasi domPDF (Manual Tanpa Composer)](#5-instalasi-dompdf-manual-tanpa-composer)
6. [Konfigurasi](#6-konfigurasi)
7. [Penggunaan Aplikasi Web](#7-penggunaan-aplikasi-web)
8. [Terminal Presensi (ESP32)](#8-terminal-presensi-esp32)
9. [REST API (Aplikasi Android)](#9-rest-api-aplikasi-android)
10. [Notifikasi WhatsApp (Fonnte)](#10-notifikasi-whatsapp-fonnte)
11. [Keamanan & Log Aktivitas](#11-keamanan--log-aktivitas)
12. [Troubleshooting](#12-troubleshooting)

---

## 1. Fitur Utama

**Superadmin**
- CRUD data group/institusi (nama, alamat, telepon, logo, jam kerja).
- CRUD data admin group.
- Melihat data anggota seluruh group.
- Rekap data kehadiran per group + cetak PDF.
- Melihat seluruh log aktivitas sistem (immutable).

**Admin Group**
- CRUD & pengaturan terminal presensi (HWID, nama, lokasi).
- CRUD data anggota/karyawan: nama, alamat, no. telp, email, jabatan,
  divisi/bagian, **rfid1** (kartu utama) dan **rfid2** (kartu cadangan).
- Pengaturan data group: nama, alamat, no. telp, logo.
- Perubahan data kartu anggota + riwayat lengkap (audit trail).
- Setting notifikasi WhatsApp via **Fonnte** (token + template pesan).
- Rekap kehadiran: harian / mingguan / bulanan / custom.
- Cetak data kehadiran: per anggota / keseluruhan → PDF.

**Terminal Presensi (ESP32)**
- Koneksi WiFi dengan mode AP untuk konfigurasi awal (portal web).
- Waktu dari NTP — pencatatan kehadiran memakai **waktu server**.
- Tap kartu RFID → kirim HWID + RFID ke server → hasil tampil di LCD 20×4.
- Buzzer & LED indikator sukses/gagal.

**Umum**
- Multi-group/multi-institusi dengan isolasi data per group.
- Setiap aktivitas tercatat di log **immutable** (append-only).
- Perubahan data kartu **tidak pernah** mengubah data kehadiran historis.
- REST API untuk aplikasi Android (superadmin & admin group).

---

## 2. Teknologi

| Komponen        | Teknologi                                          |
|-----------------|----------------------------------------------------|
| Backend         | PHP Native 7.4+ / 8.x (PDO MySQL)                  |
| Database        | MySQL 5.7+ / MariaDB 10.4+                         |
| Laporan PDF     | domPDF (instal manual, tanpa Composer)             |
| Notifikasi WA   | Fonnte API                                         |
| Firmware        | ESP32 (Arduino IDE), MFRC522, LCD I2C 20×4         |
| API Mobile      | REST API v1 (JSON, Bearer Token)                   |

---

## 3. Persyaratan Sistem

- Web server Apache/Nginx + PHP 7.4 atau lebih baru (ext: `pdo_mysql`,
  `mbstring`, `json`, `gd`, `openssl`).
- MySQL / MariaDB.
- XAMPP / LAMP / WAMP (atau setara) — panduan ini memakai XAMPP sebagai contoh.
- Arduino IDE + board ESP32 + library: `MFRC522`, `LiquidCrystal_I2C`,
  `ArduinoJson`, `WiFi` (bawaan), `HTTPClient` (bawaan), `Preferences` (bawaan).

---

## 4. Instalasi

### 4.1 Salin proyek

Salin seluruh folder proyek ke direktori web server, contoh (XAMPP):

```
C:\xampp\htdocs\presensi_rfid        (Windows)
/var/www/html/presensi_rfid          (Linux)
```

### 4.2 Buat database

1. Buka phpMyAdmin (atau klien MySQL lainnya).
2. Buat database baru bernama **`hadirqu`** (charset `utf8mb4` /
   collation `utf8mb4_unicode_ci`).
3. Import file [`database/hadirqu.sql`](database/hadirqu.sql)
   (berisi skema + data awal).

Atau via terminal:

```bash
mysql -u root -p -e "CREATE DATABASE hadirqu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hadirqu < database/hadirqu.sql
```

### 4.3 Akun bawaan (seeds)

| Role      | Username      | Password     | Keterangan                |
|-----------|---------------|--------------|---------------------------|
| Superadmin| `superadmin`  | `superadmin` | **Segera ganti** setelah login |
| Admin     | `admin.demo`  | `admin.demo` | Admin group demo          |

### 4.4 Akses aplikasi

Buka browser: `http://localhost/presensi_rfid/` lalu login dengan akun di atas.

### 4.5 Mode Demo Portabel (tanpa MySQL)

Untuk sekadar mencoba aplikasi tanpa MySQL, HadirQu menyediakan **mode demo
SQLite**. Jalankan server PHP bawaan dengan environment variable:

```bash
HADIRQU_DB_DRIVER=sqlite php -S 0.0.0.0:8080 dev-router.php
```

> `dev-router.php` diperlukan agar URL API bersih (`/api/v1/...`) berfungsi pada
> PHP built-in server; pada Apache/XAMPP cukup `api/.htaccess` (mod_rewrite).

Database demo (`database/hadirqu.sqlite`) dibuat otomatis beserta data contoh.
Untuk produksi, **selalu** gunakan MySQL (`HADIRQU_DB_DRIVER` tidak perlu
di-set — default-nya `mysql`). Konfigurasi juga bisa diubah di
`config/config.php` (`DB_DRIVER`).

### 4.6 Verifikasi Instalasi (Smoke Test)

Setelah instalasi selesai, jalankan **smoke test lintas modul** untuk
memastikan seluruh alur berfungsi (login & sesi, CRUD superadmin/admin,
rekap + cetak PDF, REST API, tap terminal, notifikasi WhatsApp, keamanan
ringan, dan rate limit):

```bash
# dari root proyek — butuh bash + curl (Git Bash di Windows / Linux / macOS)
bash tools/smoke_test.sh
```

- Contoh hasil: `Ringkasan: 112 lulus, 0 gagal` → `SMOKE TEST LULUS SEMUA`.
- Konfigurasi lewat environment variable: `BASE_URL` (default
  `http://127.0.0.1:8080`), `SA_USER`/`SA_PASS`, `AD_USER`/`AD_PASS`,
  `WA_TEST=1` (aktifkan uji kirim WhatsApp).
- Data uji dibuat dengan prefix "Smoke" dan **dibersihkan otomatis** di akhir.
- Uji tap memakai data seed (terminal `A1B2`, kartu Budi) dan **mengasumsikan
  anggota tersebut belum presensi hari ini** — idealnya jalankan sesaat
  setelah instalasi. Terdapat jeda ±2 menit (aturan anti double-tap 60 detik).
- Exit code `0` = semua lulus, `1` = ada kegagalan (detail per skenario
  tercetak di layar; set `SMOKE_DEBUG=1` untuk cuplikan respons saat gagal).

---

## 5. Instalasi domPDF (Manual Tanpa Composer)

HadirQu memakai **domPDF** untuk cetak laporan PDF. Pemasangannya dilakukan
**manual** (tanpa Composer) sebagai berikut.

### 5.1 Struktur yang dibutuhkan

```
lib/dompdf/
├── bootstrap.php          ← autoloader manual (sudah disediakan)
├── dompdf/                ← dompdf/dompdf v2.0.8 (folder `src/`, `lib/`, dll)
├── php-font-lib/          ← phenx/php-font-lib v0.5.6 (folder `src/`)
├── php-svg-lib/           ← phenx/php-svg-lib v0.5.4 (folder `src/`)
└── html5/                 ← Masterminds/html5-php v2.9.0 (folder `src/`)
```

> domPDF v2.x **tidak memerlukan** `sabberworm/php-css-parser` — parser CSS
> sudah termasuk di dalam `dompdf/src/`. Ketergantungan dompdf 2.0.8:
> PHP ≥ 7.1, ekstensi `dom`, `mbstring`, `masterminds/html5`,
> `phenx/php-font-lib`, `phenx/php-svg-lib`.

### 5.2 Unduh sumber library

Unduh (tanpa Composer) sumber library dari GitHub, lalu ekstrak ke
`lib/dompdf/` sesuai struktur di atas:

| Library                   | Versi  | Sumber                                        |
|---------------------------|--------|-----------------------------------------------|
| dompdf/dompdf             | 2.0.8  | https://github.com/dompdf/dompdf              |
| phenx/php-font-lib        | 0.5.6  | https://github.com/dompdf/php-font-lib        |
| phenx/php-svg-lib         | 0.5.4  | https://github.com/dompdf/php-svg-lib         |
| Masterminds/html5-php     | 2.9.0  | https://github.com/Masterminds/html5-php      |

> Tips: gunakan menu **Code → Download ZIP** pada masing-masing repository,
> atau unduh arsip rilisnya. Folder `tests/` & `docs/` boleh dihapus.

Contoh perintah (Linux/macOS, memakai arsip GitHub):

```bash
cd lib/dompdf
curl -L https://github.com/dompdf/dompdf/archive/refs/tags/v2.0.8.zip -o dompdf.zip
curl -L https://github.com/dompdf/php-font-lib/archive/refs/tags/0.5.6.zip -o font.zip
curl -L https://github.com/dompdf/php-svg-lib/archive/refs/tags/v0.5.4.zip  -o svg.zip
curl -L https://github.com/Masterminds/html5-php/archive/refs/tags/2.9.0.zip -o html5.zip
unzip -q dompdf.zip && mv dompdf-2.0.8 dompdf
unzip -q font.zip    && mv php-font-lib-0.5.6 php-font-lib
unzip -q svg.zip     && mv php-svg-lib-0.5.4 php-svg-lib
unzip -q html5.zip   && mv html5-php-2.9.0 html5
```

> Versi pada contoh adalah versi yang dipakai dan teruji pada proyek ini.
> Jangan memakai php-svg-lib 0.3.x — dompdf 2.x mensyaratkan `>=0.5.2 <1.0`.

### 5.3 Cara pakai di kode

Modul laporan HadirQu (`includes/laporan.php`) sudah mengurus semuanya —
cukup panggil:

```php
require_once __DIR__ . '/../includes/laporan.php';

// HTML laporan -> PDF -> stream ke browser
$opts = ['group' => $group, 'tipe' => 'rekap', 'rows' => $rows,
         'periode' => $periode, 'dibuat_oleh' => $namaAdmin];
laporan_stream_pdf(laporan_kehadiran_html($opts), 'rekap-kehadiran.pdf', 'landscape');
```

Atau memakai dompdf langsung:

```php
require_once __DIR__ . '/../lib/dompdf/bootstrap.php';

if (($err = dompdf_ready()) !== null) {
    // domPDF belum terpasang — tampilkan $err (instruksi instal)
}

$dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();
echo $dompdf->output();
```

File `bootstrap.php` menyediakan autoloader PSR-4 manual untuk `Dompdf\`,
`FontLib\`, `Svg\`, dan `Masterminds\` — tanpa memerlukan `vendor/` Composer,
plus fungsi cek `dompdf_ready()`.

---

## 6. Konfigurasi

### 6.1 Database — `config/database.php`

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'hadirqu');
define('DB_USER', 'root');
define('DB_PASS', '');          // sesuaikan dengan MySQL Anda
```

### 6.2 Aplikasi — `config/config.php`

| Konstanta        | Default         | Keterangan                          |
|------------------|-----------------|-------------------------------------|
| `APP_NAME`       | `HadirQu`       | Nama aplikasi                       |
| `BASE_URL`       | (otomatis)      | URL dasar aplikasi                  |
| `APP_TIMEZONE`   | `Asia/Jakarta`  | Zona waktu pencatatan presensi      |
| `UPLOAD_PATH`    | `uploads/`      | Folder logo group & foto anggota    |

### 6.3 Terminal (ESP32)

Pengaturan terminal dilakukan melalui **portal web** bawaan perangkat (lihat
bagian 8) — bukan di file konfigurasi server. Registrasi HWID dilakukan di
menu **Admin → Terminal**.

---

## 7. Penggunaan Aplikasi Web

### 7.1 Superadmin

1. Login dengan akun superadmin.
2. **Menu Group** — tambah/ubah/hapus group. Untuk setiap group isi:
   nama, alamat, telepon, email, logo, jam masuk, jam pulang, toleransi
   terlambat (menit).
3. **Menu Admin** — tambah akun admin untuk setiap group
   (username, password, nama, kontak, group tujuan).
4. **Menu Anggota** — melihat data anggota seluruh group (read-only).
5. **Menu Rekap** — melihat & mencetak rekap kehadiran per group.
6. **Menu Log** — audit seluruh aktivitas sistem.

### 7.2 Admin Group

1. Login dengan akun admin group.
2. **Pengaturan Group** — ubah nama, alamat, no. telp, logo group.
3. **Menu Terminal** — daftarkan terminal: isi **HWID 4 digit hex** yang
   tertera di LCD terminal saat mode AP (atau yang di-set di firmware),
   nama terminal (mis. "Pintu Utama"), lokasi.
4. **Menu Anggota** — tambah/ubah data anggota:
   nama, alamat, no. telp, email, jabatan, divisi/bagian, foto,
   **rfid1** (kartu utama) dan **rfid2** (opsional).
   - Untuk mendaftarkan kartu: tempelkan kartu ke terminal, baca UID yang
     muncul di LCD (atau gunakan kolom "baca kartu" pada form), masukkan ke
     field rfid1/rfid2.
5. **Menu Kartu** — perubahan kartu anggota (kartu hilang/rusak):
   pilih anggota → slot (rfid1/rfid2) → kartu baru → alasan. Riwayat
   perubahan tersimpan permanen; data kehadiran lama tidak berubah.
6. **Menu Rekap** — filter periode (harian/mingguan/bulanan/custom) →
   tampil rekap → **Cetak** per anggota atau keseluruhan (PDF).
7. **Menu WhatsApp** — aktifkan notifikasi, isi token Fonnte, sesuaikan
   template pesan (placeholder: `{nama}`, `{group}`, `{tanggal}`, `{jam}`,
   `{status}`, `{jabatan}`).
8. **Menu Log** — aktivitas di group sendiri.

### 7.3 Aturan presensi

- Tap **pertama** hari itu = presensi **masuk**.
  Status `hadir` bila ≤ jam masuk + toleransi, selain itu `terlambat`.
- Tap **kedua** = presensi **pulang**.
  Status `pulang_cepat` bila sebelum jam pulang, `lembur` bila lewat batas
  lembur, selain itu `hadir`.
- Setelah lengkap (masuk + pulang), tap berikutnya hanya menampilkan
  informasi, tidak mencatat data baru.
- Semua waktu mengikuti **waktu server** (`Asia/Jakarta` default).

---

## 8. Terminal Presensi (ESP32)

### 8.1 Perangkat & pinout

| Perangkat        | Pin                                    |
|------------------|----------------------------------------|
| MFRC522 (RFID)   | `SS_PIN 5`, `RST_PIN 2` (SPI VSPI)     |
| Buzzer           | `PIN_BUZZER 12`                        |
| LED indikator    | `ledPin 13`                            |
| LED sibuk        | `busyledPin 14`                        |
| LCD I2C 20×4     | alamat `0x27`                          |

### 8.2 Persiapan firmware

1. Buka `firmware/presensi_terminal/presensi_terminal.ino` dengan Arduino IDE.
2. Install library: **MFRC522**, **LiquidCrystal_I2C**, **ArduinoJson**
   (via Library Manager).
3. Setel konstanta di awal sketch:

```cpp
#define HWID "A1B2"                 // 4 digit HEX unik per unit!
const char* SERVER_URL = "http://192.168.1.10/presensi_rfid/api/v1/terminal/presensi";
```

4. Pilih board **ESP32 Dev Module**, port yang benar, lalu **Upload**.

### 8.3 Konfigurasi WiFi (mode AP)

1. Saat pertama kali (pengaturan WiFi masih kosong), terminal berjalan
   sebagai **Access Point**:
   - SSID: **`presensiterminal_<HWID>`** (contoh: `presensiterminal_A1B2`)
   - Password: tidak ada (open).
   - LCD menampilkan SSID, IP (`192.168.4.1`), dan petunjuk.
2. Sambungkan laptop/HP ke hotspot tersebut, buka **`http://192.168.4.1`**.
3. Halaman konfigurasi menampilkan daftar WiFi di sekitar (scan) →
   pilih SSID → isi password → isi URL server → **Simpan**.
4. Terminal menyimpan pengaturan (NVS), **restart**, lalu menyambung ke
   WiFi tersebut secara permanen.

> Untuk mengganti WiFi: gunakan tombol **Reset Pengaturan** di halaman
> konfigurasi, atau flash ulang dengan erase flash — terminal kembali ke
> mode AP.

### 8.4 Operasional

- LCD menampilkan jam (NTP) + status `SIAP — TEMPEL KARTU`.
- Tempelkan kartu → LCD menampilkan hasil (nama, status, jenis, jam):
  - Bip **1×** = presensi tercatat.
  - Bip **3×** = gagal (kartu tak dikenal / server bermasalah).
- Pastikan HWID terminal sudah terdaftar di **Admin → Terminal** sebelum
  digunakan.

---

## 9. REST API (Aplikasi Android)

Base URL: `http://<server>/presensi_rfid/api/v1/`
Autentikasi: header `Authorization: Bearer <api_token>`.

> 📘 **Dokumentasi lengkap untuk developer Android** (contoh request/response
> per endpoint, kode error, panduan Retrofit Kotlin, tips emulator &
> cleartext): **[`docs/API.md`](docs/API.md)**.

### 9.1 Login

```http
POST /api/v1/auth/login
Content-Type: application/json

{ "username": "admin.demo", "password": "admin123" }
```

Respons sukses berisi `api_token` untuk dipakai pada endpoint berikutnya.
Rate limiting sederhana: 20 percobaan login / menit / IP, 240 request / menit / token.

### 9.2 Ringkasan endpoint

| Method | Endpoint                | Role     | Fungsi                                |
|--------|-------------------------|----------|---------------------------------------|
| POST   | `/auth/login`           | publik   | Login → token                         |
| POST   | `/auth/logout`          | login    | Hapus token                           |
| GET    | `/auth/profile`         | login    | Profil user                           |
| GET/POST/PUT/DELETE | `/groups`, `/groups/{id}` | superadmin | CRUD group |
| GET/POST/PUT/DELETE | `/admins`, `/admins/{id}` | superadmin | CRUD admin group |
| GET/POST/PUT/DELETE | `/members`, `/members/{id}` | sa/admin | Data anggota |
| GET/POST/PUT/DELETE | `/terminals`, `/terminals/{id}` | sa/admin | Terminal |
| GET    | `/attendance`           | sa/admin | Data kehadiran (`?from=&to=&member_id=`) |
| GET    | `/attendance/rekap`     | sa/admin | Rekap periode                         |
| GET/POST | `/card-changes`       | sa/admin | Riwayat / catat perubahan kartu       |
| GET    | `/logs`                 | sa/admin | Log aktivitas                         |
| GET/PUT | `/settings/wa`         | sa/admin | Pengaturan notifikasi WhatsApp        |
| POST   | `/terminal/presensi`    | terminal | Tap presensi (HWID + RFID)            |

Format respons standar:

```json
{ "code": "OK", "message": "Berhasil", "data": { ... } }
```

Spesifikasi detail setiap endpoint: lihat [`projects.md`](projects.md) §8.

---

## 10. Notifikasi WhatsApp (Fonnte)

1. Daftar di [fonnte.com](https://fonnte.com) dan hubungkan WhatsApp Anda.
2. Salin **Token** API dari dashboard Fonnte.
3. Di HadirQu: menu **WhatsApp** (admin group) → aktifkan notifikasi →
   tempel token → sesuaikan template → simpan. Bisa juga lewat API
   `GET/PUT /api/v1/settings/wa`.
4. Setiap presensi masuk/pulang/terlambat akan mengirim pesan ke nomor
   anggota (jika terisi) dan tercatat di log pengiriman (`wa_notifications`,
   append-only — tampil juga di halaman Pengaturan WhatsApp).

> Kegagalan pengiriman WhatsApp **tidak** membatalkan pencatatan presensi.

**Pengujian lokal tanpa Fonnte sungguhan:** file `dev-mock-wa.php` meniru
respons API Fonnte. Jalankan aplikasi dengan:

```bash
HADIRQU_WA_ENDPOINT=http://localhost:8080/dev-mock-wa.php ...
# variasi: dev-mock-wa.php?fail=1 (kirim gagal) / ?down=1 (server error)
```

---

## 11. Keamanan & Log Aktivitas

- Password di-hash (bcrypt) — tidak disimpan dalam bentuk plain text.
- Semua query memakai prepared statement (PDO) — anti SQL injection.
- Guard halaman berbasis session + role.
- **Log aktivitas immutable**: setiap aksi (login, CRUD, export, tap, ubah
  kartu, kirim WA) tercatat permanen (append-only) — siapa, apa, kapan, IP.
- **Perubahan kartu tidak mengubah kehadiran**: tabel kehadiran menyimpan
  snapshot RFID + nama saat tap; riwayat perubahan kartu tersimpan terpisah.
- Token API bersifat acak dan dapat di-regenerasi.
- **Proteksi folder sensitif** (`.htaccess` — aktif di Apache/XAMPP):
  `config/`, `database/`, `includes/`, dan `tools/` menolak semua akses web
  langsung (file seed SQL tidak bisa diunduh), `uploads/` hanya menerima
  gambar tanpa eksekusi script.
- **CSRF token** pada semua form + escape output HTML (`htmlspecialchars`)
  terhadap XSS.

---

## 12. Troubleshooting

| Gejala | Solusi |
|--------|--------|
| Halaman blank / error koneksi DB | Cek `config/database.php`, pastikan MySQL berjalan & database `hadirqu` ada. |
| Login gagal padahal benar | **Lihat §12.1 di bawah** — jalankan `tools/reset_password.php` atau impor ulang SQL. |
| Terminal tidak bisa tap | Pastikan HWID terdaftar & aktif di menu Terminal; cek URL server di portal konfigurasi terminal. |
| LCD: "SERVER ERROR" | Cek koneksi jaringan terminal → server; lihat log server (Apache/PHP). |
| LCD: "KARTU TIDAK DITEMUKAN" | Daftarkan UID kartu ke anggota (rfid1/rfid2) pada group terminal tersebut. |
| PDF tidak bisa dicetak | Pastikan `lib/dompdf/` terisi lengkap sesuai §5. |
| Notifikasi WA tidak terkirim | Cek token Fonnte, saldo/kuota, format nomor anggota (contoh: `0812xxxxxxx`). |
| Terminal kembali ke mode AP | WiFi tidak tersambung → periksa SSID/password di portal konfigurasi. |

### 12.1 Akun demo tidak bisa login (superadmin / admin.demo)

Penyebab paling umum: database terisi **file SQL versi lama** (hash password
lama yang tidak cocok). Perbaiki dengan salah satu cara berikut:

**Cara 1 — Tool reset password (disarankan, untuk MySQL & SQLite):**

```bash
# Linux/macOS
php tools/reset_password.php --list                  # lihat daftar akun
php tools/reset_password.php superadmin super123     # ganti password
php tools/reset_password.php admin.demo  admin123

# Windows/XAMPP
C:\xampp\php\php.exe tools\reset_password.php --list
C:\xampp\php\php.exe tools\reset_password.php superadmin super123
```

**Cara 2 — Impor ulang data awal:**

- MySQL: hapus lalu impor ulang `database/hadirqu.sql` terbaru via phpMyAdmin.
- Mode demo SQLite: hapus file `database/hadirqu.sqlite` lalu muat ulang
  halaman login — database dibangun ulang **otomatis** (self-heal).

Akun bawaan: `superadmin`/`super123` dan `admin.demo`/`admin123`
(lihat §4.3).

---

Selamat menggunakan **HadirQu**! 🎯
