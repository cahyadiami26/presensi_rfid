#!/usr/bin/env bash
# ============================================================================
# HadirQu — Smoke Test Lintas Modul (Finalisasi)
#
# Pengujian menyeluruh end-to-end: login & sesi, CRUD superadmin & admin
# group, rekap + cetak PDF, REST API v1 (aplikasi Android), tap terminal
# presensi, notifikasi WhatsApp (opsional), keamanan ringan, dan rate limit.
#
# Kebutuhan : bash + curl + grep + sed (Git Bash di Windows / Linux / macOS).
# Pemakaian : dari root proyek —
#
#     bash tools/smoke_test.sh
#
# Variabel lingkungan (opsional):
#     BASE_URL   URL aplikasi        (default http://127.0.0.1:8080)
#     SA_USER / SA_PASS   akun superadmin (default superadmin / super123)
#     AD_USER / AD_PASS   akun admin demo (default admin.demo / admin123)
#     WA_TEST=1  aktifkan uji kirim WhatsApp (butuh mock / token Fonnte)
#     WA_LOG     file log mock WA bila path-nya diketahui (opsional;
#                php-wasm menulis ke folder temp acak — cek log aplikasi)
#
# Catatan:
#   - Data uji dibuat dengan prefix "Smoke" dan dibersihkan kembali di
#     akhir pengujian (bagian K).
#   - Uji tap memakai data seed: terminal HWID A1B2, kartu Budi 04A1B2C3D4.
#   - Bagian L (replay tap offline) membuat anggota "Smoke Offline" dengan
#     RFID acak per run. Anggota yang sudah punya riwayat kehadiran tidak
#     bisa dihapus via web (immutable) — bersihkan lewat SQL bila perlu
#     melakukan run ulang penuh (lihat juga catatan cleanup di bawah).
#   - Ada satu jeda 61 detik (aturan anti double-tap).
#   - Exit code 0 = semua lulus, 1 = ada yang gagal.
# ============================================================================

set -u

BASE_URL="${BASE_URL:-http://127.0.0.1:8080}"
SA_USER="${SA_USER:-superadmin}"
SA_PASS="${SA_PASS:-super123}"
AD_USER="${AD_USER:-admin.demo}"
AD_PASS="${AD_PASS:-admin123}"
WA_TEST="${WA_TEST:-0}"
WA_LOG="${WA_LOG:-/tmp/hadirqu_wa_mock.log}"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

PASS=0
FAIL=0
BODY="$TMP/body"
STATUS="000"

# ---------------------------------------------------------------------------
# Helper
# ---------------------------------------------------------------------------
# req METHOD URL [FORMDATA|JSON:...] [JAR] [FOLLOW]
#   FOLLOW="FOLLOW" → ikuti redirect (dipakai untuk form yang melakukan
#   POST-redirect; pesan flash muncul di halaman tujuan).
req() {
    local method="$1" url="$2" data="${3:-}" jar="${4:-}" follow="${5:-}"
    local try status
    for try in 1 2 3; do
        # Catatan: POST sengaja TANPA -X agar saat -L mengikuti redirect 302
        # curl memakai GET (perilaku browser). "-X POST" + "-L" akan mengulang
        # POST ke halaman tujuan sehingga form self-redirect (settings) loop.
        local args=(-sS --max-time 25 --no-keepalive -o "$BODY" -w '%{http_code}')
        [ "$follow" = "FOLLOW" ] && args+=(-L)
        if [ "$method" != "GET" ] && [ "$method" != "POST" ]; then
            args+=(-X "$method")
        fi
        [ -n "$jar" ] && args+=(-b "$jar" -c "$jar")
        if [ -n "$data" ]; then
            case "$data" in
                JSON:*) args+=(-H 'Content-Type: application/json' -d "${data#JSON:}") ;;
                *)      args+=(-d "$data") ;;
            esac
        fi
        status="$(curl "${args[@]}" "$url" 2>/dev/null)" || status="000"
        # ulangi hanya untuk transport gagal (000) atau GET 200 berbadan kosong;
        # POST/PUT/DELETE tidak diulang agar tidak menggandakan aksi
        if [ "$status" != "000" ]; then
            if [ "$method" = "GET" ] && [ "$status" = "200" ] && [ ! -s "$BODY" ]; then
                : # respons kosong intermiten — coba ulang
            else
                break
            fi
        fi
        sleep 1
    done
    STATUS="$status"
    sleep 0.15  # beri jeda antar-permintaan (ramah untuk server dev)
}

pass() { PASS=$((PASS + 1)); printf '[PASS] %s\n' "$1"; }
fail() { FAIL=$((FAIL + 1)); printf '[FAIL] %s\n' "$1"; }

