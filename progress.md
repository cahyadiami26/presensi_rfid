# HadirQu — Catatan Progress (progress.md)

> Dokumen ini mencatat setiap progress pengerjaan proyek HadirQu per batch.
> Status: ⬜ belum dikerjakan · 🔄 sedang dikerjakan · ✅ selesai

---

## Ringkasan Batch

| Batch | Deskripsi                                          | Status |
|-------|----------------------------------------------------|--------|
| 1     | Rancangan proyek (projects.md, progress.md, README.md) | ✅ |
| 2     | Fondasi web app (struktur, config, database, layout, login, dashboard awal) | ✅ |
| 3     | Modul Superadmin (CRUD group & admin, lihat anggota, rekap group) | ✅ |
| 4     | Modul Admin Group (setting group, terminal, anggota, perubahan kartu) | ✅ |
| 5     | Mesin presensi + rekap + cetak PDF (domPDF manual) | ✅ |
| 6     | REST API v1 Android + notifikasi WhatsApp Fonnte   | ✅ |
| 7     | Firmware ESP32 (Arduino IDE)                       | ✅ |
| 8     | Finalisasi & pengujian menyeluruh                  | ✅ |

---

## Detail per Batch

### ✅ Batch 1 — Rancangan Proyek
**Tanggal:** 2026-12-07

Dikerjakan:
- [x] `projects.md` — rancangan lengkap: arsitektur, peran & hak akses,
      struktur direktori, skema database (9 tabel), aturan bisnis presensi,
      protokol terminal, spesifikasi REST API, desain UI, rencana batch.
- [x] `progress.md` — dokumen ini.
- [x] `README.md` — panduan penggunaan sistem (instalasi, konfigurasi,
      penggunaan per role, firmware, API, FAQ).

Catatan:
- Skema database final ada di `projects.md` §5; file SQL eksekusi
  (`database/hadirqu.sql`) dibuat pada Batch 2.

---

### ✅ Batch 2 — Fondasi Web App
**Tanggal:** 2026-12-07

Dikerjakan:
- [x] Struktur folder aplikasi (config, includes, assets, uploads, api, superadmin,
      admin, database, lib, firmware)
- [x] `database/hadirqu.sql` — skema MySQL + seed (superadmin, group demo
      "PT Maju Jaya", admin.demo, 6 anggota, 1 terminal, 68 baris contoh
      kehadiran 01–07 Des 2026, pengaturan WhatsApp, contoh log)
- [x] `database/hadirqu.sqlite.sql` — varian SQLite untuk **mode demo portabel**
- [x] `config/config.php` (BASE_URL auto-detect, timezone WIB, pengaturan DB)
- [x] `config/database.php` — PDO MySQL + fallback SQLite (env `HADIRQU_DB_DRIVER`)
- [x] `includes/auth.php` — session, login/logout, guard role (superadmin/admin)
- [x] `includes/functions.php` — helper (escape, flash, CSRF, format tanggal
      Indonesia, badge, query helper, icon SVG, upload, JSON response)
- [x] `includes/activity_log.php` — penulis log aktivitas immutable (append-only)
- [x] Layout Azia-like: `header.php` (navbar + dropdown profil), `footer.php`,
      `assets/css/app.css` (design system: gradasi ungu-violet, kartu, hero,
      statistik, tabel, form, badge, login split), `assets/js/app.js`
- [x] Vendor lokal: Chart.js 4.4.9 + font Inter (tanpa CDN)
- [x] Halaman `login.php` (split layout + toggle password + CSRF),
      `logout.php`, `index.php`, `dashboard.php` (statistik, tren 7 hari,
      chart divisi/group, presensi terbaru, log terakhir — per role)
- [x] Stub halaman modul (Group/Admin/Anggota/Terminal/Kartu/Rekap/WhatsApp/
      Pengaturan/Log) agar navigasi utuh — akan diganti isi penuh di Batch 3–6
- [x] `api/index.php` — skeleton router REST API v1 (ping aktif, endpoint
      lain menyusul Batch 5–6)
- [x] Keamanan dasar: `.htaccess` (config & uploads), `.gitignore`,
      prepared statement, escape output, CSRF, password_hash bcrypt

