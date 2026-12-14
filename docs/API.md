# HadirQu — Dokumentasi REST API v1

Panduan lengkap untuk mengembangkan **aplikasi Android** (dan klien lain)
yang terhubung ke server HadirQu.

- **Base URL:** `http://<alamat-server>/presensi_rfid/api/v1`
- **Format data:** JSON (`Content-Type: application/json; charset=utf-8`)
- **Autentikasi:** `Authorization: Bearer <api_token>` (dari endpoint login)
- Spesifikasi desain: [`projects.md`](../projects.md) §8–9

---

## Daftar Isi

1. [Mulai Cepat](#1-mulai-cepat)
2. [Format Respons Standar](#2-format-respons-standar)
3. [Autentikasi](#3-autentikasi)
4. [Kode Error & HTTP Status](#4-kode-error--http-status)
5. [Daftar Endpoint](#5-daftar-endpoint)
6. [Detail Endpoint](#6-detail-endpoint)
   - [6.1 Auth](#61-auth)
   - [6.2 Groups](#62-groups)
   - [6.3 Admins](#63-admins)
   - [6.4 Members](#64-members)
   - [6.5 Terminals](#65-terminals)
   - [6.6 Attendance & Rekap](#66-attendance--rekap)
   - [6.7 Card Changes](#67-card-changes)
   - [6.8 Logs](#68-logs)
   - [6.9 Settings WhatsApp](#69-settings-whatsapp)
   - [6.10 Terminal Presensi](#610-terminal-presensi)
7. [Panduan Android (Retrofit)](#7-panduan-android-retrofit)
8. [Checklist Integrasi](#8-checklist-integrasi)

---

## 1. Mulai Cepat

Contoh alur paling sederhana (curl — bisa juga diuji via Postman/Insomnia):

```bash
# 1. Login -> dapat api_token
curl -X POST http://localhost/presensi_rfid/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin.demo","password":"admin123"}'

# 2. Pakai token pada semua request berikutnya
curl http://localhost/presensi_rfid/api/v1/members \
  -H "Authorization: Bearer <api_token>"

# 3. Logout (mencabut token)
curl -X POST http://localhost/presensi_rfid/api/v1/auth/logout \
  -H "Authorization: Bearer <api_token>"
```

**Akun demo:** `superadmin`/`super123` (superadmin) dan `admin.demo`/`admin123` (admin group 1).

---

## 2. Format Respons Standar

Semua endpoint memakai *envelope* yang sama:

```json
{
  "code": "OK",
  "message": "Daftar anggota.",
  "data": { }
}
```

| Field     | Tipe   | Keterangan                                              |
|-----------|--------|---------------------------------------------------------|
| `code`    | string | Kode status logis (`OK`, `VALIDATION_ERROR`, dst.)      |
| `message` | string | Keterangan manusiawi (aman ditampilkan ke user)         |
| `data`    | object/array/null | Payload utama; `null` bila tidak ada data tambahan |

**Sukses** selalu ber-`code` `OK` / `CREATED`. **Gagal** memakai kode lain +
HTTP status 4xx/5xx (lihat [§4](#4-kode-error--http-status)).

> Tips Android: buat generic class `ApiResponse<T>(code, message, data)` lalu
> cek `code == "OK"` **dan** HTTP status 2xx.

---

## 3. Autentikasi

1. `POST /auth/login` dengan `{username, password}` → balasan berisi
   `api_token` (64 karakter hex) + profil user.
2. Sertakan pada SEMUA endpoint terproteksi:
   `Authorization: Bearer <api_token>`.
3. **Satu token aktif per user** — login ulang membuat token baru dan
   **mencabut token lama** (aplikasi lain yang memakai token lama akan
   menerima 401).
4. `POST /auth/logout` mencabut token yang dipakai.

Peran (`role`) menentukan hak akses:

| Role        | Hak akses                                                        |
|-------------|------------------------------------------------------------------|
| `superadmin`| Semua group: CRUD group & admin, baca lintas group (`?group_id=`) |
| `admin`     | Hanya **group sendiri**: members, terminals, card-changes, rekap, logs, pengaturan WA; boleh memperbarui identitas group sendiri |

Jika endpoint dipanggil di luar hak akses → **403 `FORBIDDEN`**.
Jika data diminta berada di group lain → **403** (admin) atau **404** (tidak ada).

---

## 4. Kode Error & HTTP Status

| HTTP | `code`                | Arti / penyebab umum                                        |
|------|-----------------------|-------------------------------------------------------------|
| 400  | `TERMINAL_TIDAK_TERDAFTAR` | (endpoint terminal) HWID tidak valid formatnya        |
| 401  | `UNAUTHORIZED`        | Header `Authorization` tidak ada / token tidak dikenal / kedaluwarsa |
| 401  | `LOGIN_FAILED`        | Username/password salah atau akun nonaktif                  |
| 403  | `FORBIDDEN`           | Role tidak berhak / data di luar group sendiri              |
| 404  | `NOT_FOUND`           | Endpoint/resource tidak ditemukan                           |
| 405  | `METHOD_NOT_ALLOWED`  | Method HTTP tidak sesuai (cek header `Allow`)               |
| 409  | `IMMUTABLE_DATA`      | Data historis tidak boleh dihapus (group/anggota ber-riwayat kehadiran) |
| 422  | `VALIDATION_ERROR`    | Input tidak valid — `data.errors` berisi rincian (jika ada) |
| 429  | `RATE_LIMITED`        | Terlalu banyak request (lihat rate limit)                   |
| 5xx  | `SERVER_ERROR`        | Galat server                                                |

Kode khusus **terminal presensi** (§6.10): `OK`, `SUDAH_MASUK`, `SUDAH_PULANG`,
`SUDAH_LENGKAP`, `TERMINAL_TIDAK_TERDAFTAR`, `KARTU_TIDAK_DITEMUKAN`,
`ANGGOTA_NONAKTIF`, `SERVER_ERROR`.

**Rate limiting:** 20 percobaan login / menit / IP; 240 request / menit / token.

---

## 5. Daftar Endpoint

| Method | Endpoint                | Role     | Fungsi                                   |
|--------|-------------------------|----------|------------------------------------------|
| GET    | `/ping`                 | publik   | Cek server aktif                         |
| POST   | `/auth/login`           | publik   | Login → `api_token` + profil             |
| POST   | `/auth/logout`          | login    | Cabut token                              |
| GET    | `/auth/profile`         | login    | Profil user login                        |
| GET    | `/groups`               | sa/admin | Daftar group (admin: group sendiri)      |
| POST   | `/groups`               | sa       | Tambah group                             |
| GET    | `/groups/{id}`          | sa/admin | Detail group                             |
| PUT    | `/groups/{id}`          | sa/admin | Ubah group (admin: identitas saja)       |
| DELETE | `/groups/{id}`          | sa       | Hapus group (409 bila ada kehadiran)     |
| GET    | `/admins`               | sa       | Daftar admin group                       |
| POST   | `/admins`               | sa       | Tambah admin group                       |
| GET    | `/admins/{id}`          | sa       | Detail admin                             |
| PUT    | `/admins/{id}`          | sa       | Ubah admin                               |
| DELETE | `/admins/{id}`          | sa       | Hapus admin                              |
| GET    | `/members`              | sa/admin | Daftar anggota (`?q=`, `?is_active=`)    |
| POST   | `/members`              | sa/admin | Tambah anggota                           |
| GET    | `/members/{id}`         | sa/admin | Detail anggota                           |
| PUT    | `/members/{id}`         | sa/admin | Ubah anggota (partial)                   |
| DELETE | `/members/{id}`         | sa/admin | Hapus anggota (409 bila ada kehadiran)   |
| GET    | `/terminals`            | sa/admin | Daftar terminal                          |
| POST   | `/terminals`            | sa/admin | Tambah terminal                          |
| GET    | `/terminals/{id}`       | sa/admin | Detail terminal                          |
| PUT    | `/terminals/{id}`       | sa/admin | Ubah terminal                            |
| DELETE | `/terminals/{id}`       | sa/admin | Hapus terminal                           |
| GET    | `/attendance`           | sa/admin | Data kehadiran (`?from=&to=&member_id=`) |
| GET    | `/attendance/rekap`     | sa/admin | Rekap per anggota (periode)              |
| GET    | `/card-changes`         | sa/admin | Riwayat perubahan kartu                  |
| POST   | `/card-changes`         | sa/admin | Catat perubahan kartu                    |
| GET    | `/logs`                 | sa/admin | Log aktivitas                            |
| GET    | `/settings/wa`          | sa/admin | Pengaturan WhatsApp                      |
| PUT    | `/settings/wa`          | sa/admin | Ubah pengaturan WhatsApp                 |
| POST   | `/terminal/presensi`    | terminal | Tap presensi (HWID + RFID, tanpa token)  |

`sa` = superadmin, `admin` = admin group (data terbatas pada group sendiri).

---

## 6. Detail Endpoint

### 6.1 Auth

#### POST `/auth/login` — publik

Request:

```json
{ "username": "admin.demo", "password": "admin123" }
```

Respons **200**:

```json
{
  "code": "OK",
  "message": "Login berhasil.",
  "data": {
    "api_token": "9f8c2a... (64 karakter)",
    "user": {
      "id": 2,
      "username": "admin.demo",
      "name": "Admin Demo",
      "email": "admin@ptmajujaya.co.id",
      "phone": "08110000002",
      "role": "admin",
      "group_id": 1,
      "is_active": 1
    }
  }
}
```

Respons gagal: **401** `LOGIN_FAILED` — "Username atau password salah, atau
akun dinonaktifkan." · **422** bila field kosong · **429** `RATE_LIMITED`.

#### POST `/auth/logout`

Header `Authorization: Bearer <token>`. Respons **200** `OK` — token dicabut.
Panggilan berikutnya dengan token yang sama → 401.

#### GET `/auth/profile`

Respons **200** — `data` = objek user (sama seperti `data.user` di login,
tanpa `api_token`).

---

### 6.2 Groups

Objek group:

```json
{
  "id": 1,
  "name": "PT Maju Jaya",
  "address": "Jl. Industri Raya No. 1, Bandar Lampung",
  "phone": "0721-555-1234",
  "email": "info@ptmajujaya.co.id",
  "logo": "logo_abc123.png",
  "jam_masuk": "08:00:00",
  "jam_pulang": "17:00:00",
  "toleransi_terlambat": 15,
  "is_active": 1
}
```

| Endpoint | Role | Keterangan |
|----------|------|------------|
| `GET /groups` | sa → semua, admin → group sendiri | `data.groups` = array |
| `POST /groups` | sa | Body: `name` **wajib**; opsional `address, phone, email, jam_masuk ("HH:MM"), jam_pulang, tolerensi_terlambat (menit), is_active` → **201** `CREATED` |
| `GET /groups/{id}` | sa / admin (group sendiri) | `data` = objek group |
| `PUT /groups/{id}` | sa → semua field; **admin hanya `name, address, phone, email` pada group sendiri** | Partial update |
| `DELETE /groups/{id}` | sa | **409** `IMMUTABLE_DATA` bila group punya riwayat kehadiran (nonaktifkan saja) |

---

### 6.3 Admins — khusus superadmin

Objek admin = objek user (tanpa token) + `created_at`.

| Endpoint | Keterangan |
|----------|------------|
| `GET /admins` | `data.admins` = array |
| `POST /admins` | Body: `username` **wajib** (3–50 karakter: huruf/angka/`._`), `name` **wajib**, `password` **wajib** (min 8), `group_id` **wajib**; opsional `email, phone, is_active` → **201** |
| `GET /admins/{id}` | Detail |
| `PUT /admins/{id}` | Partial: `username, name, email, phone, group_id, password, is_active` |
| `DELETE /admins/{id}` | Tidak bisa menghapus akun sendiri (**403**) |

Error umum: username duplikat / group tidak ada → **422** `VALIDATION_ERROR`.

---

### 6.4 Members

Objek anggota:

```json
{
  "id": 1,
  "group_id": 1,
  "employee_code": "EMP001",
  "name": "Budi Santoso",
  "address": "Jl. Melati No. 10",
  "phone": "081277889901",
  "email": "budi@ptmajujaya.co.id",
  "position": "Operator",
  "division": "Produksi",
  "rfid1": "04AB112233",
  "rfid2": null,
  "photo": null,
  "is_active": 1
}
```

| Endpoint | Keterangan |
|----------|------------|
| `GET /members` | Filter: `?q=` (nama/NIK/RFID), `?is_active=0|1`, `?group_id=` (sa). Maks 500 baris. `data.members` |
| `POST /members` | Body: `name` **wajib**; opsional `employee_code, address, phone, email, position, division, rfid1, rfid2, is_active`. **sa wajib menyertakan `group_id`**; admin otomatis group sendiri → **201** |
| `GET /members/{id}` | Detail (403 bila admin & beda group) |
| `PUT /members/{id}` | **Partial** — field yang tidak dikirim tidak berubah |
| `DELETE /members/{id}` | **409** `IMMUTABLE_DATA` bila punya riwayat kehadiran (nonaktifkan `is_active=0` sebagai gantinya) |

**Aturan RFID** (berlaku untuk create/update):

- Format: **4–30 karakter heksadesimal** (contoh `04A1B2C3D4`) — huruf kecil otomatis dikapitalkan.
- `rfid1` ≠ `rfid2`; kartu tidak boleh dipakai dua anggota dalam group yang sama.
- Setiap perubahan `rfid1`/`rfid2` **otomatis** tercatat di `card-changes`
  (riwayat immutable — data kehadiran lama tidak berubah).

Error 422 umum: "Nama anggota wajib diisi.", "Kartu 04AB112233 sudah terdaftar
pada anggota ...", "Kode karyawan ... sudah digunakan anggota lain."

---

### 6.5 Terminals

Objek terminal:

```json
{
  "id": 1,
  "group_id": 1,
  "hwid": "A1B2",
  "name": "Terminal Pintu Utama",
  "location": "Lobi Utama",
  "ip_address": "192.168.1.50",
  "firmware_ver": "1.0.0",
  "last_seen": "2026-12-07 07:52:11",
  "is_active": 1
}
```

| Endpoint | Keterangan |
|----------|------------|
| `GET /terminals` | `?group_id=` (sa). `data.terminals` |
| `POST /terminals` | Body: `name` **wajib**, `hwid` **wajib** (4 digit hex — otomatis kapital, harus unik), `location`, `is_active`. **sa wajib `group_id`** → **201** |
| `GET /terminals/{id}` | Detail |
| `PUT /terminals/{id}` | Partial (termasuk `hwid` — harus tetap unik) |
| `DELETE /terminals/{id}` | Aman dihapus (kehadiran menyimpan snapshot `hwid` sendiri) |

---

### 6.6 Attendance & Rekap

Objek kehadiran (immutable — hanya dibuat mesin presensi):

```json
{
  "id": 71,
  "group_id": 1,
  "member_id": 1,
  "member_name": "Budi Santoso",
  "rfid": "04AB112233",
  "hwid": "A1B2",
  "tap_date": "2026-12-07",
  "tap_time": "2026-12-07 11:38:18",
  "tap_type": "masuk",
  "status": "terlambat"
}
```

Nilai `tap_type`: `masuk` | `pulang`. Nilai `status`:

| `tap_type` | `status`            | Aturan (jam group + toleransi)          |
|------------|---------------------|-----------------------------------------|
| `masuk`    | `hadir` / `terlambat` | ≤ jam_masuk + toleransi → `hadir`      |
| `pulang`   | `pulang_cepat`      | < jam_pulang                            |
| `pulang`   | `hadir`             | ≤ jam_pulang + toleransi                |
| `pulang`   | `lembur`            | > jam_pulang + toleransi                |

#### GET `/attendance`

Query: `from` (YYYY-MM-DD), `to`, `member_id`, `group_id` (sa), `limit`
(default 200, maks 1000). Hasil terbaru di atas.

```json
{ "code": "OK", "message": "Data kehadiran.",
  "data": { "count": 42, "attendance": [ { ... } ] } }
```

#### GET `/attendance/rekap`

Dua cara menentukan periode (sama dengan web):

```
# Eksplisit
?from=2026-12-01&to=2026-12-07

# Berdasarkan periode
?periode=harian   &tanggal=2026-12-07
?periode=mingguan &tanggal=2026-12-07     (minggu berisi tanggal tsb)
?periode=bulanan  &bulan=2026-12
?periode=custom   &from=...&to=...
```

Respons:

```json
{
  "code": "OK",
  "data": {
    "periode": { "from": "2026-12-01", "to": "2026-12-31",
                 "label": "Desember 2026", "periode": "bulanan" },
    "rekap": [
      { "id": 1, "name": "Budi Santoso", "employee_code": "EMP001",
        "division": "Produksi", "position": "Operator",
        "jml_masuk": 20, "jml_pulang": 19, "jml_hadir": 17,
        "jml_telat": 3, "jml_pulang_cepat": 1 }
    ]
  }
}
```

> `jml_hadir` = masuk tepat waktu; `jml_telat` = masuk terlambat.

---

### 6.7 Card Changes

Riwayat perubahan kartu — **append-only** (tidak ada edit/hapus).

| Endpoint | Keterangan |
|----------|------------|
| `GET /card-changes` | `?member_id=`, `?group_id=` (sa), `limit` (default 200, maks 500). Terbaru di atas. `data.card_changes` |
| `POST /card-changes` | Ganti kartu anggota + catat riwayat → **201** |

Body `POST`:

```json
{
  "member_id": 2,
  "slot": "rfid2",
  "old_rfid": "04D4E5F6A7",
  "new_rfid": "04NEW112233",
  "reason": "Kartu hilang, diganti kartu baru"
}
```

| Field       | Wajib | Keterangan                                        |
|-------------|-------|---------------------------------------------------|
| `member_id` | ✓     | Anggota pemilik kartu                             |
| `slot`      | ✓     | `rfid1` atau `rfid2`                              |
| `new_rfid`  | ✓     | Kartu baru (format hex, belum dipakai anggota lain) |
| `reason`    | ✓     | Alasan (maks 255 karakter)                        |
| `old_rfid`  | opsional | Bila dikirim, harus cocok dengan data saat ini |

Objek riwayat: `id, group_id, member_id, member_name, slot, old_rfid,
new_rfid, reason, changed_by, changed_by_name, created_at`.

---

### 6.8 Logs

`GET /logs` — `?action=` (login/logout/create/update/delete/tap/print),
`?group_id=` (sa), `limit` (default 200, maks 500). Admin: log group sendiri
+ aktivitasnya sendiri. `data.logs` = array:

```json
{ "id": 10, "user_id": 2, "username": "admin.demo", "group_id": 1,
  "action": "create", "entity": "member", "entity_id": "5",
  "detail": { "name": "Anggota Baru" },
  "ip_address": "192.168.1.20", "created_at": "2026-12-07 10:00:00" }
```

(`detail` sudah di-decode dari JSON; bisa `null`.)

---

### 6.9 Settings WhatsApp

| Endpoint | Keterangan |
|----------|------------|
| `GET /settings/wa` | sa **wajib** `?group_id=`; admin otomatis group sendiri |
| `PUT /settings/wa` | Partial — kirim hanya field yang diubah → **200** |

Body `PUT` (semua opsional):

```json
{
  "wa_enabled": 1,
  "fonnte_token": "TOKEN_FONNTE_ANDA",
  "wa_template_masuk": "Halo {nama}, presensi MASUK Anda pada {tanggal} pukul {jam} tercatat ({status}). Salam, {group}",
  "wa_template_pulang": "Halo {nama}, presensi PULANG Anda pada {tanggal} pukul {jam} tercatat. Terima kasih, {group}",
  "wa_template_terlambat": "Halo {nama}, Anda tercatat TERLAMBAT hadir pada {tanggal} pukul {jam}. Mohon perhatikan jam masuk. Salam, {group}"
}
```

Variabel template: `{nama}` `{tanggal}` `{jam}` `{status}` `{group}`.

Respons selalu **menyamarkan token** (tidak pernah mengembalikan token asli):

```json
"settings": {
  "wa_enabled": "1",
  "wa_template_masuk": "Halo {nama}, ...",
  "wa_template_pulang": "Halo {nama}, ...",
  "wa_template_terlambat": "Halo {nama}, ...",
  "fonnte_token_set": true,
  "fonnte_token_masked": "TOKE••••••••9d"
}
```

---

### 6.10 Terminal Presensi

`POST /terminal/presensi` — **tanpa Bearer token** (otentikasi lewat HWID
yang terdaftar). Dipakai firmware ESP32; aplikasi Android bisa memakainya
untuk fitur "presensi manual / simulasi".

Request:

```json
{ "hwid": "A1B2", "rfid": "04AB112233", "rssi": -55, "waktu": "2026-12-07 08:17:02" }
```

| Field    | Keterangan                                                                                                                  |
|----------|-----------------------------------------------------------------------------------------------------------------------------|
| `hwid`   | **wajib** — 4 digit HEX terminal yang terdaftar                                                                              |
| `rfid`   | **wajib** — UID kartu                                                                                                        |
| `rssi`   | opsional — kekuatan sinyal (informasi)                                                                                       |
| `waktu`  | opsional — waktu tap `"Y-m-d H:i:s"` untuk **replay antrean offline** (firmware v3 microSD). Maksimal 7 hari ke belakang, tidak boleh lebih dari waktu server + 5 menit. Tanpa field ini = waktu server |

Respons **200** (sukses):

```json
{
  "code": "OK",
  "message": "Presensi MASUK berhasil",
  "data": {
    "nama": "Budi Santoso",
    "jabatan": "Operator",
    "divisi": "Produksi",
    "jenis": "masuk",
    "status": "terlambat",
    "status_label": "TERLAMBAT",
    "tanggal": "07/12/2026",
    "jam": "08:17:02",
    "group": "PT Maju Jaya"
  }
}
```

| `code`                      | HTTP | Arti                                              |
|-----------------------------|------|---------------------------------------------------|
| `OK`                        | 200  | Presensi tercatat                                 |
| `SUDAH_MASUK`               | 200  | Tap ganda < 60 detik — sudah presensi masuk       |
| `SUDAH_PULANG`              | 200  | Tap ganda < 60 detik — sudah presensi pulang      |
| `SUDAH_LENGKAP`             | 200  | Sudah masuk + pulang hari ini                     |
| `TERMINAL_TIDAK_TERDAFTAR`  | 403  | HWID tidak dikenal / terminal / group nonaktif    |
| `KARTU_TIDAK_DITEMUKAN`     | 404  | RFID tidak terdaftar pada group terminal          |
| `ANGGOTA_NONAKTIF`          | 403  | Kartu dikenal tetapi anggota dinonaktifkan        |
| `TIDAK_VALID`               | 400  | Validasi gagal — JSON rusak / `waktu` tidak valid |
| `SERVER_ERROR`              | 500  | Galat server                                      |

Aturan waktu (jam masuk/pulang, status) dihitung dari **waktu tap** —
field `waktu` bila diisi, selain itu waktu server ([`projects.md`](../projects.md)
§6.1). Tap replay dari antrean offline firmware v3 dicatat dengan
**waktu tap aslinya**, bukan waktu pengiriman; tanpa field `waktu`
(firmware v1/v2, aplikasi Android) perilaku tetap sama seperti sebelumnya.

---

## 7. Panduan Android (Retrofit)

### 7.1 Konfigurasi jaringan

| Klien              | Base URL                                        |
|--------------------|-------------------------------------------------|
| Emulator           | `http://10.0.2.2:80/presensi_rfid/api/v1/`      |
| Perangkat fisik    | `http://<IP-LAN-server>/presensi_rfid/api/v1/`  |
| Produksi           | `https://domain-anda/api/v1/` (**wajib HTTPS**) |

> **Penting:** Android 9+ memblokir HTTP (cleartext) secara default.
> Untuk pengembangan, tambahkan di `AndroidManifest.xml`:
> `android:usesCleartextTraffic="true"`
> (atau `networkSecurityConfig` yang mengizinkan domain server Anda).

### 7.2 Model respons generik (Kotlin)

```kotlin
data class ApiResponse<T>(
    val code: String,
    val message: String,
    val data: T?
) {
    val isSuccess get() = code == "OK" || code == "CREATED"
}

data class LoginData(val api_token: String, val user: User)
data class User(
    val id: Int, val username: String, val name: String?,
    val email: String?, val phone: String?, val role: String,
    val group_id: Int?, val is_active: Int
)
data class Member(
    val id: Int, val group_id: Int, val employee_code: String?,
    val name: String, val address: String?, val phone: String?,
    val email: String?, val position: String?, val division: String?,
    val rfid1: String?, val rfid2: String?, val photo: String?,
    val is_active: Int
)
data class Attendance(
    val id: Int, val group_id: Int, val member_id: Int,
    val member_name: String, val rfid: String?, val hwid: String?,
    val tap_date: String, val tap_time: String,
    val tap_type: String, val status: String
)
data class RekapRow(
    val id: Int, val name: String, val employee_code: String?,
    val division: String?, val position: String?,
    val jml_masuk: Int, val jml_pulang: Int, val jml_hadir: Int,
    val jml_telat: Int, val jml_pulang_cepat: Int
)
data class RekapData(val periode: Periode, val rekap: List<RekapRow>)
data class Periode(val from: String, val to: String,
                   val label: String, val periode: String)
```

### 7.3 Interface Retrofit (lengkap)

```kotlin
import retrofit2.http.*

interface HadirQuApi {

    // ---------- Auth ----------
    @POST("auth/login")
    suspend fun login(@Body body: Map<String, String>): ApiResponse<LoginData>

    @POST("auth/logout")
    suspend fun logout(): ApiResponse<Unit>

    @GET("auth/profile")
    suspend fun profile(): ApiResponse<User>

    // ---------- Groups ----------
    @GET("groups")
    suspend fun getGroups(): ApiResponse<List<Group>>

    @POST("groups")
    suspend fun createGroup(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Group>

    @PUT("groups/{id}")
    suspend fun updateGroup(@Path("id") id: Int, @Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Group>

    @DELETE("groups/{id}")
    suspend fun deleteGroup(@Path("id") id: Int): ApiResponse<Unit>

    // ---------- Admins (superadmin) ----------
    @GET("admins")
    suspend fun getAdmins(): ApiResponse<List<User>>

    @POST("admins")
    suspend fun createAdmin(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<User>

    @PUT("admins/{id}")
    suspend fun updateAdmin(@Path("id") id: Int, @Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<User>

    @DELETE("admins/{id}")
    suspend fun deleteAdmin(@Path("id") id: Int): ApiResponse<Unit>

    // ---------- Members ----------
    @GET("members")
    suspend fun getMembers(
        @Query("q") q: String? = null,
        @Query("is_active") isActive: Int? = null,
        @Query("group_id") groupId: Int? = null
    ): ApiResponse<List<Member>>

    @GET("members/{id}")
    suspend fun getMember(@Path("id") id: Int): ApiResponse<Member>

    @POST("members")
    suspend fun createMember(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Member>

    @PUT("members/{id}")
    suspend fun updateMember(@Path("id") id: Int, @Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Member>

    @DELETE("members/{id}")
    suspend fun deleteMember(@Path("id") id: Int): ApiResponse<Unit>

    // ---------- Terminals ----------
    @GET("terminals")
    suspend fun getTerminals(@Query("group_id") groupId: Int? = null): ApiResponse<List<Terminal>>

    @POST("terminals")
    suspend fun createTerminal(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Terminal>

    @PUT("terminals/{id}")
    suspend fun updateTerminal(@Path("id") id: Int, @Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Terminal>

    @DELETE("terminals/{id}")
    suspend fun deleteTerminal(@Path("id") id: Int): ApiResponse<Unit>

    // ---------- Attendance ----------
    @GET("attendance")
    suspend fun getAttendance(
        @Query("from") from: String? = null,
        @Query("to") to: String? = null,
        @Query("member_id") memberId: Int? = null,
        @Query("group_id") groupId: Int? = null,
        @Query("limit") limit: Int? = null
    ): ApiResponse<AttendanceList>

    @GET("attendance/rekap")
    suspend fun getRekap(
        @Query("periode") periode: String? = null,
        @Query("tanggal") tanggal: String? = null,
        @Query("bulan") bulan: String? = null,
        @Query("from") from: String? = null,
        @Query("to") to: String? = null,
        @Query("group_id") groupId: Int? = null
    ): ApiResponse<RekapData>

    // ---------- Card Changes ----------
    @GET("card-changes")
    suspend fun getCardChanges(
        @Query("member_id") memberId: Int? = null,
        @Query("group_id") groupId: Int? = null
    ): ApiResponse<List<CardChange>>

    @POST("card-changes")
    suspend fun createCardChange(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<Map<String, Any?>>

    // ---------- Logs ----------
    @GET("logs")
    suspend fun getLogs(
        @Query("action") action: String? = null,
        @Query("group_id") groupId: Int? = null
    ): ApiResponse<List<LogEntry>>

    // ---------- Settings WA ----------
    @GET("settings/wa")
    suspend fun getWaSettings(@Query("group_id") groupId: Int? = null): ApiResponse<WaSettingsData>

    @PUT("settings/wa")
    suspend fun updateWaSettings(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<WaSettingsData>

    // ---------- Presensi manual (opsional) ----------
    @POST("terminal/presensi")
    suspend fun tapPresensi(@Body body: Map<String, @JvmSuppressWildcards Any?>): ApiResponse<TapResult>
}

data class AttendanceList(val count: Int, val attendance: List<Attendance>)
```

### 7.4 Interceptor token + penanganan 401

```kotlin
class AuthInterceptor(private val tokenStore: TokenStore) : Interceptor {
    override fun intercept(chain: Interceptor.Chain): Response {
        val req = chain.request().newBuilder()
        tokenStore.token?.let { req.addHeader("Authorization", "Bearer $it") }
        return chain.proceed(req.build())
    }
}

// Di Repository — tangani 401 (token dicabut / kadaluarsa):
suspend fun <T> safeCall(block: suspend () -> ApiResponse<T>): Result<T> = try {
    val res = block()
    if (res.isSuccess) Result.success(res.data!!)
    else Result.failure ApiException(res.code, res.message)
} catch (e: HttpException) {
    if (e.code() == 401) { /* paksa logout -> layar login */ }
    Result.failure(e)
}
```

**Penyimpanan token:** jangan `SharedPreferences` biasa — pakai
`EncryptedSharedPreferences` / DataStore. Simpan juga `user.role` untuk
menyembunyikan menu superadmin vs admin.

### 7.5 Contoh alur layar "Rekap Bulanan"

```kotlin
// 1. Login sekali di layar login
val data = api.login(mapOf("username" to u, "password" to p)).data
tokenStore.save(data.api_token)

// 2. Layar rekap
val rekap = api.getRekap(periode = "bulanan", bulan = "2026-12").data
// -> tampilkan rekap.periode.label + list rekap.rekap

// 3. Detail kehadiran satu anggota
val att = api.getAttendance(from = "2026-12-01", to = "2026-12-31",
                            memberId = 1).data.attendance
```

---

## 8. Checklist Integrasi

- [ ] Login menyimpan `api_token` secara aman + menyertakan header Bearer
- [ ] Menangani **401** → logout paksa ke layar login (token bisa dicabut login ulang)
- [ ] Menampilkan `message` API ke user (aman ditampilkan, bahasa Indonesia)
- [ ] Menangani **422** → tampilkan `data.errors` (bila ada) di dekat field
- [ ] Menangani **409** `IMMUTABLE_DATA` → sarankan nonaktifkan, bukan hapus
- [ ] Role `superadmin` vs `admin` memfilter menu (admins & CRUD group hanya untuk superadmin)
- [ ] Format tanggal: `tap_date` = `YYYY-MM-DD`; `tap_time` = `YYYY-MM-DD HH:MM:SS`; tampilkan `tanggal`/`jam` terminal dalam `DD/MM/YYYY` & `HH:MM:SS`
- [ ] Emulator memakai `10.0.2.2`, perangkat fisik memakai IP LAN server
- [ ] Produksi memakai **HTTPS** + token disimpan terenkripsi

---

*Dokumen ini mengikuti implementasi `api/v1/` pada branch ini. Untuk detail
aturan bisnis (status presensi, immutability, notifikasi WA) lihat
[`projects.md`](../projects.md) §6–9.*
