# Firmware Terminal Presensi HadirQu (ESP32)

Sketch Arduino IDE untuk terminal presensi RFID: **ESP32 + MFRC522 + LCD I2C
20×4 + buzzer + LED**. Firmware mengirim tap kartu ke server HadirQu
(`POST /api/v1/terminal/presensi`) lalu menampilkan balasan server di LCD —
**waktu presensi ditentukan server**, bukan jam terminal.

Dokumen terkait: [`projects.md`](../projects.md) §7 & §10, [`README.md`](../README.md) §8.

---

## 1. Perangkat & Pinout

| Perangkat          | Pin                                        | Keterangan                     |
|--------------------|--------------------------------------------|--------------------------------|
| MFRC522 (RFID)     | `SS/SDA = GPIO5`, `RST = GPIO2`            | SPI default VSPI (SCK 18, MISO 19, MOSI 23) |
| Buzzer             | `GPIO12`                                   | Lihat catatan GPIO12 di bawah  |
| LED indikator      | `GPIO13` (`ledPin`)                        | Berkedip = presensi sukses     |
| LED sibuk          | `GPIO14` (`busyledPin`)                    | Menyala saat proses HTTP       |
| LCD I2C 20×4       | alamat `0x27`                              | SDA 21 / SCL 22 (default)      |
| RTC DS3231 *(v3, v4 mode 2/3)* | alamat `0x68`        | I2C bersama LCD (SDA 21 / SCL 22) — tidak bentrok dengan LCD. Pasang baterai CR2032 |
| microSD *(v3, v4 mode 2/3)*    | `CS = GPIO25`        | SPI bersama MFRC522 (SCK 18, MOSI 23, MISO 19) — CS terpisah |

> **Catatan GPIO12 (MTDI):** pin ini adalah *strapping pin* yang menentukan
> tegangan flash saat boot. Pastikan buzzer tidak menarik GPIO12 **HIGH**
> saat ESP32 reset (pakai buzzer pasif / transistor dengan default LOW),
> jika tidak, board bisa gagal boot.

### Skema koneksi singkat

```
MFRC522          ESP32            LCD I2C 20x4       ESP32
--------         -----            ------------       -----
SDA/SS   <-----> GPIO5            SDA        <-----> GPIO21
SCK      <-----> GPIO18           SCL        <-----> GPIO22
MOSI     <-----> GPIO23           VCC        <-----> 5V/3V3 (sesuai modul)
MISO     <-----> GPIO19           GND        <-----> GND
RST      <-----> GPIO2
3.3V     <-----> 3V3              Buzzer +   <-----> GPIO12 (via transistor)
GND      <-----> GND              LED 13/14  <-----> GPIO13 / GPIO14 (via resistor)

Modul microSD (v3)      ESP32        RTC DS3231 (v3)    ESP32
------------------      -----        ---------------    -----
CS (GPIO25)     <-----> GPIO25      SDA        <-----> GPIO21 (bersama LCD)
SCK/MOSI/MISO   <-----> GPIO18/23/19 (bersama MFRC522)  SCL        <-----> GPIO22 (bersama LCD)
VCC             <-----> 5V (modul biru ber-regulator)    VCC        <-----> 5V / 3V3 (sesuai modul)
GND             <-----> GND        GND        <-----> GND
```

> **Catatan v3:**
> - **CS microSD jangan memakai GPIO 0/2/12/13** — sudah dipakai / pin
>   strapping (GPIO13 = LED hasil, GPIO12 = buzzer, GPIO2 = RST MFRC522).
>   Default firmware: `PIN_SD_CS = 25` (alternatif aman: 26/32/33).
> - Modul RTC **DS3231** direkomendasikan (3,3 V aman untuk ESP32). Bila
>   memakai modul DS1307, pastikan modul tidak menarik SDA/SCL ke 5 V
>   (pin ESP32 tidak tahan 5 V) — atau pakai level shifter.
> - Kartu microSD harus **FAT32**; file antrean offline disimpan di
>   `/antrian.txt`.

## 2. Library Arduino IDE

Install via **Tools → Manage Libraries**:

| Library           | Pencari             | Keterangan                |
|-------------------|---------------------|---------------------------|
| **MFRC522**       | Miguel Balboa       | RFID RC522                |
| **LiquidCrystal_I2C** | Frank de Brabander (atau marcoschwartz) | LCD I2C |
| **ArduinoJson**   | Benoit Blanchon     | Parse balasan server      |
| **RTClib**        | Adafruit            | RTC DS3231 (v3 & v4 mode 2/3) |

Bawaan ESP32 core (tidak perlu install): `WiFi.h`, `WebServer.h`,
`HTTPClient.h`, `Preferences.h`, `SPI.h`, `SD.h`, `time.h`, `Wire.h`.