Pengujian (lulus):
- [x] Lint PHP semua file valid
- [x] Login superadmin & admin.demo → dashboard sesuai role
- [x] Guard: tanpa login → redirect login; admin akses halaman superadmin → ditolak
- [x] Logout → sesi habis, dashboard terkunci
- [x] API `/api/v1/ping` OK; `/api/v1/terminal/presensi` **aktif** (Batch 5)
- [x] Asset (CSS/JS/Chart/font) terlayani 200

Catatan:
- Bug ditemukan & diperbaiki saat pengujian: `log_activity()` belum ter-include
  otomatis dari `auth.php` (fatal error setelah sesi login dibuat) — sudah
  diperbaiki dengan require `activity_log.php` di `auth.php`.
- Mode demo SQLite memudahkan preview tanpa MySQL; produksi tetap MySQL
  (lihat README §4.5).

---

### ✅ Batch 3 — Modul Superadmin
**Tanggal:** 2026-12-07

Dikerjakan:
- [x] `superadmin/groups.php` — daftar group: pencarian, paginasi, ringkasan
      (jumlah anggota/terminal, jam kerja, status), aksi cepat (lihat anggota,
      rekap, ubah, hapus)
- [x] `superadmin/group_form.php` — tambah/ubah group: nama, alamat, telepon,
      email, logo (unggah + hapus), jam masuk/pulang, toleransi terlambat,
      status aktif — dengan validasi & pesan galat
- [x] `superadmin/admins.php` — daftar admin group: pencarian, filter group,
      paginasi, status, login terakhir
- [x] `superadmin/admin_form.php` — tambah/ubah admin: nama, group tujuan,
      username (unik), password (bcrypt; opsional saat ubah), email, telepon,
      status — api_token dibuat otomatis
- [x] `superadmin/members_view.php` — lihat anggota seluruh group (read-only):
      filter group/status, pencarian (nama/NIK/RFID/divisi), paginasi
- [x] `superadmin/rekap.php` — rekap kehadiran per anggota per group:
      periode harian/mingguan/bulanan/custom, ringkasan (anggota, total masuk,
      hadir, terlambat, pulang, ketepatan waktu), tabel + baris total
- [x] `superadmin/logs.php` — log aktivitas global (immutable): filter aksi,
      entitas, tanggal, pencarian — badge aksi berwarna, paginasi
- [x] Helper baru: paginasi (paginate/pagination_links/pagination_info),
      action_badge, normalize_time, truncate
- [x] Guard immutability: hapus group yang memiliki riwayat kehadiran
      **ditolak** (dianjurkan nonaktifkan) agar data historis tidak terhapus

Pengujian (lulus):
- [x] Lint PHP semua file valid
- [x] CRUD group: tambah, ubah, hapus (tanpa kehadiran) — tercatat di log
- [x] Guard hapus group bersama data kehadiran → ditolak dengan pesan jelas
- [x] CRUD admin group: tambah, ubah, hapus — username unik divalidasi
- [x] Lihat anggota lintas group + filter
- [x] Rekap bulanan menampilkan ringkasan & tabel per anggota
- [x] Log mencatat seluruh aksi (Tambah/Ubah/Hapus) + filter bekerja
- [x] Role guard: admin.demo ditolak mengakses seluruh halaman superadmin

---

### ✅ Batch 4 — Modul Admin Group
**Tanggal:** 2026-12-07

Dikerjakan:
- [x] `admin/settings_group.php` — pengaturan identitas group (nama, alamat,
      telepon, email, logo unggah/hapus) + panel informasi jam kerja (kelolaan
      superadmin)
- [x] `admin/terminals.php` + `admin/terminal_form.php` — CRUD terminal:
      HWID 4-digit hex (validasi format + unik global), nama, lokasi, IP,
      versi firmware, status aktif — hapus aman (riwayat presensi tetap utuh)
- [x] `admin/members.php` + `admin/member_form.php` — CRUD anggota: NIK/kode,
      nama, alamat, telepon, email, jabatan, divisi, foto, **rfid1 & rfid2**,
      status — validasi: RFID valid (heksadesimal), tidak ganda antar slot,
      unik per group (termasuk anggota nonaktif), kode karyawan unik
