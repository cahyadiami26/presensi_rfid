/*
 * =====================================================================
 *  HadirQu — Terminal Presensi RFID (ESP32)  —  FIRMWARE v4
 * =====================================================================
 *  Perangkat : ESP32 + MFRC522 + LCD I2C 20x4 + buzzer + LED
 *             (+ RTC DS3231 & microSD — sesuai MODE_OPERASI)
 *  Firmware  : Arduino IDE (board: ESP32 Dev Module)
 *
 *  MODE OPERASI dipilih lewat #define MODE_OPERASI di bawah (sebelum
 *  upload — lihat komentar di sana):
 *    1 = FULL ONLINE   — langsung ke server (perilaku firmware v2).
 *                        Hardware TANPA RTC & microSD.
 *    2 = ONLINE+SIMPAN — online; tap yang gagal dikirim (WiFi mati /
 *                        server down) disimpan ke microSD lalu dikirim
 *                        ulang otomatis dengan waktu tap ASLI saat
 *                        online (perilaku firmware v3).
 *                        Hardware: + RTC DS3231 + microSD (degradasi
 *                        mulus bila salah satu tidak terpasang).
 *    3 = FULL OFFLINE  — tanpa WiFi/server; setiap tap dicatat ke
 *                        microSD format CSV dengan waktu RTC —
 *                        folder per bulan (/MM-YYYY/), file per tanggal
 *                        (DD-MM-YYYY.csv).
 *                        Hardware: + RTC DS3231 + microSD (WAJIB).
 *
 *  Alur kerja:
 *    1. Boot -> baca WiFi/server dari NVS (Preferences).
 *       Belum ada pengaturan -> mode AP "presensiterminal_<HWID>"
 *       + halaman web konfigurasi (scan WiFi, simpan, restart).
 *    2. Mode STA -> NTP (WIB) -> sinkronkan RTC -> LCD "SIAP — TEMPEL KARTU".
 *       (mode 3: tanpa WiFi — langsung siap dengan waktu RTC)
 *    3. Tap kartu -> mode 1/2: POST {hwid, rfid} ke server -> balasan di
 *       LCD (mode 2: kiriman gagal disimpan ke antrean microSD, dikirim
 *       ulang dengan "waktu" asli). Mode 3: tulis baris CSV ke microSD.
 *
 *  Library (Library Manager Arduino IDE):
 *    - MFRC522            (Miguel Balboa)
 *    - LiquidCrystal_I2C  (Frank de Brabander / marcoschwartz)
 *    - ArduinoJson        (Benoit Blanchon)
 *    - RTClib             (Adafruit) — RTC DS3231 (hanya mode 2/3)
 *  Bawaan ESP32 core: WiFi.h, WebServer.h, HTTPClient.h, Preferences.h,
 *                     SPI.h, SD.h (mode 2/3), time.h
 *
 *  Dokumen terkait: projects.md §6-7 & §10, README.md §8.
 * =====================================================================
 */

// Tipe HasilPresensi + prototipe fungsi — di header terpisah agar aman
// terhadap auto-prototype Arduino IDE (lihat komentar di file tersebut).
// Sengaja menjadi include PERTAMA agar tipe selalu dikenal paling awal.
#include "hasil_presensi.h"

// ================== MODE OPERASI (pilih sebelum upload) ==================
//  (WAJIB di atas baris #include — dipakai preprocessor sejak di sini)
#define MODE_OPERASI 2
//  1 = FULL ONLINE   : langsung ke server (perilaku firmware v2).
//                      Hardware TANPA RTC & microSD.
//  2 = ONLINE+SIMPAN : online + antrean offline di microSD, otomatis
//                      dikirim ulang saat online (perilaku firmware v3).
//  3 = FULL OFFLINE  : tanpa WiFi; tap dicatat ke microSD format CSV
//                      (folder /MM-YYYY/, file DD-MM-YYYY.csv) dengan
//                      waktu RTC DS3231.
// ========================================================================

#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include <Preferences.h>
#include <SPI.h>
#include <time.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <MFRC522.h>
#include <ArduinoJson.h>
#if MODE_OPERASI >= 2
#include <RTClib.h>   // RTC DS3231 (library Adafruit) — mode 2/3
#include <SD.h>       // kartu microSD (bawaan ESP32 core) — mode 2/3
#endif

/* =====================================================================
 *  KONFIGURASI PER UNIT — ubah bagian ini untuk setiap terminal!
 * ===================================================================== */
#define HWID "A1B2"   // 4 digit HEX, UNIK per unit terminal (wajib terdaftar
                      // di web HadirQu: Admin -> Terminal)

// Catatan: MODE_OPERASI dipilih di ATAS (sebelum baris #include) —
// lihat blok "MODE OPERASI" di awal file ini.

#define FW_VERSI "4.0"  // versi firmware (tampil di LCD boot & portal)

// URL endpoint presensi server (default; dapat diganti via halaman web
// konfigurasi tanpa flash ulang — tersimpan di NVS)
const char* SERVER_URL_DEFAULT =
    "http://192.168.1.10/presensi_rfid/api/v1/terminal/presensi";

/* =====================================================================
 *  PINOUT (sesuai rancangan projects.md §10.1)
 * ===================================================================== */
#define SS_PIN        5    // MFRC522 SDA/SS
#define RST_PIN       2    // MFRC522 RST
#define PIN_BUZZER   12    // Buzzer (pasif/aktif) — hati-hati GPIO12 = pin
                           // strapping; jaga agar tidak tertarik HIGH saat boot