> Jika versi LiquidCrystal_I2C Anda tidak mengenal `lcd.init()`, ganti ke
> `lcd.begin()` (dua baris di fungsi `setup()`).

## 3. Konfigurasi & Upload

Tersedia **empat versi firmware** (sama-sama didukung):

| Folder | Versi | Perilaku koneksi WiFi | Catatan |
|--------|-------|------------------------|---------|
| `presensi_terminal/` | **v1** | Saat boot menunggu koneksi **20 detik**; gagal → mode AP | Perilaku lama — **tidak diubah** |
| `presensi_terminal_v2/` | **v2** | Saat boot menunggu koneksi hingga **5 menit** (mengulang `WiFi.begin()` tiap 20 detik); setelah 5 menit gagal → mode AP. Selama menunggu, **tahan tombol BOOT ±3 detik = langsung mode AP** (pengaturan tidak dihapus). Watchdog runtime: putus > 5 menit → mode AP | **Disarankan** — cocok untuk lokasi dengan router yang lambat hidup setelah mati lampu |
| `presensi_terminal_v3/` | **v3** | Sama dengan v2 | + **RTC DS3231** (jam/tanggal akurat tanpa WiFi, disinkronkan NTP saat online) + **microSD**: tap yang gagal dikirim (WiFi mati / server down) disimpan ke antrean offline lalu **otomatis dikirim ulang dengan waktu tap asli**. Butuh library `RTClib` + kartu microSD FAT32 |
| `presensi_terminal_v4/` | **v4** | **Pilih lewat `MODE_OPERASI` (1/2/3)** — lihat tabel mode di bawah | **Terbaru** — satu sketch untuk semua variasi hardware: `1` = full online (seperti v2, **tanpa** RTC/microSD), `2` = online + antrean offline (seperti v3), `3` = **full offline**: tap dicatat ke microSD **format CSV** dengan waktu RTC |

Selain perilaku di atas, semua versi identik (alur tap, portal konfigurasi,
reset pengaturan dengan tahan tombol BOOT saat power-on, dll). Versi firmware
tampil di LCD saat boot (`HWID: ... | FW vX.Y`) dan di halaman konfigurasi AP.

### Mode Operasi (firmware v4)

Atur `#define MODE_OPERASI` di **awal** `presensi_terminal_v4.ino`
(sebelum baris `#include`), lalu upload:

| Mode | Nama | Perilaku | Hardware |
|------|------|----------|----------|
| `1` | **Full online** | Tap langsung ke server (identik firmware v2). WiFi mati → tap ditolak di LCD | ESP32 + MFRC522 + LCD + buzzer + LED — **TANPA** RTC & microSD |
| `2` | **Online + simpan** | Tap ke server; bila gagal (WiFi mati / server down) disimpan ke antrean `/antrian.txt` di microSD dan **otomatis dikirim ulang** saat online dengan waktu tap asli (identik firmware v3) | + RTC DS3231 + microSD *(opsional — degradasi mulus bila tidak terpasang)* |
| `3` | **Full offline** | Tanpa WiFi/server. Setiap tap dicatat ke microSD **format CSV** dengan waktu RTC | + RTC DS3231 + microSD *(wajib)* |

**Format CSV mode 3** — folder per bulan, file per tanggal:

```
/12-2026/07-12-2026.csv        <- folder MM-YYYY, file DD-MM-YYYY.csv

tanggal,jam,rfid,hwid
07-12-2026,07:30:11,04A1B2C3D4,A1B2
07-12-2026,16:05:42,04A1B2C3D4,A1B2
```

- Baris judul kolom otomatis ditulis saat file dibuat; folder/file dibuat
  otomatis saat ada tap pertama pada hari/bulan tersebut.
- Kolom `tanggal` = `DD-MM-YYYY`, `jam` = `HH:MM:SS` (waktu RTC),
  `rfid` = UID kartu, `hwid` = kode terminal.
- LCD tap sukses: "PRESENSI TERSIMPAN" + path file CSV di layar.
- Bila perangkat bermasalah, LCD menampilkan `SD ERROR!!` / `RTC ERROR!!`
  (mode 3 membutuhkan keduanya untuk data yang valid).

1. Buka sketch yang diinginkan dengan Arduino IDE
   (`presensi_terminal/`, `presensi_terminal_v2/`, `presensi_terminal_v3/`,
   atau `presensi_terminal_v4/` — untuk v4, atur `MODE_OPERASI` lebih dulu).
2. **Ubah HWID** di bagian atas sketch — 4 digit HEX, **unik per unit**
   (harus cocok dengan data di web HadirQu → Admin → Terminal):

   ```cpp
   #define HWID "A1B2"                 // 4 digit HEX unik per unit!
   const char* SERVER_URL_DEFAULT =
       "http://192.168.1.10/presensi_rfid/api/v1/terminal/presensi";
   ```

   URL server hanya *default* — dapat diganti kapan saja lewat halaman web
   konfigurasi (tersimpan di NVS, tanpa flash ulang).