- [x] Perubahan kartu otomatis tercatat saat RFID diubah via form anggota
- [x] `admin/card_changes.php` + `admin/card_change_form.php` — perubahan
      kartu khusus (slot, kartu baru, alasan wajib) + riwayat permanen
      (append-only) dengan filter pencarian/slot/tanggal — kartu lama → baru,
      pelaku, waktu
- [x] `admin/logs.php` — log aktivitas ter-scope group (immutable)
- [x] Helper baru: normalize_rfid, is_valid_rfid, find_rfid_conflict
- [x] Guard immutability: hapus anggota yang punya riwayat kehadiran ditolak
- [x] **Perbaikan (ditemukan saat pengujian):** `admin_form.php` kini memvalidasi
      eksistensi group tujuan (sebelumnya hanya `> 0`) — mencegah galat FK mentah

Pengujian (lulus):
- [x] Setting group: lihat + ubah nama/kontak tercatat di log
- [x] Terminal: tambah, validasi HWID duplikat ditolak, hapus
- [x] Anggota: tambah + kartu, validasi RFID conflict ditolak, ubah kartu
      → riwayat card_changes terisi otomatis
- [x] Form perubahan kartu khusus: old → new + alasan tersimpan permanen
- [x] Guard hapus anggota berdata kehadiran → ditolak; tanpa kehadiran → berhasil
- [x] Isolasi group: admin.demo tidak dapat menyentuh data group lain
      (hapus id asing → "tidak ditemukan"); admin.smk hanya melihat group-nya
- [x] Log admin ter-scope ke group masing-masing

Catatan teknis pengujian:
- Server demo php-wasm sesekali menolak koneksi (intermiten) — skrip uji
  memakai retry; bukan masalah aplikasi. Beberapa "kegagalan" uji awal ternyata
  artefak skrip uji (token CSRF multi-form ter-capture ganda & variabel shell
  tidak persist antar call), bukan bug aplikasi.

---

### ✅ Batch 5 — Presensi, Rekap & Cetak PDF — **SELESAI**

- [x] **domPDF v2.0.8 terpasang manual tanpa Composer** di `lib/dompdf/`
      (dompdf 2.0.8 + php-font-lib 0.5.6 + php-svg-lib 0.5.4 + html5-php 2.9.0 +
      `bootstrap.php` autoloader PSR-4 manual + cek `dompdf_ready()`).
      Catatan: dompdf 2.x **tidak butuh** php-css-parser; php-svg-lib wajib 0.5.x.
- [x] **Mesin presensi** `api/v1/terminal.php` + routing di `api/index.php`
      (`POST /api/v1/terminal/presensi` {hwid, rfid}).
      Aturan: status `hadir`/`terlambat` (masuk vs jam_masuk+toleransi);
      `pulang_cepat`/`hadir`/`lembur` (pulang vs jam_pulang±toleransi) — semua
      dari **waktu server**. **Guard anti-double-tap 60 detik** (anti double-read
      RC522). Kode: `OK`, `SUDAH_MASUK`, `SUDAH_PULANG`, `SUDAH_LENGKAP`,
      `TERMINAL_TIDAK_TERDAFTAR`, `KARTU_TIDAK_DITEMUKAN`, `ANGGOTA_NONAKTIF`,
      `SERVER_ERROR`. Snapshot `rfid`+`member_name`+`hwid` per baris; update
      `last_seen` terminal; `log_activity('tap')` per group; hook WA Batch 6.
- [x] **URL rewriting API**: `api/.htaccess` (Apache/XAMPP) + `dev-router.php`
      (PHP built-in server, mode demo) — URL bersih `/api/v1/...` di kedua server.
- [x] **Modul laporan** `includes/laporan.php`: `resolve_periode()` (sudah di
      functions.php) untuk harian/mingguan/bulanan/custom; HTML laporan kop
      group (logo base64) + tabel + tanda tangan; renderer PDF A4
      landscape/portrait.
- [x] **Rekap admin** `admin/rekap.php`: filter periode, ringkasan 6 kartu,
      tabel per anggota + total, tombol cetak rekap & detail.
- [x] **Cetak PDF** `admin/cetak.php` & `superadmin/cetak.php`:
      `tipe=rekap` (semua anggota, landscape) / `tipe=detail` (per anggota,
      portrait) dengan periode bebas; log `print` tercatat.
- [x] Tombol cetak PDF (rekap + per baris anggota) di `superadmin/rekap.php`.

