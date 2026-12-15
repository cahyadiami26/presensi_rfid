/* =====================================================================
 *  HasilPresensi — tipe hasil satu kali tap kartu presensi.
 *
 *  Dipecah ke header terpisah karena Arduino IDE (pre-processor
 *  .ino -> .cpp) membuat prototipe fungsi OTOMATIS dan menaruhnya di
 *  atas isi file. Bila struct didefinisikan di dalam .ino, prototipe
 *  `HasilPresensi kirimPresensi(...)` bisa muncul SEBELUM struct itu
 *  dan kompilasi gagal: "'HasilPresensi' does not name a type".
 *  Dengan struct di header yang di-include paling awal, tipe ini sudah
 *  dikenal lebih dulu — aman untuk semua versi Arduino IDE.
 *
 *  Catatan v3: field httpCode menandai hasil HTTP terakhir — dipakai
 *  replay antrean offline (2xx/4xx = baris selesai, lainnya = coba lagi).
 * =====================================================================
 */

#ifndef HASIL_PRESENSI_H
#define HASIL_PRESENSI_H

#include <Arduino.h>

struct HasilPresensi {
  bool   ok;
  String code;
  String message;
  String nama;
  String jenis;
  String statusLabel;
  String tanggal;
  String jam;
  int    httpCode;   // v3: kode HTTP panggilan terakhir (0 = tidak ada respons)
};

// Kirim tap ke server. waktuReplay = "Y-m-d H:i:s" untuk replay antrean
// offline (field JSON "waktu"); kirim String("") untuk tap langsung.
HasilPresensi kirimPresensi(const String &uid, const String &waktuReplay);
void tampilkanHasil(const HasilPresensi &h);

#endif