expect_status() { # label lalu daftar status yang diterima
    local label="$1"; shift
    local want
    for want in "$@"; do
        [ "$STATUS" = "$want" ] && { pass "$label (HTTP $STATUS)"; return 0; }
    done
    fail "$label — HTTP $STATUS (diharapkan $*)"
}

expect_body() { # label pattern — pola harus ADA di body
    if grep -qF -- "$2" "$BODY"; then pass "$1"; else
        fail "$1 — pola '$2' tidak ditemukan"
        [ -n "${SMOKE_DEBUG:-}" ] && { printf '    cuplikan body: '; head -c 300 "$BODY" | tr '\n' ' '; printf '\n'; }
    fi
}

expect_no_body() { # label pattern — pola TIDAK boleh ada di body
    if grep -qF -- "$2" "$BODY"; then fail "$1 — pola '$2' seharusnya tidak ada"; else pass "$1"; fi
}

csrf_from() { # csrf_from JAR URL → token sesi (ulangi bila respons kosong)
    local jar="$1" url="$2" try out
    for try in 1 2 3 4 5; do
        out="$(curl -sS --max-time 25 --no-keepalive -b "$jar" -c "$jar" "$url" 2>/dev/null \
            | sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' | head -1)"
        if [ -n "$out" ]; then printf '%s' "$out"; return 0; fi
        sleep 1
    done
    return 1
}

row_id() { # row_id FILE NEEDLE → id pada baris tabel yang memuat NEEDLE
    tr '\n' ' ' < "$1" | sed 's/<tr/\n<tr/g' | grep -F -- "$2" \
        | grep -oE '[?&]id=[0-9]+' | head -1 | cut -d= -f2
}

jfield() { # jfield FILE KEY → nilai "key":"value" ATAU "key":123 pertama
    sed -n "s/.*\"$2\"[[:space:]]*:[[:space:]]*\"\{0,1\}\([^\",}]*\)\"\{0,1\}[,}].*/\1/p" "$1" | head -1
}

waktu_lalu() { # waktu_lalu DETIK → "Y-m-d H:i:s" (detik negatif = masa depan)
    local ts=$(( $(date +%s) - $1 ))
    date -d "@$ts" '+%Y-%m-%d %H:%M:%S' 2>/dev/null || date -r "$ts" '+%Y-%m-%d %H:%M:%S'
}

section() { printf '\n--- %s ---\n' "$1"; }

web_login() { # web_login JAR USER PASS LABEL
    local jar="$1" user="$2" pass="$3" label="$4"
    local csrf
    csrf="$(csrf_from "$jar" "$BASE_URL/login.php")"
    req POST "$BASE_URL/login.php" "username=$user&password=$pass&csrf_token=$csrf" "$jar"
    expect_status "$label login $user" 302
    req GET "$BASE_URL/dashboard.php" "" "$jar"
    expect_status "$label dashboard setelah login" 200
}

# ---------------------------------------------------------------------------
section "A. Server & instalasi"
# ---------------------------------------------------------------------------
req GET "$BASE_URL/api/v1/ping"
expect_status "A1 API ping aktif" 200
expect_body  "A2 ping berisi code OK" '"code":"OK"'

req GET "$BASE_URL/"
if [ "$STATUS" = "302" ] || [ "$STATUS" = "200" ]; then
    pass "A3 root dapat diakses (HTTP $STATUS)"
else
    fail "A3 root — HTTP $STATUS"
fi

req GET "$BASE_URL/login.php"
expect_status "A4 halaman login termuat" 200
expect_body  "A5 form login ada" "csrf_token"