**Pengujian (lulus semua):**
- Tap masuk → `OK`/`terlambat` (11:40 WIB > 08:15); tap ganda <60 dtk →
  `SUDAH_MASUK` tanpa insert; HWID `FFFF` → `TERMINAL_TIDAK_TERDAFTAR`;
  kartu asing → `KARTU_TIDAK_DITEMUKAN`; anggota nonaktif → `ANGGOTA_NONAKTIF`;
  tap pulang → `OK`/`pulang_cepat` (< 17:00); tap ke-3 → `SUDAH_LENGKAP`.
- Snapshot immutable: baris attendance menyimpan rfid + nama + hwid asli tap.
- `admin/rekap.php` menampilkan data + tombol cetak; PDF rekap (27,5 KB) &
  detail (24,9 KB) valid `%PDF...%%EOF`, `application/pdf`, dari akun admin
  & superadmin; `superadmin/cetak.php` tanpa `group_id` → redirect.

**Catatan teknis:**
- Deprecation PHP 8.5 di lib dompdf dapat mencemari stream PDF → dibungkus
  `error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING)` + `ob_end_clean()`.
- Bug data seed terungkap & diperbaiki: hash password seed dibuat dari string
  yang salah (hash username) → hash bcrypt `super123`/`admin123`/`adminsmk123`
  dibuat ulang untuk `database/*.sql` + DB runtime; uji login kini memverifikasi
  **konten dashboard nyata**, bukan hanya kode 302 (mencegah false-positive
  jalur CSRF).
- `log_activity()` wajib ter-include di router API (sama seperti temuan Batch 2).

### 🔧 Perbaikan laporan pengguna (setelah Batch 7)

- **Laporan user: "superadmin & admin.demo tidak bisa login di localhost"** →
  diperbaiki tuntas:
  (1) `config/database.php` — auto-setup SQLite di-*hardening*: normalisasi
  path (segmen `..`), `catch Throwable` (bukan hanya PDOException),
  **self-heal** — DB baru/rusak (0 byte) otomatis diimpor ulang + verifikasi
  hasil impor; (2) `login.php` menangkap galat DB dengan pesan ramah
  (bukan fatal error); (3) **`tools/reset_password.php`** — reset password
  akun via CLI untuk MySQL & SQLite; (4) README §12.1 panduan pemecahan.
  Teruji: instalasi baru dari nol, DB rusak → self-heal, reset password
  round-trip (login dengan password baru).

### ✅ Batch 6 — REST API + WhatsApp Fonnte — **SELESAI**

- [x] **API auth**: `POST /auth/login` (publik, rate-limit 20/menit/IP) →
      `api_token` (1 token aktif per user, diganti saat login ulang),
      `POST /auth/logout` (cabut token), `GET /auth/profile`.
- [x] **API CRUD lengkap** (Bearer token, JSON `{code,message,data}`):
      `groups` (superadmin; admin: baca group sendiri + PUT identitas saja),
      `admins` (superadmin), `members` & `terminals` (admin scope group sendiri,
      superadmin lintas group + `group_id` eksplisit), `card-changes`
      (append-only: GET + POST saja), `attendance`, `attendance/rekap`
      (memakai `resolve_periode()` yang sama dengan web), `logs`, `settings/wa`.
- [x] **Guard & validasi**: 401 token, 403 role/lintas group, 404, 405, 409
      `IMMUTABLE_DATA` (group ber-attendance / anggota ber-attendance),
      422 validasi (RFID konflik/format, HWID 4-hex unik, username unik,
      group wajib ada, dll), 429 rate limit. Partial-update members aman.
- [x] **Notifikasi WhatsApp Fonnte** (`includes/wa.php`): pengaturan per group
      (`wa_enabled`, `fonnte_token`, 3 template) di tabel `settings`; kirim
      `POST https://api.fonnte.com/send` (Authorization token, countryCode 62)
      **setelah** presensi tercatat — kegagalan WA tidak membatalkan presensi;
      setiap percobaan tercatat append-only di `wa_notifications`
      (sent/failed + respons API). Variabel template `{nama} {tanggal} {jam}
      {status} {group}`; auto-pilih template masuk/terlambat/pulang.