3. Pilih board **ESP32 Dev Module**, pilih port yang benar, lalu **Upload**.
4. Buka **Serial Monitor 115200** untuk melihat log boot (opsional).

## 4. Konfigurasi WiFi (Mode AP)

Saat pertama kali (pengaturan WiFi masih kosong di NVS) **atau** WiFi gagal
terhubung > 2 menit, terminal berjalan sebagai Access Point:

- SSID hotspot: **`presensiterminal_<HWID>`** (contoh: `presensiterminal_A1B2`, tanpa password)
- LCD menampilkan SSID + IP (**`192.168.4.1`**) + petunjuk

Langkah:

1. Sambungkan laptop/HP ke hotspot tersebut.
2. Buka **`http://192.168.4.1`** — halaman konfigurasi berisi:
   - **Scan WiFi** sekitar → pilih SSID (atau ketik manual)
   - **Password WiFi**
   - **URL Server Presensi** — diakhiri `/api/v1/terminal/presensi`
   - Tombol **Simpan & Restart** → tersimpan ke NVS → restart → mode STA
   - Tombol **Reset Pengaturan** (kembali ke mode AP)
3. Setelah restart, terminal menyambung ke WiFi, sinkron **NTP (WIB)**,
   dan menampilkan `SIAP — TEMPEL KARTU`.

> Halaman konfigurasi juga dapat diakses saat mode STA (buka IP terminal di
> browser) untuk mengganti WiFi/server tanpa flash ulang.

**Reset cepat tanpa browser:** tahan **tombol BOOT (GPIO0)** pada board saat
power-on/reset selama ±3 detik → pengaturan WiFi/server dihapus → terminal
kembali ke mode AP.

## 5. Operasional

- Layar idle: `HadirQu | HWID`, IP + sinyal, `SIAP — TEMPEL KARTU`, jam & tanggal (NTP).
- Tempelkan kartu → terminal POST `{hwid, rfid}` → LCD menampilkan balasan server:

  ```
  >> PRESENSI MASUK <<
  Budi Santoso
  Status : HADIR
  07:52  07/12/2026
  ```

  - Bip **1×** + LED berkedip = presensi tercatat (atau info sudah tercatat)
  - Bip **3×** = gagal (kartu tak dikenal, anggota nonaktif, server error, dst.)
- **Debounce**: kartu yang sama diabaikan selama 3 detik (server juga memiliki
  guard anti-double-tap 60 detik).
- WiFi putus → otomatis sambung ulang; gagal > 2 menit → kembali ke mode AP.

## 6. Troubleshooting

| Gejala | Solusi |
|--------|--------|
| WiFi sering masuk mode AP setelah mati lampu | Router belum selesai booting saat ESP32 mencoba koneksi — gunakan **firmware v2** (`presensi_terminal_v2/`) yang menunggu koneksi hingga 5 menit |
| Error kompilasi `'HasilPresensi' does not name a type` | Firmware lama — perbarui ke versi terbaru (`hasil_presensi.h` + `presensi_terminal.ino`). Penyebabnya: auto-prototype Arduino IDE menyisipkan prototipe sebelum definisi struct; struct kini ada di header terpisah |
| Warning `LiquidCrystal I2C claims to run on avr architecture(s)` | Hanya peringatan metadata library (ditulis untuk AVR) — **tidak berbahaya**, kompilasi & program tetap jalan di ESP32. Boleh diabaikan |
| LCD blank | Cek alamat I2C (coba `0x3F`), jalankan sketch scanner I2C |
| `MFRC522 siap (versi reg 0x00)` | Wiring SPI salah — cek SS=5, RST=2, MOSI/MISO/SCK |
| Terus `Server tidak terjangkau` | Cek URL server (harus `/api/v1/terminal/presensi`) & koneksi jaringan |
| `TERMINAL_TIDAK_TERDAFTAR` | HWID belum didaftarkan / terminal nonaktif di Admin → Terminal |
| `KARTU_TIDAK_DITEMUKAN` | RFID kartu belum terdaftar di data anggota group terminal |
| Board gagal boot saat buzzer terpasang | GPIO12 tertarik HIGH — pasang transistor / buzzer pasif |
| Ingin ganti WiFi | Buka halaman konfigurasi → Reset Pengaturan, atau erase flash |

## 7. Keamanan

- HWID bersifat *public* (tercetak di unit); keamanan utama ada di server
  (validasi HWID → group, RFID → anggota, guard anti-double-tap).
- Hotspot konfigurasi **tanpa password** hanya untuk seting awal —
  setelah terdaftar ke WiFi, matikan/restart terminal agar tidak berlama-lama
  di mode AP.
