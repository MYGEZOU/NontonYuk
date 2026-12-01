# NontonYuk — Tiket Bioskop Medan

Aplikasi pemesanan tiket bioskop untuk Medan: katalog film, jadwal per studio, denah kursi real-time, e-ticket, dan dashboard admin. Dibangun dengan **CodeIgniter 4 + PostgreSQL (Supabase) + Tailwind CSS + vanilla JavaScript**. Semua interaksi data lewat `fetch()` ke API internal `/api/...`, tanpa reload halaman.

---

## 1. Fitur

| Halaman | Isi |
| --- | --- |
| `/` | Hero dua kolom, strip bioskop mitra, film "Now Showing" dengan pencarian + filter rating, kartu keunggulan, banner lime 3 langkah, jadwal bioskop per tanggal, kartu tipe studio |
| `/booking/{movie_id}` | Header film, strip 7 hari, filter kecamatan/bioskop/tipe studio, pilihan jam tayang, denah kursi interaktif (maks. 6 kursi), ringkasan sticky, e-ticket modal |
| `/my-tickets` | Semua e-ticket milik pengguna, pencarian kode booking, status pembayaran, tombol cetak |
| `/admin` | Statistik penjualan + grafik 7 hari, CRUD film (termasuk genre), CRUD jadwal dengan validasi bentrok, tabel transaksi |

Detail perilaku:

- **Kursi** — putih = tersedia, lime = dipilih, abu-abu = terisi (disabled). Baris dibentuk dari data API sehingga studio 4×5 dan 3×4 tampil sesuai aslinya, lengkap dengan lorong tengah.
- **Pemesanan** — transaksi database dengan `SELECT ... FOR UPDATE` pada baris jadwal, cek ulang ketersediaan, lalu `uq_showtime_seat` sebagai pengaman terakhir. Bentrok mengembalikan **409** beserta kode kursi yang bentrok.
- **Jam** — semua perhitungan memakai `Asia/Jakarta` (`appTimezone`, "sudah dimulai?", `booking_time`, kode `TIX-YYYYMMDD-XXXXX`).
- **Status UI** — skeleton shimmer, empty state, error state dengan tombol coba lagi, toast sukses/gagal, animasi fade-up saat scroll, dan fallback poster gradien bila berkas gambar tidak ada.

---

## 2. Kebutuhan

- PHP **8.1+** dengan ekstensi `intl`, `pgsql`, `mbstring`, `json` (PHP 8.4 sudah diuji)
- Composer (opsional — folder `vendor/` sudah disertakan)
- Database PostgreSQL 13+ / Supabase

---

## 3. Menjalankan

```bash
# 1. konfigurasi
cp .env.example .env       # lalu isi host/port/user/password Supabase

# 2. (sekali saja) buat skema + data demo
#    jalankan berurutan di SQL Editor Supabase:
#    database/01_schema.sql -> 02_seed.sql -> 03_security.sql -> 04_verify.sql

# 3. jalankan
php spark serve --port 8080
```

Buka <http://localhost:8080>.

> **Tips dev server:** server bawaan PHP menangani satu request per worker. Karena database berada di Supabase (latensi ±0,7 detik), jalankan dengan beberapa worker agar beberapa request paralel tidak saling mengantre:
> `PHP_CLI_SERVER_WORKERS=6 php spark serve --port 8080`
> Untuk produksi gunakan Apache/nginx + PHP-FPM.

### Menjaga jadwal demo tetap relevan

Jadwal di-seed relatif terhadap hari seed dijalankan. Agar selalu ada tayangan hari ini:

```bash
php spark nontonyuk:schedule          # tambah jadwal hari ini..+2 hari, buang jadwal lampau tanpa transaksi
php spark nontonyuk:schedule --days 4 # mau lebih panjang
```

Perintah ini juga menolak jam yang bentrok dalam studio yang sama.

---

## 4. Akun demo

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Admin | `admin@nontonyuk.id` | `password123` |
| Customer | `satria@nontonyuk.id` | `password123` |
| Customer | `hafitz@nontonyuk.id` | `password123` |

`satria@nontonyuk.id` sudah punya satu e-ticket contoh (Dune: Part Two, Premiere, kursi B3–B4).

---

## 5. Struktur

```
app/
  Commands/RefreshSchedule.php     spark nontonyuk:schedule
  Config/                          App (Asia/Jakarta), Database (Postgre), Routes, Filters
  Controllers/
    WebController.php              /, /booking/{id}, /my-tickets, /admin
    Api/AuthController.php         register, login, logout, me
    Api/BioskopController.php      movies, showtimes, seats, studios
    Api/BookingController.php      bookings, my-bookings
    Api/AdminController.php        dashboard, movies, showtimes, bookings
    Api/BaseApiController.php      envelope JSON + normalisasi tipe PostgreSQL
  Filters/ApiAuthFilter.php        Bearer token -> sha256 -> user (+ role)
  Filters/CorsFilter.php           header CORS untuk /api/*
  Libraries/Auth.php               user aktif per request
  Views/layouts/                   main, navbar, footer, auth_modal
  Views/                           home, booking, my_tickets, admin/dashboard
database/                          01_schema, 02_seed, 03_security, 04_verify
public/assets/js/                  api, ui, auth, home, booking, tickets, admin
public/assets/fonts/               Plus Jakarta Sans (self-hosted)
public/posters/                    poster demo 600x900
```