- [x] **Halaman Admin → Notifikasi WhatsApp** (`admin/settings_wa.php`):
      toggle aktif, token (tersimpan tampil ter-mask), 3 template,
      tombol **Kirim Pesan Tes**, tabel 10 log pengiriman terakhir.
- [x] Hook WA di mesin presensi (`api/v1/terminal.php`) + endpoint
      `GET/PUT /api/v1/settings/wa` (token tidak pernah dibalas ke klien).
- [x] **Dokumentasi API untuk developer Android** — `docs/API.md`: format
      envelope, autentikasi, tabel kode error/HTTP status, detail per endpoint
      (parameter, skema objek, contoh request/response nyata), panduan
      **Retrofit Kotlin** (interface lengkap + interceptor token + handler
      401), tips emulator `10.0.2.2` & cleartext HTTP, checklist integrasi.

**Pengujian (lulus semua — 57+ skenario):**
- Auth: login 3 akun, password salah 401, tanpa/palsu token 401, logout
  mencabut token (token lama langsung 401).
- Groups: CRUD + admin dibatasi identitas group sendiri (jam_masuk tak bisa
  diubah admin) + hapus group ber-attendance → 409 `IMMUTABLE_DATA`.
- Admins: CRUD + username duplikat 422 + group tak ada 422 + tak bisa hapus diri.
- Members: CRUD + partial update + auto-log `card_changes` (pendaftaran &
  perubahan) + konflik/format RFID 422 + hapus ber-attendance 409 + scope 403.
- Terminals: CRUD + HWID unik/format + auto-kapital.
- Attendance/rekap + card-changes + logs: scope group benar, filter periode OK.
- **WA end-to-end via mock Fonnte** (`dev-mock-wa.php`, server terpisah):
  tap → `wa_notifications` 'sent' (template terlambat, pesan ter-render);
  nomor kosong → 'failed' + presensi tetap OK; WA nonaktif → tanpa log;
  kirim tes via web → 'sent'; token tersimpan tidak bocor (mask) di web & API.

**Catatan teknis:**
- `file_get_contents` dari proses server php-wasm ke **dirinya sendiri**
  deadlock (single-threaded) — mock Fonnte harus di server/proses lain saat
  pengujian; di Apache/nginx (multi-worker) self-call tidak masalah.
- `api/.htaccess` meneruskan header `Authorization` (CGI/FastCGI sering
  membuangnya).

### ✅ Batch 7 — Firmware ESP32 — **SELESAI**

- [x] `firmware/presensi_terminal/presensi_terminal.ino` (Arduino IDE, sketch
      tunggal 660+ baris, komentar Indonesia) + `firmware/README.md` (wiring,
      library, flashing, portal, troubleshooting).
- [x] **Mode AP `presensiterminal_<HWID>`** (open) saat WiFi belum di-set /
      gagal > 2 menit — LCD menampilkan SSID + IP 192.168.4.1.
- [x] **Halaman web konfigurasi** (`http://192.168.4.1`, juga bisa diakses saat
      mode STA): scan WiFi → pilih SSID, password, URL server, tombol
      **Simpan & Restart** (NVS Preferences) + **Reset Pengaturan**.
      Reset cepat: **tahan tombol BOOT (GPIO0) ±3 detik saat power-on**.
- [x] **Koneksi STA + NTP WIB** (pool.ntp.org, UTC+7) — jam & tanggal di LCD;
      watchdog sambung-ulang otomatis; putus > 2 menit → kembali ke mode AP.
- [x] **Baca RFID MFRC522** (SS=5, RST=2, SPI VSPI) → UID HEX kapital →
      `POST {"hwid","rfid","rssi"}` ke `/api/v1/terminal/presensi` →
      balasan server (nama, jenis, status, jam — waktu ditentukan server)
      ditampilkan di **LCD 20×4 (0x27)** sesuai format projects.md §7.4.
- [x] **Buzzer 12 / LED 13 / busyled 14**: bip 1× + LED berkedip = sukses/info,
      bip 3× = gagal; busyled menyala saat HTTP; debounce kartu 3 detik.
- [x] Semua pin & konstanta sesuai projects.md §10.1–10.2 (HWID 4-hex `#define`
      per unit, `SERVER_URL_DEFAULT` dapat dioverride via portal tanpa flash).