#define ledPin       13    // LED indikator hasil presensi
#define busyledPin   14    // LED sibuk (menyala saat proses HTTP)
#define PIN_SD_CS    25    // CS modul microSD (bus SPI bersama MFRC522)
                           // JANGAN pakai 0/2/12/13 — sudah dipakai/strapping
// LCD I2C 20x4: alamat 0x27, SDA/SCL default board (ESP32: SDA 21, SCL 22)
// RTC DS3231   : I2C bersama LCD (SDA 21 / SCL 22), alamat 0x68

/* =====================================================================
 *  OBJEK GLOBAL
 * ===================================================================== */
LiquidCrystal_I2C lcd(0x27, 20, 4);
MFRC522 mfrc522(SS_PIN, RST_PIN);
WebServer server(80);
Preferences prefs;
#if MODE_OPERASI >= 2
RTC_DS3231 rtc;       // RTC DS3231 di bus I2C (bersama LCD) — mode 2/3
bool rtcOk = false;   // RTC terdeteksi
bool sdOk  = false;   // kartu microSD terbaca
#endif

String wifiSsid      = "";
String wifiPass      = "";
String serverUrl     = "";
bool   modeAP        = false;

// Debounce kartu: UID yang sama diabaikan selama beberapa detik
// (server juga punya guard 60 detik — ini sekadar mengurangi spam HTTP)
String lastUid       = "";
unsigned long lastUidMs = 0;
const unsigned long UID_COOLDOWN_MS = 3000;

// Tampilan hasil terakhir di LCD
unsigned long hasilTampilSampai = 0;

// Watchdog koneksi WiFi (STA)
unsigned long wifiPutusSejak   = 0;
unsigned long percobaanUlangMs = 0;
const unsigned long WIFI_COBA_ULANG_MS    = 20000;  // ulangi WiFi.begin() tiap 20 detik
const unsigned long WIFI_BOOT_GRACE_MS    = 300000; // v2: saat boot, tunggu koneksi maks 5 MENIT
                                                    // sebelum kembali ke mode AP (v1: 20 detik)
const unsigned long WIFI_AP_FALLBACK_MS   = 300000; // v2: runtime putus > 5 menit -> mode AP (v1: 2 menit)

// v3: antrean tap offline di microSD
#define ANTRIAN_FILE      "/antrian.txt"   // format baris: "Y-m-d H:i:s|UID"
#define ANTRIAN_FILE_TMP  "/antrian.tmp"
#define ANTRIAN_MAKS      500              // batas baris antrean (cegah SD penuh)
unsigned long syncTerakhir = 0;
const unsigned long SYNC_INTERVAL_MS = 15000; // kirim antrean tiap 15 detik

// NTP (WIB = UTC+7, tanpa DST)
const long  GMT_OFFSET_SEC = 7 * 3600;
const int   NTP_DAYLIGHT   = 0;

/* =====================================================================
 *  HELPER LCD & BUZZER
 * ===================================================================== */

// Tampilkan 4 baris, dipotong/dipad hingga tepat 20 karakter
void lcdShow(const String &l1, const String &l2, const String &l3, const String &l4) {
  String baris[4] = {l1, l2, l3, l4};
  for (int i = 0; i < 4; i++) {
    if (baris[i].length() > 20) baris[i] = baris[i].substring(0, 20);
    while (baris[i].length() < 20) baris[i] += ' ';
    lcd.setCursor(0, i);
    lcd.print(baris[i]);
  }
}

void beep(int kali) {
  for (int i = 0; i < kali; i++) {
    digitalWrite(PIN_BUZZER, HIGH);
    delay(80);
    digitalWrite(PIN_BUZZER, LOW);
    if (i < kali - 1) delay(80);
  }
}

void indikatorSukses() {
  beep(1);
  for (int i = 0; i < 3; i++) {
    digitalWrite(ledPin, HIGH); delay(120);
    digitalWrite(ledPin, LOW);  delay(120);
  }
}

void indikatorGagal() {
  beep(3);
  digitalWrite(ledPin, HIGH); delay(600);
  digitalWrite(ledPin, LOW);
}

/* =====================================================================
 *  WAKTU (NTP)
 * ===================================================================== */
bool ambilWaktu(struct tm &info) {
  // RTC DS3231 sebagai sumber utama bila terpasang (tetap jalan saat
  // WiFi mati); fallback ke jam sistem (NTP).
#if MODE_OPERASI >= 2
  if (rtcOk) {
    DateTime dt = rtc.now();
    memset(&info, 0, sizeof(info));
    info.tm_year = dt.year() - 1900;
    info.tm_mon  = dt.month() - 1;
    info.tm_mday = dt.day();
    info.tm_hour = dt.hour();
    info.tm_min  = dt.minute();
    info.tm_sec  = dt.second();
    info.tm_wday = dt.dayOfTheWeek();
    info.tm_isdst = 0;
    return true;
  }
#endif
  return getLocalTime(&info, 200);
}

String jamStr() {
  struct tm info;
  if (!ambilWaktu(info)) return "--:--:--";
  char buf[9];
  strftime(buf, sizeof(buf), "%H:%M:%S", &info);
  return String(buf);
}

String jamPendekStr() {
  struct tm info;
  if (!ambilWaktu(info)) return "--:--";
  char buf[6];
  strftime(buf, sizeof(buf), "%H:%M", &info);
  return String(buf);
}

String tanggalStr() {
  struct tm info;
  if (!ambilWaktu(info)) return "--/--/----";
  char buf[11];
  strftime(buf, sizeof(buf), "%d/%m/%Y", &info);
  return String(buf);
}

