/*
 * =====================================================================
 *  HadirQu — Terminal Presensi RFID (ESP32)  —  FIRMWARE v2
 * =====================================================================
 *  Perangkat : ESP32 + MFRC522 + LCD I2C 20x4 + buzzer + LED
 *  Firmware  : Arduino IDE (board: ESP32 Dev Module)
 *
 *  PERBEDAAN v2 TERHADAP v1 (presensi_terminal):
 *    - Saat boot dengan WiFi tersimpan, ESP32 mencoba koneksi hingga
 *      5 MENIT (sembari mengulang WiFi.begin() berkala) sebelum kembali
 *      ke mode AP. v1 hanya menunggu 20 detik — sering gagal saat
 *      router belum selesai booting setelah mati lampu.
 *    - Selama menunggu koneksi, tahan tombol BOOT (GPIO0) ±3 detik
 *      untuk langsung ke mode AP tanpa menunggu (pengaturan TIDAK dihapus).
 *    - Watchdog koneksi runtime: putus > 5 menit -> mode AP (v1: 2 menit).
 *    - Versi firmware ditampilkan di LCD & halaman konfigurasi.
 *
 *  Alur kerja:
 *    1. Boot -> baca WiFi/server dari NVS (Preferences).
 *       Belum ada pengaturan -> mode AP "presensiterminal_<HWID>"
 *       + halaman web konfigurasi (scan WiFi, simpan, restart).
 *    2. Mode STA -> NTP (WIB) -> LCD "SIAP — TEMPEL KARTU".
 *    3. Tap kartu -> POST {hwid, rfid} ke server -> server mencatat
 *       presensi dengan WAKTU SERVER -> balasan ditampilkan di LCD.
 *
 *  Library (Library Manager Arduino IDE):
 *    - MFRC522            (Miguel Balboa)
 *    - LiquidCrystal_I2C  (Frank de Brabander / marcoschwartz)
 *    - ArduinoJson        (Benoit Blanchon)
 *  Bawaan ESP32 core: WiFi.h, WebServer.h, HTTPClient.h, Preferences.h,
 *                     SPI.h, time.h
 *
 *  Dokumen terkait: projects.md §6-7 & §10, README.md §8.
 * =====================================================================
 */

// Tipe HasilPresensi + prototipe fungsi — di header terpisah agar aman
// terhadap auto-prototype Arduino IDE (lihat komentar di file tersebut).
// Sengaja menjadi include PERTAMA agar tipe selalu dikenal paling awal.
#include "hasil_presensi.h"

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

/* =====================================================================
 *  KONFIGURASI PER UNIT — ubah bagian ini untuk setiap terminal!
 * ===================================================================== */
#define HWID "A1B2"   // 4 digit HEX, UNIK per unit terminal (wajib terdaftar
                      // di web HadirQu: Admin -> Terminal)

#define FW_VERSI "2.0"  // versi firmware (tampil di LCD boot & portal)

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
// LCD I2C 20x4: alamat 0x27, SDA/SCL default board (ESP32: SDA 21, SCL 22)

/* =====================================================================
 *  OBJEK GLOBAL
 * ===================================================================== */
LiquidCrystal_I2C lcd(0x27, 20, 4);
MFRC522 mfrc522(SS_PIN, RST_PIN);
WebServer server(80);
Preferences prefs;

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
 *  LAYAR IDLE
 * ===================================================================== */
void lcdIdle() {
  String ip = modeAP ? WiFi.softAPIP().toString() : WiFi.localIP().toString();
  String sinyal = modeAP ? "AP" : ("WiFi " + String(WiFi.RSSI()) + "dBm");
  lcdShow("HadirQu | HWID " HWID,
          ip + "  " + sinyal,
          "SIAP - TEMPEL KARTU",
          tanggalStr() + "  " + jamPendekStr());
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

HasilPresensi kirimPresensi(const String &uid) {
  HasilPresensi h;
  h.ok = false;

  if (WiFi.status() != WL_CONNECTED) {
    h.code = "OFFLINE";
    h.message = "WiFi tidak terhubung";
    return h;
  }

  // Payload JSON: hwid + rfid (+ info sinyal)
  String payload = "{\"hwid\":\"" HWID "\",\"rfid\":\"" + uid +
                   "\",\"rssi\":" + String(WiFi.RSSI()) + "}";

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

  HasilPresensi h = kirimPresensi(uid);

  digitalWrite(busyledPin, LOW);
  tampilkanHasil(h);
}

/* =====================================================================
 *  HALAMAN WEB KONFIGURASI (dipakai di mode AP maupun STA)
 * ===================================================================== */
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

/* =====================================================================
 *  SETUP
 * ===================================================================== */
void setup() {
  Serial.begin(115200);
  delay(200);
  Serial.println();
  Serial.println("=== HadirQu Terminal Presensi ===");
  Serial.printf("Firmware : v%s\n", FW_VERSI);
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
    beep(1);
  } else {
    Serial.println("[Boot] Gagal konek WiFi setelah 5 menit -> mode AP.");
    startAPMode();
    beep(2);
  }

  setupWeb();
  lcdIdle();
}

/* =====================================================================
 *  LOOP
 * ===================================================================== */
void loop() {
  server.handleClient();
  maintainWiFi();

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