**Pengujian:** review struktural (keseimbangan {} () [], seluruh fungsi wajib
ada, raw-string HTML valid). Kompilasi/upload ke perangkat fisik dilakukan
pengguna (Arduino IDE + board ESP32 — tidak dapat diuji di sandbox).
Simulasi alur tap end-to-end sudah teruji di sisi server pada Batch 5–6
(endpoint + kode balasan LCD `OK`/`SUDAH_*`/galat).

### ✅ Batch 8 — Finalisasi — **SELESAI**

**Tanggal:** 2026-12-07

Dikerjakan:
- [x] **Smoke test lintas modul** `tools/smoke_test.sh` — **112 skenario, lulus
      semua**: server & instalasi, login/sesi/logout, CRUD superadmin (group,
      admin + reset password), CRUD admin group (anggota + perubahan kartu,
      terminal, pengaturan group/WA), rekap + cetak PDF (rekap & detail,
      admin & superadmin), tap terminal (masuk/pulang + semua kode balasan:
      `OK`, `SUDAH_MASUK`, `SUDAH_PULANG`, `SUDAH_LENGKAP`,
      `KARTU_TIDAK_DITEMUKAN`, `TERMINAL_TIDAK_TERDAFTAR`, `ANGGOTA_NONAKTIF`,
      validasi 400/422), REST API v1 lengkap (auth, groups, admins, members,
      terminals, attendance + rekap, card-changes, logs, settings WA;
      guard 401/403/404/405/409/422), notifikasi WhatsApp (simpan pengaturan,
      kirim pesan tes, log `wa_notifications`), keamanan ringan (SQLi, XSS
      escaping, proteksi folder), rate limit login API (429). Dapat diulang
      di XAMPP pengguna: `bash tools/smoke_test.sh` (README §4.6).
- [x] **2 bug ditemukan lewat pengujian & diperbaiki**:
      1. `api/index.php` — request dengan method salah pada endpoint publik
         (`auth/login`, `terminal/presensi`) membalas `404` padahal spesifikasi
         (`projects.md` §8, `docs/API.md`) mewajibkan `405 METHOD_NOT_ALLOWED`
         + header `Allow`. → method guard ditambahkan.
      2. `api/v1/terminal.php` — kode `SUDAH_PULANG` tidak pernah muncul
         (cek `SUDAH_LENGKAP` selalu menang lebih dulu). Urutan cek
         disesuaikan `projects.md` §6.1: guard anti double-tap 60 detik
         (`SUDAH_MASUK`/`SUDAH_PULANG`) didahulukan, baru cek `SUDAH_LENGKAP`.
- [x] **Hardening keamanan**: `.htaccess` proteksi untuk `database/`,
      `includes/`, `tools/` (bergabung dengan `config/`, `uploads/` yang sudah
      ada) — file seed SQL tidak bisa diunduh langsung dari web.
- [x] **Penyempurnaan README**: §4.6 Verifikasi Instalasi (smoke test),
      §11 Keamanan (proteksi folder + CSRF/XSS).
- [x] Rapikan `progress.md` (tabel ringkasan batch 5–8) dan `projects.md` §13
      (status semua batch).

**Pengujian:** `bash tools/smoke_test.sh` → `112 lulus, 0 gagal` —
`SMOKE TEST LULUS SEMUA` (mode demo SQLite + mock Fonnte WA).

---

## Riwayat Perubahan

| Tanggal       | Batch | Perubahan                                   |
|---------------|-------|---------------------------------------------|
| 2026-12-07    | 1     | Rancangan awal proyek dibuat                |
| 2026-12-07    | 2     | Fondasi web app: struktur, DB, layout Azia, login, dashboard |
| 2026-12-07    | 3     | Modul superadmin: CRUD group & admin, anggota, rekap, log |
| 2026-12-07    | 4     | Modul admin group: setting, terminal, anggota, perubahan kartu |
| 2026-12-07    | 5     | Mesin presensi + rekap + cetak PDF (domPDF manual) |
| 2026-12-07    | 6     | REST API v1 Android + notifikasi WhatsApp Fonnte |
| 2026-12-07    | 7     | Firmware ESP32 (AP portal, NTP, RFID, LCD, buzzer) |
| 2026-12-07    | 8     | Finalisasi: smoke test 112 skenario, 2 bug API diperbaiki, hardening .htaccess, README |