/* =====================================================================
 *  RTC DS3231 & PENYIMPANAN LOKAL (microSD) — firmware v4 mode 2/3
 * ===================================================================== */
#if MODE_OPERASI >= 2

// Salin waktu dari NTP (jam sistem) ke RTC — dipanggil saat online.
void sinkronkanRtcDariNtp() {
  if (!rtcOk) return;
  struct tm info;
  if (getLocalTime(&info, 5000)) {
    rtc.adjust(DateTime(info.tm_year + 1900, info.tm_mon + 1, info.tm_mday,
                        info.tm_hour, info.tm_min, info.tm_sec));
    Serial.println("[RTC] Waktu disinkronkan dari NTP.");
  } else {
    Serial.println("[RTC] NTP belum siap — sinkronisasi RTC ditunda.");
  }
}

// Waktu sekarang sebagai "Y-m-d H:i:s" (baris antrean & field "waktu").
String formatWaktuSql() {
  struct tm info;
  if (!ambilWaktu(info)) return "";
  char buf[20];
  strftime(buf, sizeof(buf), "%Y-%m-%d %H:%M:%S", &info);
  return String(buf);
}

// Jumlah baris tap yang masih menunggu di antrean offline.
int hitungAntrean() {
  if (!sdOk) return 0;
  File f = SD.open(ANTRIAN_FILE, FILE_READ);
  if (!f) return 0;
  int n = 0;
  while (f.available()) {
    String line = f.readStringUntil('\n');
    line.trim();
    if (line.length() > 0) n++;
  }
  f.close();
  return n;
}

// Simpan satu tap ke antrean offline: "Y-m-d H:i:s|UID".
bool antrekanTap(const String &uid, const String &waktuSql) {
  if (!sdOk || waktuSql.length() == 0) {
    Serial.println("[Antrean] Tidak bisa menyimpan (SD/waktu tidak siap).");
    return false;
  }
  if (hitungAntrean() >= ANTRIAN_MAKS) {
    Serial.println("[Antrean] Penuh! Tap tidak dapat disimpan.");
    return false;
  }
  File f = SD.open(ANTRIAN_FILE, FILE_WRITE);
  if (!f) {
    Serial.println("[Antrean] Gagal membuka file antrean.");
    return false;
  }
  f.println(waktuSql + "|" + uid);
  f.close();
  Serial.println("[Antrean] Tap offline disimpan: " + waktuSql + " " + uid);
  return true;
}

// Kirim seluruh antrean ke server berurutan. Baris yang sudah diproses
// server (HTTP 2xx/4xx) dihapus; galat jaringan/5xx ditulis ulang untuk
// dicoba lagi nanti (file antrean dibangun ulang via file sementara).
void kirimAntrean() {
  if (!sdOk) return;
  File in = SD.open(ANTRIAN_FILE, FILE_READ);
  if (!in) return;

  SD.remove(ANTRIAN_FILE_TMP);
  File out = SD.open(ANTRIAN_FILE_TMP, FILE_WRITE);
  if (!out) {
    in.close();
    return;
  }

  int terkirim = 0, sisa = 0;
  while (in.available()) {
    String line = in.readStringUntil('\n');
    line.trim();
    if (line.length() == 0) continue;

    int p = line.indexOf('|');
    if (p <= 0 || p >= (int) line.length() - 1) continue; // baris rusak -> buang

    String waktuSql = line.substring(0, p);
    String uid      = line.substring(p + 1);
    HasilPresensi h = kirimPresensi(uid, waktuSql);

    if (h.ok && h.httpCode >= 200 && h.httpCode < 500) {
      terkirim++; // server sudah memproses (OK / SUDAH_* / ditolak permanen)
    } else {
      out.println(line); // galat jaringan / 5xx -> coba lagi nanti
      sisa++;
    }
  }
  in.close();
  out.close();

  SD.remove(ANTRIAN_FILE);
  SD.rename(ANTRIAN_FILE_TMP, ANTRIAN_FILE);
  Serial.printf("[Antrean] Sinkron: %d terkirim, %d tersisa.\n", terkirim, sisa);
}

#endif /* MODE_OPERASI >= 2 */

#if MODE_OPERASI == 3
/* =====================================================================
 *  MODE 3 — FULL OFFLINE: catat tap ke CSV di microSD
 *  Struktur: folder per bulan  /MM-YYYY/
 *            file per tanggal  DD-MM-YYYY.csv
 *            kolom             tanggal,jam,rfid,hwid
 * ===================================================================== */

String namaFolderBulan(const struct tm &info) {
  char buf[12];
  snprintf(buf, sizeof(buf), "/%02d-%04d", info.tm_mon + 1, info.tm_year + 1900);
  return String(buf);
}

String namaFileTanggal(const struct tm &info) {
  char buf[16];
  snprintf(buf, sizeof(buf), "%02d-%02d-%04d.csv", info.tm_mday, info.tm_mon + 1, info.tm_year + 1900);
  return String(buf);
}

