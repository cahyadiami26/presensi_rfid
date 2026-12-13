/*
 * HadirQu — Tipe data hasil presensi terminal
 *
 * Sengaja diletakkan di file header TERPISAH (bukan di .ino):
 * Arduino IDE membuat prototipe fungsi otomatis dan menyisipkannya di atas
 * file .ino SEBELUM definisi struct — jika tipe khusus didefinisikan di
 * .ino, prototipe tersebut gagal: "'HasilPresensi' does not name a type".
 * Dengan struct + prototipe di header yang di-include paling awal, tipe
 * selalu dikenal lebih dulu.
 */
#ifndef HASIL_PRESENSI_H
#define HASIL_PRESENSI_H

#include <Arduino.h>

struct HasilPresensi {
  bool   ok;          // HTTP + JSON berhasil diproses (belum tentu code OK)
  String code;        // OK, SUDAH_MASUK, KARTU_TIDAK_DITEMUKAN, dst.
  String message;
  String nama;
  String jenis;       // masuk / pulang
  String statusLabel; // HADIR / TERLAMBAT / PULANG CEPAT / LEBUR
  String tanggal;
  String jam;
};

// Prototipe eksplisit (aman terhadap auto-prototype Arduino IDE)
HasilPresensi kirimPresensi(const String &uid);
void tampilkanHasil(const HasilPresensi &h);

#endif // HASIL_PRESENSI_H