Kunci desain ada di `app/Views/layouts/main.php`: token warna (`--bg`, `--lime`, `--forest`, dst.), `@font-face`, komponen (`btn-lime`, `badge-forest`, `chip`, `input-pill`, `barcode`), dan CSS cetak.

---

## 6. Format respons API

Sukses:

```json
{ "status": true, "message": "Berhasil", "data": { } }
```

Gagal:

```json
{ "status": false, "message": "Data belum lengkap.", "errors": { "email": "Email sudah terdaftar." } }
```

Kode status yang dipakai: 200, 201, 401, 403, 404, 409, 422, 429, 500.

---

## 7. Endpoint

### Publik

| Method | Path | Query / Body |
| --- | --- | --- |
| GET | `/api/movies` | `search`, `age_rating`, `limit` |
| GET | `/api/showtimes` | `movie_id`, `date`, `kecamatan`, `studio_type` |
| GET | `/api/showtimes/{id}/seats` | — |
| GET | `/api/studios` | — |
| POST | `/api/register` | `full_name`, `email`, `password`, `phone` |
| POST | `/api/login` | `email`, `password` |

### Butuh token (`Authorization: Bearer <token>`)

| Method | Path | Keterangan |
| --- | --- | --- |
| GET | `/api/me` | validasi sesi |
| POST | `/api/logout` | hapus token |
| POST | `/api/bookings` | `showtime_id`, `seat_ids[]` (maks. 6) |
| GET | `/api/my-bookings` | tiket milik pengguna |

### Admin (`apiauth:admin`)

| Method | Path |
| --- | --- |
| GET | `/api/admin/dashboard` |
| GET/POST | `/api/admin/movies` |
| PUT/DELETE | `/api/admin/movies/{id}` |
| GET/POST | `/api/admin/showtimes` |
| PUT/DELETE | `/api/admin/showtimes/{id}` |
| GET | `/api/admin/bookings` (`date`, `search`) |

### Contoh curl

```bash
# film & jadwal
curl -s "http://localhost:8080/api/movies?search=dune&limit=4"
curl -s "http://localhost:8080/api/showtimes?movie_id=1&date=2026-12-01"
curl -s "http://localhost:8080/api/showtimes/38/seats"
curl -s "http://localhost:8080/api/studios"

# login -> simpan token
TOKEN=$(curl -s -X POST http://localhost:8080/api/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"satria@nontonyuk.id","password":"password123"}' \
  | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['token'])")

curl -s http://localhost:8080/api/me -H "Authorization: Bearer $TOKEN"
curl -s http://localhost:8080/api/my-bookings -H "Authorization: Bearer $TOKEN"

# pesan 2 kursi
curl -s -X POST http://localhost:8080/api/bookings \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"showtime_id":38,"seat_ids":[5,6]}'

# admin
ATOKEN=$(curl -s -X POST http://localhost:8080/api/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@nontonyuk.id","password":"password123"}' \
  | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['token'])")

curl -s http://localhost:8080/api/admin/dashboard -H "Authorization: Bearer $ATOKEN"
curl -s "http://localhost:8080/api/admin/bookings?search=TIX" -H "Authorization: Bearer $ATOKEN"

# buat jadwal (akan 409 bila bentrok)
curl -s -X POST http://localhost:8080/api/admin/showtimes \
  -H "Authorization: Bearer $ATOKEN" -H 'Content-Type: application/json' \
  -d '{"movie_id":1,"studio_id":2,"show_date":"2026-12-04","start_time":"18:00","ticket_price":100000}'
```

---

## 8. Catatan teknis

- **Token** — 64 karakter hex, hanya hash `sha256` yang disimpan di `users.api_token`. Login ulang merotasi token (sesi lama otomatis tidak berlaku).
- **Rate limit login** — 10 percobaan per menit per IP (cache file), balasan `429`.
- **PostgreSQL** — driver CI4 mengembalikan numerik sebagai string dan boolean sebagai `'t'/'f'`; semua nilai dinormalisasi di `BaseApiController` sebelum dikirim. `genre_names` dipecah menjadi array.
- **Keamanan Supabase** — RLS aktif di semua tabel, view memakai `security_invoker`, dan hak `anon`/`authenticated` dicabut sehingga REST API Supabase tidak bisa membaca data (lihat `database/03_security.sql`).
- **XSS** — semua teks dinamis dari API di-escape (`NyUI.escapeHtml`) sebelum masuk `innerHTML`.
- **Poster** — jalur seperti `/posters/dune2.jpg` diambil dari `public/posters`. Bila berkas hilang, komponen otomatis menampilkan gradien + ikon film + judul, jadi tidak pernah ada gambar rusak.
- **`.env`** — berisi kredensial database. Berkas ini sudah masuk `.gitignore`; jangan di-commit. Ganti kata sandi database setelah demo bila repositori dibagikan.

---

## 9. Uji cepat yang sudah dijalankan

- Login/logout lewat modal, sesi divalidasi `GET /api/me` saat halaman dibuka.
- Pemesanan 2 kursi → e-ticket terbit, kursi langsung terkunci, pemesanan ulang kursi yang sama menghasilkan **409**.
- CRUD film & jadwal dari dashboard admin, termasuk penolakan jadwal bentrok ("Jadwal bentrok dengan ... Beri jeda minimal 15 menit").
- Transaksi muncul di tabel admin dan di halaman Tiket Saya.
- Tampilan diuji pada lebar 1440px dan 390px.