// Simpan satu baris tap ke CSV. Hasil & pesan diisi ke h untuk LCD.
bool simpanCsv(const String &uid, HasilPresensi &h) {
  h.ok = false;

  struct tm info;
  if (!ambilWaktu(info)) {
    h.code    = "WAKTU_BELUM_SIAP";
    h.message = "Jam RTC/NTP belum siap";
    return false;
  }
  if (!sdOk) {
    h.code    = "GAGAL_SIMPAN";
    h.message = "microSD tidak terbaca";
    return false;
  }

  String folder = namaFolderBulan(info);
  String path   = folder + "/" + namaFileTanggal(info);

  SD.mkdir(folder.c_str()); // bila sudah ada -> gagal, diabaikan
  File f = SD.open(path.c_str(), FILE_WRITE);
  if (!f) {
    Serial.println("[CSV] Gagal membuka " + path);
    h.code    = "GAGAL_SIMPAN";
    h.message = "Gagal membuka file CSV";
    return false;
  }

  if (f.size() == 0) f.println("tanggal,jam,rfid,hwid"); // baris judul
  char tgl[12], jam[10];
  strftime(tgl, sizeof(tgl), "%d-%m-%Y", &info);
  strftime(jam, sizeof(jam), "%H:%M:%S", &info);
  f.println(String(tgl) + "," + String(jam) + "," + uid + "," + HWID);
  f.close();

  Serial.println("[CSV] Tercatat: " + String(tgl) + " " + String(jam) + " " + uid + " -> " + path);
  h.ok      = true;
  h.code    = "TERSIMPAN_CSV";
  h.message = path;
  h.tanggal = tgl;
  h.jam     = jam;
  return true;
}

#endif /* MODE_OPERASI == 3 */

/* =====================================================================
 *  LAYAR IDLE
 * ===================================================================== */
void lcdIdle() {
#if MODE_OPERASI == 3
  lcdShow("HadirQu | HWID " HWID,
          !sdOk ? "SD ERROR!!" : (!rtcOk ? "RTC ERROR!!" : "MODE OFFLINE v" FW_VERSI),
          "SIAP - TEMPEL KARTU",
          tanggalStr() + "  " + jamPendekStr());
#else
  String ip = modeAP ? WiFi.softAPIP().toString() : WiFi.localIP().toString();
  String sinyal = modeAP ? "AP" : ("WiFi " + String(WiFi.RSSI()) + "dBm");
  lcdShow("HadirQu | HWID " HWID,
          ip + "  " + sinyal,
          "SIAP - TEMPEL KARTU",
          tanggalStr() + "  " + jamPendekStr());
#endif
}

/* =====================================================================
 *  WIFI — MODE STA
 * ===================================================================== */
bool connectSTA() {
  // v2: coba koneksi hingga WIFI_BOOT_GRACE_MS (5 menit). Selama menunggu,
  // WiFi.begin() diulang tiap WIFI_COBA_ULANG_MS (20 detik) — cocok untuk
  // kasus mati lampu di mana router masih booting saat ESP32 sudah hidup.
  // Tahan tombol BOOT (GPIO0) ±3 detik -> langsung ke mode AP (tanpa hapus
  // pengaturan).
  Serial.printf("[WiFi] Menyambung ke \"%s\" (batas tunggu %lu detik)...\n",
                wifiSsid.c_str(), WIFI_BOOT_GRACE_MS / 1000);
  WiFi.mode(WIFI_STA);
  WiFi.begin(wifiSsid.c_str(), wifiPass.c_str());

  unsigned long mulai         = millis();
  unsigned long mulaiCoba     = mulai;   // awal percobaan (WiFi.begin) saat ini
  unsigned long tampilTerakhir = 0;
  unsigned long bootDitahan   = 0;       // lama tombol BOOT ditekan berturut

  while (WiFi.status() != WL_CONNECTED && millis() - mulai < WIFI_BOOT_GRACE_MS) {
    delay(250);
    digitalWrite(busyledPin, !digitalRead(busyledPin)); // kedip sibuk

    // Ulangi sambungan tiap WIFI_COBA_ULANG_MS bila belum terhubung
    if (millis() - mulaiCoba > WIFI_COBA_ULANG_MS) {
      Serial.println("[WiFi] Belum terhubung -> ulangi sambungan...");
      WiFi.disconnect();
      WiFi.begin(wifiSsid.c_str(), wifiPass.c_str());
      mulaiCoba = millis();
    }

    // Progres di LCD (diperbarui per detik): sisa waktu tunggu
    if (millis() - tampilTerakhir > 1000) {
      tampilTerakhir = millis();
      unsigned long sisaDetik = (WIFI_BOOT_GRACE_MS - (millis() - mulai)) / 1000;
      String sisa = String(sisaDetik / 60) + ":" +
                    (sisaDetik % 60 < 10 ? "0" : "") + String(sisaDetik % 60);
      lcdShow("HadirQu Terminal " HWID,
              "Menyambung WiFi...",
              wifiSsid.substring(0, 20),
              "Sisa " + sisa + " (BOOT=AP)");
    }

    // Tahan tombol BOOT ±3 detik selama menunggu -> langsung mode AP
    if (digitalRead(0) == LOW) {
      bootDitahan += 250;
      if (bootDitahan >= 3000) {
        Serial.println("[WiFi] Tombol BOOT ditahan -> langsung mode AP.");
        digitalWrite(busyledPin, LOW);
        beep(1);
        return false;
      }
    } else {
      bootDitahan = 0;
    }
  }
  digitalWrite(busyledPin, LOW);

  if (WiFi.status() == WL_CONNECTED) {
    Serial.printf("[WiFi] Terhubung. IP: %s\n", WiFi.localIP().toString().c_str());
    return true;
  }
  Serial.println("[WiFi] Gagal terhubung dalam 5 menit.");
  return false;
}

/* =====================================================================
 *  WIFI — MODE AP + PORTAL KONFIGURASI
 * ===================================================================== */
void startAPMode() {
  modeAP = true;
  String namaAP = "presensiterminal_" HWID;

  WiFi.mode(WIFI_AP_STA); // STA aktif agar bisa scan jaringan sekitar
  WiFi.softAP(namaAP.c_str()); // tanpa password (open)

  Serial.printf("[AP] Hotspot \"%s\" aktif di %s\n",
                namaAP.c_str(), WiFi.softAPIP().toString().c_str());

  lcdShow("MODE KONFIGURASI AP",
          "SSID: " + namaAP,
          "Buka http://" + WiFi.softAPIP().toString(),
          "untuk seting WiFi");
}

