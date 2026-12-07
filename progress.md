# HadirQu — Catatan Progress (progress.md)

> Dokumen ini mencatat setiap progress pengerjaan proyek HadirQu per batch.
> Status: ⬜ belum dikerjakan · 🔄 sedang dikerjakan · ✅ selesai

---

## Ringkasan Batch

| Batch | Deskripsi                                          | Status |
|-------|----------------------------------------------------|--------|
| 1     | Rancangan proyek (projects.md, progress.md, README.md) | ✅ |
| 2     | Fondasi web app (struktur, config, database, layout, login, dashboard awal) | ⬜ |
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

### ⬜ Batch 2 — Fondasi Web App
Rencana:
- [ ] Struktur folder aplikasi (config, includes, assets, uploads, api, dll)
- [ ] `database/hadirqu.sql` — skema + data seed
- [ ] `config/config.php` + `config/database.php` (PDO)
- [ ] `includes/auth.php`, `functions.php`, `activity_log.php`
- [ ] Layout Azia-like: `header.php`, `footer.php`, `assets/css/app.css`, `assets/js/app.js`
- [ ] Halaman `login.php`, `logout.php`, `index.php`, `dashboard.php` awal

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