CSS="$(sed -n 's/.*href="\([^"]*\.css[^"]*\)".*/\1/p' "$BODY" | head -1)"
if [ -n "$CSS" ]; then
    case "$CSS" in
        http*) CSS_URL="$CSS" ;;
        /*)    CSS_URL="$BASE_URL$CSS" ;;
        *)     CSS_URL="$BASE_URL/$CSS" ;;
    esac
    req GET "$CSS_URL"
    expect_status "A6 asset CSS termuat ($CSS)" 200
else
    fail "A6 asset CSS — tidak ditemukan di halaman login"
fi

# ---------------------------------------------------------------------------
section "B. Login & sesi web"
# ---------------------------------------------------------------------------
JAR_SA="$TMP/sa.jar"; JAR_AD="$TMP/ad.jar"; JAR_SM="$TMP/sm.jar"

web_login "$JAR_SA" "$SA_USER" "$SA_PASS" "B1"
web_login "$JAR_AD" "$AD_USER" "$AD_PASS" "B2"

CSRF_AD="$(csrf_from "$JAR_AD" "$BASE_URL/admin/members.php")"
JAR_ANON="$TMP/anon.jar"
CSRF_ANON="$(csrf_from "$JAR_ANON" "$BASE_URL/login.php")"
req POST "$BASE_URL/login.php" "username=$AD_USER&password=salah-total&csrf_token=$CSRF_ANON" "$JAR_ANON"
expect_status "B3 password salah ditolak" 200
expect_body  "B4 muncul pesan kesalahan login" "salah"

req GET "$BASE_URL/admin/members.php" "" "$TMP/anon.jar"
expect_status "B5 halaman admin tanpa sesi dialihkan" 302

req GET "$BASE_URL/logout.php" "" "$JAR_SA"
expect_status "B6 logout superadmin" 302
req GET "$BASE_URL/dashboard.php" "" "$JAR_SA"
expect_status "B7 sesi logout tidak berlaku lagi" 302

web_login "$JAR_SA" "$SA_USER" "$SA_PASS" "B8"

# ---------------------------------------------------------------------------
section "C. CRUD Superadmin"
# ---------------------------------------------------------------------------
CSRF_SA="$(csrf_from "$JAR_SA" "$BASE_URL/superadmin/groups.php")"

req POST "$BASE_URL/superadmin/group_form.php" \
    "csrf_token=$CSRF_SA&name=ZZ Smoke Group&address=Jalan Uji 1&phone=0811111111&email=zz@uji.id&jam_masuk=08:00&jam_pulang=17:00&toleransi_terlambat=15&is_active=1" \
    "$JAR_SA" FOLLOW
expect_body "C1 tambah group sukses" "berhasil ditambahkan"

req GET "$BASE_URL/superadmin/groups.php" "" "$JAR_SA"
expect_body "C2 group tampil di daftar" "ZZ Smoke Group"
GID="$(row_id "$BODY" "ZZ Smoke Group")"
if [ -n "$GID" ]; then pass "C3 id group terbaca ($GID)"; else fail "C3 id group tidak ditemukan"; fi

req POST "$BASE_URL/superadmin/group_form.php" \
    "csrf_token=$CSRF_SA&id=$GID&name=ZZ Smoke Group R2&address=Jalan Uji 1&phone=0811111111&email=zz@uji.id&jam_masuk=08:00&jam_pulang=17:00&toleransi_terlambat=15&is_active=1" \
    "$JAR_SA" FOLLOW
expect_body "C4 ubah group sukses" "berhasil diperbarui"

req POST "$BASE_URL/superadmin/admin_form.php" \
    "csrf_token=$CSRF_SA&username=smoke.admin&password=SmokePass123&name=Smoke Admin&email=smoke@uji.id&phone=0822222222&group_id=$GID&is_active=1" \
    "$JAR_SA" FOLLOW
expect_body "C5 tambah admin group sukses" "berhasil ditambahkan"

req GET "$BASE_URL/superadmin/admins.php" "" "$JAR_SA"
expect_body "C6 admin tampil di daftar" "smoke.admin"
AID="$(row_id "$BODY" "smoke.admin")"
if [ -n "$AID" ]; then pass "C7 id admin terbaca ($AID)"; else fail "C7 id admin tidak ditemukan"; fi

req POST "$BASE_URL/superadmin/admin_form.php" \
    "csrf_token=$CSRF_SA&id=$AID&username=smoke.admin&password=SmokePass456&name=Smoke Admin Baru&email=smoke@uji.id&phone=0822222222&group_id=$GID&is_active=1" \
    "$JAR_SA" FOLLOW
expect_body "C8 ubah admin + reset password sukses" "berhasil diperbarui"

web_login "$JAR_SM" "smoke.admin" "SmokePass456" "C9"
req GET "$BASE_URL/logout.php" "" "$JAR_SM"

req GET "$BASE_URL/superadmin/members_view.php?group_id=$GID" "" "$JAR_SA"
expect_status "C10 lihat anggota group" 200

req GET "$BASE_URL/superadmin/rekap.php?group_id=$GID&periode=bulanan" "" "$JAR_SA"
expect_status "C11 rekap superadmin" 200

req GET "$BASE_URL/superadmin/logs.php" "" "$JAR_SA"
expect_status "C12 log aktivitas global" 200

# ---------------------------------------------------------------------------
section "D. CRUD Admin Group"
# ---------------------------------------------------------------------------
req POST "$BASE_URL/admin/member_form.php" \
    "csrf_token=$CSRF_AD&employee_code=SMK001&name=Smoke Member&address=Jalan Uji 2&phone=0833333333&email=member@uji.id&position=Tester&division=QA&rfid1=55FF0102AB&rfid2=55FF0102CD&is_active=1" \
    "$JAR_AD" FOLLOW
expect_body "D1 tambah anggota sukses" "berhasil ditambahkan"

req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
expect_body "D2 anggota tampil di daftar" "Smoke Member"
MID="$(row_id "$BODY" "Smoke Member")"
if [ -n "$MID" ]; then pass "D3 id anggota terbaca ($MID)"; else fail "D3 id anggota tidak ditemukan"; fi

req POST "$BASE_URL/admin/member_form.php" \
    "csrf_token=$CSRF_AD&id=$MID&employee_code=SMK001&name=Smoke Member&address=Jalan Uji 2&phone=0833333333&email=member@uji.id&position=Tester&division=QA&rfid1=55FF0102EF&rfid2=55FF0102CD&is_active=1" \
    "$JAR_AD" FOLLOW
expect_body "D4 ubah anggota sukses" "berhasil diperbarui"

req GET "$BASE_URL/admin/card_changes.php" "" "$JAR_AD"
expect_body "D5 perubahan kartu tercatat di riwayat" "55FF0102EF"

req POST "$BASE_URL/admin/terminal_form.php" \
    "csrf_token=$CSRF_AD&name=Smoke Terminal&hwid=BEEF&location=Ruang Uji&firmware_ver=1.0.0&ip_address=192.168.4.50&is_active=1" \
    "$JAR_AD" FOLLOW
expect_body "D6 tambah terminal sukses" "berhasil didaftarkan"

req GET "$BASE_URL/admin/terminals.php" "" "$JAR_AD"
expect_body "D7 terminal tampil di daftar" "Smoke Terminal"
TID="$(row_id "$BODY" "Smoke Terminal")"
if [ -n "$TID" ]; then pass "D8 id terminal terbaca ($TID)"; else fail "D8 id terminal tidak ditemukan"; fi

# ubah nama group lalu kembalikan ke nilai seed
req POST "$BASE_URL/admin/settings_group.php" \
    "csrf_token=$CSRF_AD&name=PT Maju Jaya (Smoke)&address=Jl. Industri Raya No. 1, Bandar Lampung&phone=0721-555-1234&email=info@ptmajujaya.co.id" \
    "$JAR_AD" FOLLOW
expect_body "D9 pengaturan group tersimpan" "berhasil diperbarui"

req POST "$BASE_URL/admin/settings_group.php" \
    "csrf_token=$CSRF_AD&name=PT Maju Jaya&address=Jl. Industri Raya No. 1, Bandar Lampung&phone=0721-555-1234&email=info@ptmajujaya.co.id" \
    "$JAR_AD" FOLLOW
expect_body "D10 nama group dikembalikan" "berhasil diperbarui"

req GET "$BASE_URL/admin/settings_wa.php" "" "$JAR_AD"
expect_status "D11 halaman pengaturan WhatsApp" 200

req GET "$BASE_URL/admin/logs.php" "" "$JAR_AD"
expect_status "D12 log aktivitas group" 200

# ---------------------------------------------------------------------------
section "E. Rekap & cetak PDF"
# ---------------------------------------------------------------------------
req GET "$BASE_URL/admin/rekap.php?periode=bulanan" "" "$JAR_AD"
expect_status "E1 rekap bulanan admin" 200

req GET "$BASE_URL/admin/rekap.php?periode=custom&from=$(date +%Y-%m-01)&to=$(date +%Y-%m-%d)" "" "$JAR_AD"
expect_status "E2 rekap custom admin" 200

req GET "$BASE_URL/admin/cetak.php?tipe=rekap&periode=bulanan" "" "$JAR_AD"
expect_status "E3 cetak PDF rekap semua anggota" 200
if head -c 4 "$BODY" | grep -q '%PDF'; then pass "E4 output benar PDF (rekap)"; else fail "E4 output bukan PDF (rekap)"; fi

req GET "$BASE_URL/admin/cetak.php?tipe=detail&member_id=$MID&periode=bulanan" "" "$JAR_AD"
expect_status "E5 cetak PDF detail per anggota" 200
if head -c 4 "$BODY" | grep -q '%PDF'; then pass "E6 output benar PDF (detail)"; else fail "E6 output bukan PDF (detail)"; fi

req GET "$BASE_URL/superadmin/cetak.php?tipe=rekap&group_id=$GID&periode=bulanan" "" "$JAR_SA"
expect_status "E7 cetak PDF rekap superadmin" 200

# ---------------------------------------------------------------------------
section "F. Tap terminal presensi (seed: HWID A1B2, kartu Budi 04A1B2C3D4)"
# ---------------------------------------------------------------------------
req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04A1B2C3D4","rssi":-55}'
expect_status "F1 tap masuk" 200
expect_body  "F2 kode OK + jenis masuk" '"jenis":"masuk"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04A1B2C3D4","rssi":-55}'
expect_body "F3 tap ganda <60 dtk → SUDAH_MASUK" '"code":"SUDAH_MASUK"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04FF999999","rssi":-55}'
expect_body "F4 kartu tak dikenal → KARTU_TIDAK_DITEMUKAN" '"code":"KARTU_TIDAK_DITEMUKAN"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"FFFF","rfid":"04A1B2C3D4","rssi":-55}'
expect_body "F5 HWID tak terdaftar → TERMINAL_TIDAK_TERDAFTAR" '"code":"TERMINAL_TIDAK_TERDAFTAR"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2"}'
expect_status "F6 request tanpa rfid ditolak" 400
expect_body  "F7 kode KARTU_TIDAK_DITEMUKAN (rfid kosong)" '"code":"KARTU_TIDAK_DITEMUKAN"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{'
expect_status "F8 JSON rusak ditolak" 400

# anggota nonaktif (checkbox: TIDAK mengirim field is_active = nonaktif)
req POST "$BASE_URL/admin/member_form.php" \
    "csrf_token=$CSRF_AD&employee_code=SMK002&name=Smoke Nonaktif&address=&phone=&email=&position=&division=&rfid1=55FFAAAA01&rfid2=" \
    "$JAR_AD" FOLLOW
expect_body "F9 buat anggota nonaktif sukses" "berhasil ditambahkan"

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"55FFAAAA01","rssi":-55}'
expect_body "F10 anggota nonaktif → ANGGOTA_NONAKTIF" '"code":"ANGGOTA_NONAKTIF"'

echo "  (menunggu 61 detik — aturan anti double-tap 60 detik ...)"
sleep 61

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04A1B2C3D4","rssi":-55}'
expect_status "F11 tap pulang" 200
expect_body  "F12 kode OK + jenis pulang" '"jenis":"pulang"'

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04A1B2C3D4","rssi":-55}'
expect_body "F13 tap ganda pulang → SUDAH_PULANG" '"code":"SUDAH_PULANG"'

echo "  (menunggu 61 detik lagi — uji SUDAH_LENGKAP di luar jendela debounce ...)"
sleep 61

req POST "$BASE_URL/api/v1/terminal/presensi" 'JSON:{"hwid":"A1B2","rfid":"04A1B2C3D4","rssi":-55}'
expect_body "F14 tap setelah lengkap → SUDAH_LENGKAP" '"code":"SUDAH_LENGKAP"'

# ---------------------------------------------------------------------------
section "G. REST API v1 (aplikasi Android)"
# ---------------------------------------------------------------------------
req POST "$BASE_URL/api/v1/auth/login" "JSON:{\"username\":\"$AD_USER\",\"password\":\"$AD_PASS\"}"
expect_status "G1 API login admin" 200
TOKEN="$(jfield "$BODY" api_token)"
if [ ${#TOKEN} -ge 32 ]; then pass "G2 api_token diterima (${#TOKEN} karakter)"; else fail "G2 api_token tidak valid"; fi

api_req() { # api_req METHOD PATH DATA (DATA boleh kosong)
    local args=(-sS --max-time 25 --retry 3 --retry-all-errors -o "$BODY" -w '%{http_code}' -X "$1"
                -H "Authorization: Bearer $TOKEN")
    [ -n "${3:-}" ] && args+=(-H 'Content-Type: application/json' -d "$3")
    local st
    st="$(curl "${args[@]}" "$BASE_URL/api/v1$2" 2>/dev/null)" || st="000"
    STATUS="$st"
}

api_req GET "/auth/profile"
expect_status "G3 profil user" 200

api_req GET "/groups"
expect_status "G4 daftar group (scope sendiri)" 200
expect_body  "G5 berisi group sendiri" 'PT Maju Jaya'

api_req GET "/members?q=Smoke"
expect_status "G6 daftar anggota + pencarian" 200

api_req GET "/members/$MID"
expect_status "G7 detail anggota" 200
expect_body  "G8 data anggota benar" 'Smoke Member'

api_req GET "/members/99999"
expect_status "G9 anggota tidak ada → 404" 404

api_req GET "/terminals"
expect_status "G10 daftar terminal" 200

api_req GET "/attendance?from=$(date +%Y-%m-01)&to=$(date +%Y-%m-%d)"
expect_status "G11 data kehadiran" 200

api_req GET "/attendance/rekap?periode=bulanan"
expect_status "G12 rekap via API" 200

api_req GET "/card-changes"
expect_status "G13 riwayat kartu via API" 200
expect_body  "G14 perubahan kartu terlihat" '55FF0102EF'

api_req GET "/logs"
expect_status "G15 log via API" 200

api_req GET "/settings/wa"
expect_status "G16 pengaturan WA via API" 200

api_req PUT "/settings/wa" '{"wa_enabled":"0"}'
expect_status "G17 ubah pengaturan WA via API" 200

api_req POST "/members" '{"name":"Smoke API Member","employee_code":"API001","rfid1":"55FFBBBB01","is_active":1}'
expect_status "G18 tambah anggota via API" 200 201
API_MID="$(jfield "$BODY" id)"
if [ -n "$API_MID" ]; then pass "G19 id anggota API terbaca ($API_MID)"; else fail "G19 id anggota API tidak ditemukan"; fi

api_req PUT "/members/$API_MID" '{"position":"QA API"}'
expect_status "G20 update parsial via API" 200

api_req PUT "/members/$API_MID" '{"rfid1":"ZZ!"}'
expect_status "G21 rfid tidak valid → 422" 422
expect_body  "G22 detail error validasi" '"errors"'

api_req POST "/admins" '{"username":"x","password":"yyyyyyyy","name":"x","group_id":1}'
expect_status "G23 admin dilarang kelola admins → 403" 403

api_req DELETE "/auth/login"
expect_status "G24 method salah → 405" 405

curl -sS --max-time 25 -o "$BODY" -w '%{http_code}' -H "Authorization: Bearer token-salah-123" \
    "$BASE_URL/api/v1/auth/profile" > "$TMP/st" 2>/dev/null
STATUS="$(cat "$TMP/st")"
expect_status "G25 token salah → 401" 401

curl -sS --max-time 25 -o "$BODY" -w '%{http_code}' \
    "$BASE_URL/api/v1/auth/profile" > "$TMP/st" 2>/dev/null
STATUS="$(cat "$TMP/st")"
expect_status "G26 tanpa token → 401" 401

# 409: hapus anggota yang sudah punya riwayat kehadiran (Budi, data seed)
api_req GET "/members?q=Budi"
BUDI_ID="$(jfield "$BODY" id)"
if [ -n "$BUDI_ID" ]; then
    api_req DELETE "/members/$BUDI_ID"
    expect_status "G27 hapus anggota ber-kehadiran → 409" 409
    expect_body  "G28 kode IMMUTABLE_DATA" 'IMMUTABLE_DATA'
else
    fail "G27 id Budi tidak ditemukan"
    fail "G28 kode IMMUTABLE_DATA"
fi

api_req DELETE "/members/$API_MID"
expect_status "G29 hapus anggota API (tanpa kehadiran)" 200

# ---------------------------------------------------------------------------
section "H. WhatsApp (opsional)"
# ---------------------------------------------------------------------------
if [ "$WA_TEST" = "1" ]; then
    WA_CNT_BEFORE=0
    [ -f "$WA_LOG" ] && WA_CNT_BEFORE="$(wc -l < "$WA_LOG")"
    CSRF_WA="$(csrf_from "$JAR_AD" "$BASE_URL/admin/settings_wa.php")"
    req POST "$BASE_URL/admin/settings_wa.php" \
        "csrf_token=$CSRF_WA&action=save&wa_enabled=1&fonnte_token=smoke-test-token&wa_template_masuk=Halo {nama}, Anda {status} pukul {jam}.&wa_template_pulang=Halo {nama}, pulang pukul {jam}.&wa_template_terlambat=Halo {nama}, terlambat {jam}.&test_phone=08110000002" \
        "$JAR_AD" FOLLOW
    expect_body "H1 simpan pengaturan WA sukses" "berhasil disimpan"
    req POST "$BASE_URL/admin/settings_wa.php" \
        "csrf_token=$CSRF_WA&action=test&wa_enabled=1&fonnte_token=smoke-test-token&wa_template_masuk=x&wa_template_pulang=x&wa_template_terlambat=x&test_phone=08110000002" \
        "$JAR_AD" FOLLOW
    expect_body "H2 kirim pesan tes sukses" "berhasil dikirim"
    # Verifikasi pengiriman tercatat di log wa_notifications (tabel di halaman ini)
    req GET "$BASE_URL/admin/settings_wa.php" "" "$JAR_AD"
    if grep -qF "08110000002" "$BODY" && grep -qF "Terkirim" "$BODY"; then
        pass "H3 pengiriman WA tercatat di log (wa_notifications)"
    else
        fail "H3 pengiriman WA tidak tercatat di log"
    fi
    # Sekunder: cek file log mock bila path-nya diketahui (WA_LOG)
    WA_CNT_AFTER=0
    [ -f "$WA_LOG" ] && WA_CNT_AFTER="$(wc -l < "$WA_LOG")"
    if [ -f "$WA_LOG" ] && [ "$WA_CNT_AFTER" -gt "$WA_CNT_BEFORE" ]; then
        pass "H3b file log mock WA bertambah ($WA_CNT_BEFORE → $WA_CNT_AFTER)"
    fi
    # kembalikan ke nilai seed (nonaktif, template bawaan)
    req POST "$BASE_URL/admin/settings_wa.php" \
        "csrf_token=$CSRF_WA&action=save&fonnte_token=&test_phone=&wa_template_masuk=Halo {nama}, presensi MASUK Anda pada {tanggal} pukul {jam} tercatat ({status}). Salam, {group}&wa_template_pulang=Halo {nama}, presensi PULANG Anda pada {tanggal} pukul {jam} tercatat. Terima kasih, {group}&wa_template_terlambat=Halo {nama}, Anda tercatat TERLAMBAT hadir pada {tanggal} pukul {jam}. Mohon perhatikan jam masuk. Salam, {group}" \
        "$JAR_AD" FOLLOW
    expect_body "H4 pengaturan WA dikembalikan (nonaktif)" "berhasil disimpan"
else
    echo "  (dilewati — set WA_TEST=1 untuk mengaktifkan)"
fi

# ---------------------------------------------------------------------------
section "I. Keamanan ringan & kerapian data"
# ---------------------------------------------------------------------------
CSRF_I="$(csrf_from "$JAR_ANON" "$BASE_URL/login.php")"
req POST "$BASE_URL/login.php" "username=%27+OR+1%3D1+--&password=x&csrf_token=$CSRF_I" "$JAR_ANON"
expect_status "I1 percobaan SQLi login ditolak" 200
expect_no_body "I2 SQLi tidak membocorkan dashboard" "Selamat datang kembali"

req POST "$BASE_URL/admin/member_form.php" \
    "csrf_token=$CSRF_AD&employee_code=SMK003&name=%3Cscript%3Ealert(1)%3C%2Fscript%3E&address=&phone=&email=&position=&division=&rfid1=55FFCCCC01&rfid2=" \
    "$JAR_AD" FOLLOW
expect_body "I3 anggota dengan nama XSS tersimpan" "berhasil ditambahkan"
req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
expect_body    "I4 nama di-escape di HTML" "&lt;script&gt;"
expect_no_body "I5 tag mentah tidak dirender" "<script>alert(1)"

for f in config/.htaccess database/.htaccess includes/.htaccess tools/.htaccess; do
    if [ -f "$f" ] && grep -q "Require all denied" "$f"; then
        pass "I6 proteksi $f aktif"
    else
        fail "I6 proteksi $f tidak ditemukan"
    fi
done

# ---------------------------------------------------------------------------
section "J. Rate limit login API (±20 permintaan/menit/IP)"
# ---------------------------------------------------------------------------
LIMIT_HIT=0
for i in $(seq 1 21); do
    curl -sS --max-time 15 --no-keepalive -o "$TMP/rl" -w '%{http_code}' \
        -H 'Content-Type: application/json' \
        -d '{"username":"bukan-akun","password":"salah"}' \
        "$BASE_URL/api/v1/auth/login" > "$TMP/st" 2>/dev/null
    [ "$(cat "$TMP/st")" = "429" ] && LIMIT_HIT=1
    sleep 0.15
done
if [ "$LIMIT_HIT" = "1" ]; then
    pass "J1 rate limit login API aktif (429 muncul)"
else
    fail "J1 rate limit login API tidak terpicu"
fi

# ---------------------------------------------------------------------------
section "L. Replay tap offline (parameter waktu — firmware v3 microSD)"
# ---------------------------------------------------------------------------
# Simulasi firmware v3: tap yang terekam di microSD saat offline dikirim
# ulang dengan "waktu" asli. Anggota uji dibuat khusus (RFID acak per run)
# agar tidak menabrak data run lain.
RFID_L="$(printf '66%08X' "$(date +%s)")"
req POST "$BASE_URL/admin/member_form.php" \
    "csrf_token=$CSRF_AD&employee_code=SMK904&name=Smoke Offline&address=&phone=&email=&position=&division=&rfid1=$RFID_L&rfid2=&is_active=1" \
    "$JAR_AD" FOLLOW
expect_body "L0 buat anggota Smoke Offline" "berhasil ditambahkan"

W1="$(waktu_lalu 300)"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"$RFID_L\",\"waktu\":\"$W1\"}"
expect_status "L1 replay masuk (waktu lampau)" 200
expect_body  "L2 kode OK + jenis masuk" '"jenis":"masuk"'
expect_body  "L3 jam tercatat = waktu tap asli" "\"jam\":\"${W1#* }\""

W2="$(waktu_lalu 120)"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"$RFID_L\",\"waktu\":\"$W2\"}"
expect_body "L4 replay pulang → jenis pulang" '"jenis":"pulang"'

W3="$(waktu_lalu 60)"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"$RFID_L\",\"waktu\":\"$W3\"}"
expect_body "L5 replay setelah lengkap → SUDAH_LENGKAP" '"code":"SUDAH_LENGKAP"'

W4="$(waktu_lalu 110)"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"$RFID_L\",\"waktu\":\"$W4\"}"
expect_body "L6 replay <60 dtk antar tap → debounce SUDAH_PULANG" '"code":"SUDAH_PULANG"'

req POST "$BASE_URL/api/v1/terminal/presensi" \
    'JSON:{"hwid":"A1B2","rfid":"04FF123456","waktu":"07/12/2026 08:00"}'
expect_status "L7 format waktu salah ditolak" 400
expect_body  "L8 kode TIDAK_VALID (format)" '"code":"TIDAK_VALID"'

req POST "$BASE_URL/api/v1/terminal/presensi" \
    'JSON:{"hwid":"A1B2","rfid":"04FF123456","waktu":"2026-13-45 99:99:99"}'
expect_status "L9 tanggal kalender tidak valid ditolak" 400

W_OLD="1999-01-01 00:00:00"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"04FF123456\",\"waktu\":\"$W_OLD\"}"
expect_status "L10 waktu > 7 hari ke belakang ditolak" 400

W_FUT="2099-01-01 00:00:00"
req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"04FF123456\",\"waktu\":\"$W_FUT\"}"
expect_status "L11 waktu di masa depan ditolak" 400
expect_body  "L12 pesan TIDAK_VALID (rentang waktu)" '"code":"TIDAK_VALID"'

req POST "$BASE_URL/api/v1/terminal/presensi" \
    "JSON:{\"hwid\":\"A1B2\",\"rfid\":\"$RFID_L\"}"
expect_body "L13 tap tanpa parameter waktu tetap normal (kompatibel v1/v2)" '"code":"SUDAH_LENGKAP"'

# ---------------------------------------------------------------------------
section "K. Bersih-bersih data uji"
# ---------------------------------------------------------------------------
req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
XID="$(row_id "$BODY" "alert(1)")"
if [ -n "$XID" ]; then
    req POST "$BASE_URL/admin/members.php" "action=delete&id=$XID&csrf_token=$CSRF_AD" "$JAR_AD" FOLLOW
    expect_body "K1 hapus anggota uji XSS" "berhasil dihapus"
else
    fail "K1 anggota uji XSS tidak ditemukan"
fi

req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
NID="$(row_id "$BODY" "Smoke Nonaktif")"
if [ -n "$NID" ]; then
    req POST "$BASE_URL/admin/members.php" "action=delete&id=$NID&csrf_token=$CSRF_AD" "$JAR_AD" FOLLOW
    expect_body "K2 hapus anggota nonaktif uji" "berhasil dihapus"
else
    fail "K2 anggota nonaktif uji tidak ditemukan"
fi

req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
MID2="$(row_id "$BODY" "Smoke Member")"
if [ -n "$MID2" ]; then
    req POST "$BASE_URL/admin/members.php" "action=delete&id=$MID2&csrf_token=$CSRF_AD" "$JAR_AD" FOLLOW
    expect_body "K3 hapus anggota uji" "berhasil dihapus"
else
    fail "K3 anggota uji tidak ditemukan"
fi

req GET "$BASE_URL/admin/terminals.php" "" "$JAR_AD"
TID2="$(row_id "$BODY" "Smoke Terminal")"
if [ -n "$TID2" ]; then
    req POST "$BASE_URL/admin/terminals.php" "action=delete&id=$TID2&csrf_token=$CSRF_AD" "$JAR_AD" FOLLOW
    expect_body "K4 hapus terminal uji" "berhasil dihapus"
else
    fail "K4 terminal uji tidak ditemukan"
fi

req GET "$BASE_URL/superadmin/admins.php" "" "$JAR_SA"
AID2="$(row_id "$BODY" "smoke.admin")"
if [ -n "$AID2" ]; then
    req POST "$BASE_URL/superadmin/admins.php" "action=delete&id=$AID2&csrf_token=$CSRF_SA" "$JAR_SA" FOLLOW
    expect_body "K5 hapus admin uji" "berhasil dihapus"
else
    fail "K5 admin uji tidak ditemukan"
fi

req GET "$BASE_URL/admin/members.php" "" "$JAR_AD"
OID="$(row_id "$BODY" "Smoke Offline")"
if [ -n "$OID" ]; then
    req POST "$BASE_URL/admin/members.php" "action=delete&id=$OID&csrf_token=$CSRF_AD" "$JAR_AD" FOLLOW
    expect_body "K7 anggota ber-riwayat tidak bisa dihapus (immutable)" "tidak dapat dihapus"
else
    fail "K7 anggota uji offline tidak ditemukan"
fi

req GET "$BASE_URL/superadmin/groups.php" "" "$JAR_SA"
GID2="$(row_id "$BODY" "ZZ Smoke Group R2")"
if [ -n "$GID2" ]; then
    req POST "$BASE_URL/superadmin/groups.php" "action=delete&id=$GID2&csrf_token=$CSRF_SA" "$JAR_SA" FOLLOW
    expect_body "K6 hapus group uji" "berhasil dihapus"
else
    fail "K6 group uji tidak ditemukan"
fi

# ---------------------------------------------------------------------------
printf '\n============================================\n'
printf 'Ringkasan: %d lulus, %d gagal (total %d)\n' "$PASS" "$FAIL" "$((PASS + FAIL))"
printf '============================================\n'
if [ "$FAIL" -eq 0 ]; then echo "SMOKE TEST LULUS SEMUA"; exit 0; fi
echo "ADA PENGUJIAN YANG GAGAL"
exit 1