/* =====================================================================
 *  WATCHDOG KONEKSI (mode STA)
 * ===================================================================== */
void maintainWiFi() {
  if (modeAP) return;

  if (WiFi.status() == WL_CONNECTED) {
    if (wifiPutusSejak != 0) {
      // baru tersambung kembali -> sinkronkan RTC dari NTP (mode 2/3)
#if MODE_OPERASI >= 2
      sinkronkanRtcDariNtp();
#endif
    }
    wifiPutusSejak = 0;
    return;
  }

  // WiFi putus — coba sambung ulang berkala
  if (wifiPutusSejak == 0) {
    wifiPutusSejak = millis();
    Serial.println("[WiFi] Koneksi terputus!");
    lcdShow("HadirQu Terminal " HWID,
            "WiFi terputus!",
            "Menyambung ulang...",
            tanggalStr() + "  " + jamPendekStr());
  }

  if (millis() - percobaanUlangMs > 10000) {
    percobaanUlangMs = millis();
    Serial.println("[WiFi] Percobaan sambung ulang...");
    WiFi.disconnect();
    WiFi.begin(wifiSsid.c_str(), wifiPass.c_str());
  }

  // Putus terlalu lama -> kembali ke mode AP agar bisa dikonfigurasi
  if (millis() - wifiPutusSejak > WIFI_AP_FALLBACK_MS) {
    Serial.println("[WiFi] Putus terlalu lama -> mode AP.");
    startAPMode();
  }
}

/* =====================================================================
 *  KIRIM PRESENSI KE SERVER
 *  Balasan: {code, message, data{nama, jenis, status_label, tanggal, jam, ...}}
 *  (struct HasilPresensi & prototipe ada di hasil_presensi.h)
 * ===================================================================== */

HasilPresensi kirimPresensi(const String &uid, const String &waktuReplay) {
  HasilPresensi h;
  h.ok = false;
  h.httpCode = 0;

  if (WiFi.status() != WL_CONNECTED) {
    h.code = "OFFLINE";
    h.message = "WiFi tidak terhubung";
    return h;
  }

  // Payload JSON: hwid + rfid (+ info sinyal). Field "waktu" hanya diisi
  // saat replay antrean offline (format "Y-m-d H:i:s") — server memakainya
  // sebagai waktu tap; tanpa field ini, server memakai waktu server.
  String payload = "{\"hwid\":\"" HWID "\",\"rfid\":\"" + uid +
                   "\",\"rssi\":" + String(WiFi.RSSI());
  if (waktuReplay.length() > 0) {
    payload += ",\"waktu\":\"" + waktuReplay + "\"";
  }
  payload += "}";

  Serial.println("[HTTP] POST " + serverUrl);
  Serial.println("[HTTP] " + payload);

  HTTPClient http;
  http.setTimeout(8000);
  if (!http.begin(serverUrl)) {
    h.code = "SERVER_ERROR";
    h.message = "URL server tidak valid";
    return h;
  }
  http.addHeader("Content-Type", "application/json");

  int httpCode = http.POST(payload);
  h.httpCode = httpCode;
  if (httpCode <= 0) {
    h.code = "SERVER_ERROR";
    h.message = "Server tidak terjangkau";
    Serial.printf("[HTTP] Gagal: %s\n", http.errorToString(httpCode).c_str());
    http.end();
    return h;
  }

  String body = http.getString();
  http.end();
  Serial.printf("[HTTP] %d: %s\n", httpCode, body.c_str());

  // Parse balasan
  DynamicJsonDocument doc(2048);
  if (deserializeJson(doc, body)) {
    h.code = "SERVER_ERROR";
    h.message = "Balasan server tidak valid";
    return h;
  }

  h.ok      = true;
  h.code    = (const char*) (doc["code"] | "");
  h.message = (const char*) (doc["message"] | "");
  JsonObject data = doc["data"];
  if (!data.isNull()) {
    h.nama        = (const char*) (data["nama"] | "");
    h.jenis       = (const char*) (data["jenis"] | "");
    h.statusLabel = (const char*) (data["status_label"] | "");
    h.tanggal     = (const char*) (data["tanggal"] | "");
    h.jam         = (const char*) (data["jam"] | "");
  }
  return h;
}

/* =====================================================================
 *  PROSES TAP KARTU
 * ===================================================================== */
