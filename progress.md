# HadirQu — Catatan Progress (progress.md)

> Dokumen ini mencatat setiap progress pengerjaan proyek HadirQu per batch.
> Status: ⬜ belum dikerjakan · 🔄 sedang dikerjakan · ✅ selesai

---

## Ringkasan Batch

| Batch | Deskripsi                                          | Status |
|-------|----------------------------------------------------|--------|
| 1     | Rancangan proyek (projects.md, progress.md, README.md) | ✅ |
| 2     | Fondasi web app (struktur, config, database, layout, login, dashboard awal) | ✅ |
| 3     | Modul Superadmin (CRUD group & admin, lihat anggota, rekap group) | ⬜ |
| 4     | Modul Admin Group (setting group, terminal, anggota, perubahan kartu) | ⬜ |
| 5     | Mesin presensi + rekap + cetak PDF (domPDF manual) | ⬜ |
| 6     | REST API v1 Android + notifikasi WhatsApp Fonnte   | ⬜ |
| 7     | Firmware ESP32 (Arduino IDE)                       | ⬜ |
| 8     | Finalisasi & pengujian menyeluruh                  | ⬜ |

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
- [x] API `/api/v1/ping` OK; `/api/v1/terminal/presensi` → 501 (menunggu Batch 5)
- [x] Asset (CSS/JS/Chart/font) terlayani 200

Catatan:
- Bug ditemukan & diperbaiki saat pengujian: `log_activity()` belum ter-include
  otomatis dari `auth.php` (fatal error setelah sesi login dibuat) — sudah
  diperbaiki dengan require `activity_log.php` di `auth.php`.
- Mode demo SQLite memudahkan preview tanpa MySQL; produksi tetap MySQL
  (lihat README §4.5).

---

### ⬜ Batch 3 — Modul Superadmin
Rencana:
- [ ] CRUD group/institusi (nama, alamat, telp, email, logo, jam kerja)
- [ ] CRUD admin group
- [ ] Lihat data anggota per group
- [ ] Rekap data group
- [ ] Log aktivitas global

### ⬜ Batch 4 — Modul Admin Group
Rencana:
- [ ] Setting data group (nama, alamat, no. telp, logo)
- [ ] CRUD terminal presensi (HWID, nama, lokasi)
- [ ] CRUD anggota/karyawan (nama, alamat, telp, email, jabatan, divisi, rfid1, rfid2)
- [ ] Perubahan data kartu + riwayat (card_changes)

### ⬜ Batch 5 — Presensi, Rekap & Cetak PDF
Rencana:
- [ ] Endpoint tap terminal + aturan status (hadir/terlambat/pulang_cepat/lembur)
- [ ] Rekap kehadiran: harian / mingguan / bulanan / custom
- [ ] Cetak PDF per anggota & keseluruhan (domPDF instal manual tanpa composer)

### ⬜ Batch 6 — REST API + WhatsApp Fonnte
Rencana:
- [ ] API auth (login/logout/profil + Bearer token)
- [ ] API CRUD: groups, admins, members, terminals, card-changes
- [ ] API attendance & rekap, API logs
- [ ] Integrasi kirim notifikasi WhatsApp via Fonnte + log pengiriman

### ⬜ Batch 7 — Firmware ESP32
Rencana:
- [ ] Mode AP `presensiterminal_<HWID>` + portal konfigurasi WiFi (scan, pilih, simpan ke NVS)
- [ ] Koneksi STA + NTP (WIB)
- [ ] Baca RFID (MFRC522), POST HWID+RFID ke server
- [ ] Tampilan LCD 20x4 (hasil presensi), buzzer, LED

### ⬜ Batch 8 — Finalisasi
Rencana:
- [ ] Pengujian menyeluruh (alur login, CRUD, tap presensi, rekap, cetak, API)
- [ ] Penyempurnaan README & dokumentasi
- [ ] Rapikan progress.md

---

## Riwayat Perubahan

| Tanggal       | Batch | Perubahan                                   |
|---------------|-------|---------------------------------------------|
| 2026-12-07    | 1     | Rancangan awal proyek dibuat                |
| 2026-12-07    | 2     | Fondasi web app: struktur, DB, layout Azia, login, dashboard |