void tampilkanHasil(const HasilPresensi &h) {
  if (h.code == "OK") {
    // Sukses presensi — contoh tampilan projects.md §7.4
    String judul = (h.jenis == "pulang") ? ">> PRESENSI PULANG <<" : ">> PRESENSI MASUK <<";
    lcdShow(judul,
            h.nama,
            "Status : " + h.statusLabel,
            h.jam + "  " + h.tanggal);
    indikatorSukses();
  } else if (h.code == "SUDAH_MASUK" || h.code == "SUDAH_PULANG" || h.code == "SUDAH_LENGKAP") {
    // Sudah tercatat sebelumnya — informasi (tetap bip ringan)
    lcdShow("INFO PRESENSI",
            h.nama.length() ? h.nama : String("(sudah tercatat)"),
            h.message.substring(0, 20),
            h.message.length() > 20 ? h.message.substring(20, 40) : (h.jam + "  " + h.tanggal));
    beep(1);
  } else if (h.code == "TERSIMPAN_CSV") {
    // mode 3: tap dicatat ke CSV di microSD (full offline)
    lcdShow(">> PRESENSI TERSIMPAN <<",
            h.nama,
            h.message.substring(0, 20),
            jamPendekStr() + "  " + tanggalStr());
    indikatorSukses();
  } else if (h.code == "TERSIMPAN") {
    // v3: tap tersimpan di antrean offline (microSD) — dikirim saat online
    lcdShow("TERSIMPAN OFFLINE",
            h.message.substring(0, 20),
            "Akan dikirim saat online",
            jamPendekStr() + "  " + tanggalStr());
    beep(1);
  } else {
    // Galat: KARTU_TIDAK_DITEMUKAN, ANGGOTA_NONAKTIF, TERMINAL_TIDAK_TERDAFTAR,
    //        SERVER_ERROR, OFFLINE, ...
    lcdShow("!! " + h.code,
            h.message.substring(0, 20),
            h.message.length() > 20 ? h.message.substring(20, 40) : "",
            jamPendekStr() + "  " + tanggalStr());
    indikatorGagal();
  }
  hasilTampilSampai = millis() + 4000; // tampilkan 4 detik, lalu kembali ke idle
}

void prosesKartu(const String &uid) {
  Serial.println("[RFID] Kartu: " + uid);

  digitalWrite(busyledPin, HIGH);
  lcdShow("HadirQu Terminal " HWID,
          "Memproses kartu...",
          uid,
          "");

#if MODE_OPERASI == 3
  // Mode 3 (full offline): catat tap ke CSV di microSD dengan waktu RTC.
  digitalWrite(busyledPin, LOW);
  HasilPresensi h;
  h.ok = false;
  h.httpCode = 0;
  h.nama = uid;
  simpanCsv(uid, h);
  tampilkanHasil(h);
#else
  HasilPresensi h = kirimPresensi(uid, "");
  digitalWrite(busyledPin, LOW);

#if MODE_OPERASI == 2
  // Mode 2: kiriman gagal karena jaringan/server -> simpan ke antrean
  // offline (microSD) agar tap tidak hilang; dikirim ulang otomatis saat
  // online dengan waktu tap asli.
  if (!h.ok && (h.code == "OFFLINE" || h.code == "SERVER_ERROR")) {
    String waktuSql = formatWaktuSql();
    if (antrekanTap(uid, waktuSql)) {
      h.ok      = true;
      h.code    = "TERSIMPAN";
      h.message = "Antre offline: " + String(hitungAntrean()) + " tap";
    }
  }
#endif

  tampilkanHasil(h);
#endif
}

/* =====================================================================
 *  HALAMAN WEB KONFIGURASI (mode 1 & 2 — AP maupun STA)
 * ===================================================================== */
#if MODE_OPERASI <= 2
const char HALAMAN_HTML[] PROGMEM = R"HTML(<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Terminal Presensi — Konfigurasi</title>
<style>
  body { font-family: system-ui, sans-serif; background: linear-gradient(135deg,#667eea,#764ba2);
         margin:0; padding:24px; color:#1b2559; }
  .card { max-width:520px; margin:0 auto; background:#fff; border-radius:16px;
          padding:28px; box-shadow:0 18px 40px rgba(0,0,0,.25); }
  h1 { font-size:20px; margin:0 0 4px; }
  .sub { color:#6b7280; font-size:13px; margin-bottom:18px; }
  label { display:block; font-size:13px; font-weight:600; margin:14px 0 6px; }
  input, select { width:100%; box-sizing:border-box; padding:11px 12px; border:1px solid #d7d3ea;
                  border-radius:10px; font-size:14px; }
  button { width:100%; margin-top:20px; padding:13px; border:0; border-radius:10px;
           font-size:15px; font-weight:700; cursor:pointer; color:#fff;
           background:linear-gradient(135deg,#7a5af8,#5b3df0); }
  button.danger { background:#ef4444; margin-top:10px; }
  .info { background:#f5f3ff; border:1px solid #ddd6fe; border-radius:10px;
          padding:10px 12px; font-size:12.5px; margin-top:16px; line-height:1.7; }
  .ok { display:none; margin-top:14px; background:#ecfdf5; border:1px solid #6ee7b7;
        color:#047857; border-radius:10px; padding:12px; font-size:13.5px; }
</style>
</head>
<body>
<div class="card">
  <h1>&#128225; Terminal Presensi HadirQu</h1>
  <div class="sub">Konfigurasi WiFi &amp; server — HWID <b>%HWID%</b> · Firmware <b>%VERSI%</b></div>

  <label for="ssid">WiFi (SSID)</label>
  <select id="ssid" onchange="document.getElementById('ssidManual').value=this.value">
    <option value="">— pilih / isi manual —</option>
  </select>
  <input id="ssidManual" placeholder="atau ketik nama WiFi" style="margin-top:8px">

  <label for="pass">Password WiFi</label>
  <input id="pass" type="password" placeholder="kosongkan bila tanpa password">

  <label for="url">URL Server Presensi</label>
  <input id="url" placeholder="http://alamat-server/presensi_rfid/api/v1/terminal/presensi">

  <button onclick="simpan()">Simpan &amp; Restart</button>
  <button class="danger" onclick="resetPengaturan()">Reset Pengaturan</button>

  <div class="ok" id="ok"></div>

  <div class="info">
    <b>Petunjuk:</b> pilih WiFi, isi password, isi URL server presensi
    (akhiri dengan <code>/api/v1/terminal/presensi</code>), lalu Simpan.
    Terminal akan restart dan menyambung otomatis.<br>
    <b>Mode saat ini:</b> %MODE% &nbsp;|&nbsp; <b>IP:</b> %IP%
  </div>
</div>
<script>
function esc(s){return s.replace(/&/g,'&amp;').replace(/</g,'&lt;')}
fetch('/scan').then(r=>r.json()).then(list=>{
  const sel=document.getElementById('ssid');
  list.forEach(n=>{
    const o=document.createElement('option');
    o.value=n.ssid; o.textContent=n.ssid+' ('+n.rssi+'dBm)'+(n.lock?' &#128274;':'');
    sel.appendChild(o);
  });
}).catch(()=>{});
function simpan(){
  const ssid=document.getElementById('ssidManual').value||document.getElementById('ssid').value;
  if(!ssid){alert('Pilih / isi nama WiFi dulu.');return;}
  fetch('/save',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'ssid='+encodeURIComponent(ssid)+'&pass='+encodeURIComponent(document.getElementById('pass').value)+
         '&url='+encodeURIComponent(document.getElementById('url').value)})
  .then(r=>r.text()).then(t=>{
    const ok=document.getElementById('ok');
    ok.style.display='block';
    ok.innerHTML=esc(t)+'<br>Terminal akan restart — sambungkan kembali ke WiFi Anda.';
  });
}
function resetPengaturan(){
  if(!confirm('Hapus semua pengaturan WiFi/server dan restart?'))return;
  fetch('/reset',{method:'POST'}).then(r=>r.text()).then(t=>alert(t));
}
</script>
</body>
</html>)HTML";

String halamanKonfigurasi() {
  String html = HALAMAN_HTML;
  html.replace("%HWID%", HWID);
  html.replace("%VERSI%", "v" FW_VERSI);
  html.replace("%MODE%", modeAP ? "Access Point (konfigurasi)" : "Terhubung (STA)");
  html.replace("%IP%", modeAP ? WiFi.softAPIP().toString() : WiFi.localIP().toString());
  return html;
}

void handleRoot() {
  server.send(200, "text/html", halamanKonfigurasi());
}

void handleScan() {
  int n = WiFi.scanNetworks();
  String json = "[";
  for (int i = 0; i < n; i++) {
    if (i) json += ",";
    String ssid = WiFi.SSID(i);
    ssid.replace("\\", "\\\\");
    ssid.replace("\"", "\\\"");
    json += "{\"ssid\":\"" + ssid + "\",\"rssi\":" + String(WiFi.RSSI(i)) +
            ",\"lock\":" + (WiFi.encryptionType(i) != WIFI_AUTH_OPEN ? "true" : "false") + "}";
  }
  json += "]";
  server.send(200, "application/json", json);
}

void handleSave() {
  String ssid = server.arg("ssid");
  String pass = server.arg("pass");
  String url  = server.arg("url");
  url.trim();
  if (url == "") url = SERVER_URL_DEFAULT;

  prefs.putString("ssid", ssid);
  prefs.putString("pass", pass);
  prefs.putString("server_url", url);

  Serial.printf("[Web] Tersimpan: ssid=%s url=%s -> restart\n", ssid.c_str(), url.c_str());
  server.send(200, "text/plain",
              "Pengaturan tersimpan (WiFi: " + ssid + ", server: " + url + ").");
  delay(1200);
  ESP.restart();
}

void handleReset() {
  prefs.clear();
  Serial.println("[Web] Pengaturan direset -> restart");
  server.send(200, "text/plain", "Pengaturan direset. Terminal akan restart ke mode AP.");
  delay(1200);
  ESP.restart();
}

void setupWeb() {
  server.on("/", HTTP_GET, handleRoot);
  server.on("/scan", HTTP_GET, handleScan);
  server.on("/save", HTTP_POST, handleSave);
  server.on("/reset", HTTP_POST, handleReset);
  server.begin();
  Serial.println("[Web] Halaman konfigurasi siap.");
}
#endif /* MODE_OPERASI <= 2 */

/* =====================================================================
 *  SETUP
 * ===================================================================== */
void setup() {
  Serial.begin(115200);
  delay(200);
  Serial.println();
  Serial.println("=== HadirQu Terminal Presensi ===");
  Serial.printf("Firmware : v%s (MODE %d)\n", FW_VERSI, MODE_OPERASI);
  Serial.printf("HWID     : %s\n", HWID);

  // Pin
  pinMode(PIN_BUZZER, OUTPUT);
  pinMode(ledPin, OUTPUT);
  pinMode(busyledPin, OUTPUT);
  digitalWrite(PIN_BUZZER, LOW);
  digitalWrite(ledPin, LOW);
  digitalWrite(busyledPin, LOW);

  // LCD
  Wire.begin();
  lcd.init();
  lcd.backlight();
  lcdShow("HadirQu Terminal",
          "HWID: " HWID " | FW v" FW_VERSI,
          "Memulai...",
          "");

  // RFID (SPI default VSPI: SCK 18, MISO 19, MOSI 23)
  SPI.begin();
  mfrc522.PCD_Init();
  delay(50);
  Serial.printf("[RFID] MFRC522 siap (versi reg 0x%02X).\n",
                mfrc522.PCD_ReadRegister(mfrc522.VersionReg));

  // RTC DS3231 (I2C bersama LCD) — mode 2/3
#if MODE_OPERASI >= 2
  rtcOk = rtc.begin();
  if (rtcOk) {
    Serial.println("[RTC] DS3231 terdeteksi.");
    if (rtc.lostPower()) {
      Serial.println("[RTC] Kehilangan daya (cek baterai CR2032) -> sinkron dari NTP.");
    }
  } else {
    Serial.println("[RTC] DS3231 TIDAK terdeteksi! Jam fallback ke NTP (perlu WiFi).");
  }

  // microSD (SPI bersama MFRC522) — antrean tap offline
  sdOk = SD.begin(PIN_SD_CS);
  if (sdOk) {
    Serial.printf("[SD] Kartu terbaca. Antrean offline: %d tap.\n", hitungAntrean());
  } else {
    Serial.println("[SD] GAGAL init — antrean offline NONAKTIF (tap tetap jalan).");
    lcdShow("HadirQu Terminal " HWID,
            "Peringatan: microSD",
            "tidak terbaca!",
            "Tap tetap berfungsi");
    delay(1500);
  }
#endif /* MODE_OPERASI >= 2 */

  // Pengaturan dari NVS
  prefs.begin("presensi", false); // namespace NVS (maks 15 karakter)

  // Pola tekan tombol: TAHAN tombol BOOT (GPIO0) saat power-on/reset
  // selama ~3 detik -> hapus pengaturan & kembali ke mode AP
  pinMode(0, INPUT_PULLUP);
  if (digitalRead(0) == LOW) {
    Serial.println("[Boot] Tombol BOOT ditekan -> tunggu 3 detik...");
    lcdShow("HadirQu Terminal " HWID,
            "Tahan BOOT = reset",
            "pengaturan WiFi...",
            "");
    unsigned long mulai = millis();
    while (digitalRead(0) == LOW && millis() - mulai < 3000) delay(50);
    if (millis() - mulai >= 3000) {
      prefs.clear();
      Serial.println("[Boot] Pengaturan direset via tombol BOOT.");
      beep(3);
    }
  }

#if MODE_OPERASI == 3
  // Mode 3 (full offline): WiFi tidak dipakai — cukup RTC + microSD.
  Serial.println("[Boot] MODE 3 — FULL OFFLINE (WiFi nonaktif).");
  lcdShow("HadirQu Terminal " HWID,
          "MODE OFFLINE (v4)",
          !sdOk ? "SD TIDAK ADA!!" : "SD siap",
          !rtcOk ? "RTC TIDAK ADA!!" : "RTC siap");
  delay(1500);
  if (!sdOk || !rtcOk) beep(3); else beep(1);
#else
  wifiSsid  = prefs.getString("ssid", "");
  wifiPass  = prefs.getString("pass", "");
  serverUrl = prefs.getString("server_url", SERVER_URL_DEFAULT);

  // Mode kerja
  if (wifiSsid == "") {
    Serial.println("[Boot] WiFi belum dikonfigurasi -> mode AP.");
    startAPMode();
    beep(2);
  } else if (connectSTA()) {
    modeAP = false;
    configTime(GMT_OFFSET_SEC, NTP_DAYLIGHT,
               "pool.ntp.org", "time.google.com", "ntp.pool.org");
    Serial.println("[NTP] Sinkronisasi waktu (WIB) dimulai.");
    lcdShow("HadirQu Terminal " HWID,
            "IP: " + WiFi.localIP().toString(),
            "NTP menyinkronkan...",
            "");
#if MODE_OPERASI >= 2
    sinkronkanRtcDariNtp();   // salin waktu NTP -> RTC (mode 2/3)
#endif
    beep(1);
  } else {
    Serial.println("[Boot] Gagal konek WiFi setelah 5 menit -> mode AP.");
    startAPMode();
    beep(2);
  }

  setupWeb();
#endif /* MODE_OPERASI == 3 */
  lcdIdle();
}

/* =====================================================================
 *  LOOP
 * ===================================================================== */
void loop() {
#if MODE_OPERASI <= 2
  server.handleClient();
  maintainWiFi();
#endif

  // Kembali ke layar idle setelah tampilan hasil habis
  if (hasilTampilSampai > 0 && millis() > hasilTampilSampai) {
    hasilTampilSampai = 0;
    if (modeAP) {
      lcdShow("MODE KONFIGURASI AP",
              "SSID: presensiterminal_" HWID,
              "Buka http://" + WiFi.softAPIP().toString(),
              "untuk seting WiFi");
    } else {
      lcdIdle();
    }
  }

  // Jam berdetak di layar idle (per detik)
  static unsigned long lastTick = 0;
  if (hasilTampilSampai == 0 && millis() - lastTick > 1000) {
    lastTick = millis();
    if (!modeAP) lcdIdle();
  }

#if MODE_OPERASI == 2
  // Mode 2: kirim antrean tap offline ke server (di luar proses tap)
  if (!modeAP && sdOk && WiFi.status() == WL_CONNECTED &&
      millis() - syncTerakhir > SYNC_INTERVAL_MS) {
    syncTerakhir = millis();
    if (hitungAntrean() > 0) kirimAntrean();
  }
#endif

  // Baca kartu
  if (!mfrc522.PICC_IsNewCardPresent()) return;
  if (!mfrc522.PICC_ReadCardSerial()) return;

  // UID -> HEX kapital tanpa pemisah (cocok dengan normalize_rfid server)
  String uid = "";
  for (byte i = 0; i < mfrc522.uid.size; i++) {
    if (mfrc522.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(mfrc522.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();

  mfrc522.PICC_HaltA();
  mfrc522.PCD_StopCrypto1();

  // Debounce kartu yang sama
  if (uid == lastUid && millis() - lastUidMs < UID_COOLDOWN_MS) {
    Serial.println("[RFID] Tap ganda diabaikan (cooldown).");
    return;
  }
  lastUid = uid;
  lastUidMs = millis();

  prosesKartu(uid);
}
