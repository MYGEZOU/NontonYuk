# Dokumentasi API — NontonYuk (Tiket Bioskop Medan)

Dokumentasi lengkap REST API untuk aplikasi pemesanan tiket bioskop **NontonYuk** yang dibangun menggunakan **CodeIgniter 4** dan **PostgreSQL (Supabase)**.

---

## Daftar Isi

1. [Informasi Umum](#1-informasi-umum)
2. [CORS & Format Request](#2-cors--format-request)
3. [Autentikasi & Keamanan](#3-autentikasi--keamanan)
4. [Format Respons Standar & Kode Status HTTP](#4-format-respons-standar--kode-status-http)
5. [Ringkasan Semua Endpoint](#5-ringkasan-semua-endpoint)
6. [Endpoint Autentikasi (`/api/*`)](#6-endpoint-autentikasi)
   - [`POST /api/register`](#post-apiregister)
   - [`POST /api/login`](#post-apilogin)
   - [`POST /api/logout`](#post-apilogout)
   - [`GET /api/me`](#get-apime)
7. [Endpoint Katalog Publik (`/api/*`)](#7-endpoint-katalog-publik)
   - [`GET /api/movies`](#get-apimovies)
   - [`GET /api/showtimes`](#get-apishowtimes)
   - [`GET /api/showtimes/{showtime_id}/seats`](#get-apishowtimesshowtime_idseats)
   - [`GET /api/studios`](#get-apistudios)
8. [Endpoint Pemesanan Customer (`/api/*`)](#8-endpoint-pemesanan-customer)
   - [`POST /api/bookings`](#post-apibookings)
   - [`GET /api/my-bookings`](#get-apimy-bookings)
9. [Endpoint Admin (`/api/admin/*`)](#9-endpoint-admin)
   - [`GET /api/admin/dashboard`](#get-apiadmindashboard)
   - [`GET /api/admin/movies`](#get-apiadminmovies)
   - [`POST /api/admin/movies`](#post-apiadminmovies)
   - [`PUT /api/admin/movies/{id}`](#put-apiadminmoviesid)
   - [`DELETE /api/admin/movies/{id}`](#delete-apiadminmoviesid)
   - [`GET /api/admin/showtimes`](#get-apiadminshowtimes)
   - [`POST /api/admin/showtimes`](#post-apiadminshowtimes)
   - [`PUT /api/admin/showtimes/{id}`](#put-apiadminshowtimesid)
   - [`DELETE /api/admin/showtimes/{id}`](#delete-apiadminshowtimesid)
   - [`GET /api/admin/bookings`](#get-apiadminbookings)
10. [Aturan Bisnis & Catatan Teknis](#10-aturan-bisnis--catatan-teknis)

---

## 1. Informasi Umum

| Properti | Nilai |
| --- | --- |
| **Base URL (Lokal)** | `http://localhost:8080/api` |
| **Framework** | CodeIgniter 4 (`App\Controllers\Api\*`) |
| **Database** | PostgreSQL (Supabase) |
| **Zona Waktu** | `Asia/Jakarta` (WIB / UTC+7) |
| **Format Pertukaran Data** | JSON (`application/json`) |
| **Total Endpoint** | 20 Endpoint |

> **Catatan Normalisasi Tipe Data PostgreSQL:**  
> Driver PostgreSQL CodeIgniter 4 mengembalikan tipe numerik sebagai `string` dan boolean sebagai `'t'`/`'f'`. Seluruh endpoint telah menormalisasi data melalui `BaseApiController` sehingga respons JSON selalu menggunakan tipe native (`int`, `float`, `bool`, dan `array`).

---

## 2. CORS & Format Request

### CORS (`App\Filters\CorsFilter`)
Semua route dengan prefix `api/` secara global menerapkan header CORS berikut:
- `Access-Control-Allow-Origin: *`
- `Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, Accept`
- `Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS`
- `Access-Control-Max-Age: 86400`

Request preflight `OPTIONS` ke `/api/*` otomatis dijawab dengan status **`204 No Content`**.

### Format Body Request
Controller membaca body menggunakan `BaseApiController::payload()`:
1. Utamanya membaca **JSON body** (`Content-Type: application/json`).
2. Jika tidak ada JSON body, otomatis fallback ke **form POST** (`$_POST`).

---

## 3. Autentikasi & Keamanan

### Bearer Token (`App\Filters\ApiAuthFilter`)
Endpoint yang diproteksi menggunakan filter `apiauth` (atau `apiauth:admin` khusus admin) mewajibkan header:

```http
Authorization: Bearer <token_64_karakter_hex>
```

Detail teknis token:
- Token dibuat sepanjang **64 karakter hex** (`bin2hex(random_bytes(32))`) saat `POST /api/register` atau `POST /api/login`.
- Hanya hash **`sha256`** dari token yang disimpan di kolom `users.api_token`.
- **Single Active Session / Rotasi Token:** Setiap login ulang akan menimpa `api_token` lama sehingga token sebelumnya otomatis tidak berlaku.
- Terdapat 2 role pengguna: `customer` dan `admin`.

### Rate Limiting Login
- Maksimal **10 percobaan login gagal** dalam jendela **60 detik** per alamat IP (disimpan di cache dengan key `login_<md5(ip)>`).
- Jika melebihi batas, API mengembalikan status **`429 Too Many Requests`**.
- Jika login berhasil, counter percobaan gagal untuk IP tersebut langsung dihapus.

### Akun Demo
| Role | Email | Password |
| --- | --- | --- |
| `admin` | `admin@nontonyuk.id` | `password123` |
| `customer` | `satria@nontonyuk.id` | `password123` |
| `customer` | `hafitz@nontonyuk.id` | `password123` |

---

## 4. Format Respons Standar & Kode Status HTTP

### Respons Sukses
```json
{
  "status": true,
  "message": "Pesan deskriptif dalam Bahasa Indonesia",
  "data": { }
}
```
*(Untuk endpoint tanpa payload seperti logout, `data` bernilai `null`.)*

### Respons Gagal
```json
{
  "status": false,
  "message": "Pesan kesalahan utama",
  "errors": {
    "nama_field": "Detail kesalahan validasi field."
  }
}
```
*(Jika tidak ada error per-field, `errors` berupa objek kosong `{}`.)*

### Daftar Kode Status HTTP
| Kode | Arti | Penggunaan |
| --- | --- | --- |
| `200` | OK | Permintaan berhasil diproses |
| `201` | Created | Resource baru berhasil dibuat (`register`, `bookings`, `createMovie`, `createShowtime`) |
| `204` | No Content | Preflight CORS `OPTIONS` |
| `401` | Unauthorized | Token tidak ada, format salah, token tidak valid/kedaluwarsa, atau kredensial login salah |
| `403` | Forbidden | Token valid, tetapi role bukan `admin` saat mengakses `/api/admin/*` |
| `404` | Not Found | Film atau jadwal yang diminta tidak ditemukan |
| `409` | Conflict | Kursi sudah dipesan orang lain, jadwal bentrok, atau film/jadwal masih terhubung ke data anak saat akan dihapus |
| `422` | Unprocessable Entity | Validasi input gagal atau aturan bisnis (mis. jadwal sudah dimulai, maksimal 6 kursi) |
| `429` | Too Many Requests | Rate limit login terlampaui (10x/menit per IP) |
| `500` | Internal Server Error | Kegagalan transaksi database yang tidak terduga |

---

## 5. Ringkasan Semua Endpoint

| Kelompok | Method | Endpoint | Akses | Controller |
| --- | --- | --- | --- | --- |
| Auth | `POST` | `/api/register` | Publik | `AuthController::register` |
| Auth | `POST` | `/api/login` | Publik | `AuthController::login` |
| Auth | `POST` | `/api/logout` | Token (`customer`/`admin`) | `AuthController::logout` |
| Auth | `GET` | `/api/me` | Token (`customer`/`admin`) | `AuthController::me` |
| Katalog | `GET` | `/api/movies` | Publik | `BioskopController::movies` |
| Katalog | `GET` | `/api/showtimes` | Publik | `BioskopController::showtimes` |
| Katalog | `GET` | `/api/showtimes/{showtime_id}/seats` | Publik | `BioskopController::seats` |
| Katalog | `GET` | `/api/studios` | Publik | `BioskopController::studios` |
| Booking | `POST` | `/api/bookings` | Token (`customer`/`admin`) | `BookingController::create` |
| Booking | `GET` | `/api/my-bookings` | Token (`customer`/`admin`) | `BookingController::index` |
| Admin | `GET` | `/api/admin/dashboard` | Token (`admin`) | `AdminController::dashboard` |
| Admin | `GET` | `/api/admin/movies` | Token (`admin`) | `AdminController::movies` |
| Admin | `POST` | `/api/admin/movies` | Token (`admin`) | `AdminController::createMovie` |
| Admin | `PUT` | `/api/admin/movies/{id}` | Token (`admin`) | `AdminController::updateMovie` |
| Admin | `DELETE` | `/api/admin/movies/{id}` | Token (`admin`) | `AdminController::deleteMovie` |
| Admin | `GET` | `/api/admin/showtimes` | Token (`admin`) | `AdminController::showtimes` |
| Admin | `POST` | `/api/admin/showtimes` | Token (`admin`) | `AdminController::createShowtime` |
| Admin | `PUT` | `/api/admin/showtimes/{id}` | Token (`admin`) | `AdminController::updateShowtime` |
| Admin | `DELETE` | `/api/admin/showtimes/{id}` | Token (`admin`) | `AdminController::deleteShowtime` |
| Admin | `GET` | `/api/admin/bookings` | Token (`admin`) | `AdminController::bookings` |

---

## 6. Endpoint Autentikasi

### `POST /api/register`
Mendaftarkan akun pelanggan baru (`role: "customer"`) sekaligus langsung menerbitkan Bearer token agar pengguna bisa langsung melakukan pemesanan.

- **Akses:** Publik
- **Headers:** `Content-Type: application/json`

#### Request Body
| Field | Tipe | Wajib | Aturan Validasi |
| --- | --- | --- | --- |
| `full_name` | `string` | Ya | Minimal 3 karakter, maksimal 100 karakter (di-`trim`) |
| `email` | `string` | Ya | Format email valid, maksimal 100 karakter, unik di tabel `users.email` (disimpan lowercase) |
| `password` | `string` | Ya | Minimal 8 karakter, maksimal 72 karakter (di-hash dengan `PASSWORD_BCRYPT`) |
| `phone` | `string` | Tidak | Opsional (`permit_empty`), jika diisi: 8–20 karakter, regex `/^[0-9+\-\s]+$/` |

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/register \
  -H "Content-Type: application/json" \
  -d '{
    "full_name": "Budi Santoso",
    "email": "budi@example.com",
    "password": "password123",
    "phone": "081234567890"
  }'
```

#### Respons Sukses (`201 Created`)
```json
{
  "status": true,
  "message": "Selamat datang di NontonYuk! Akun kamu sudah aktif.",
  "data": {
    "token": "a1b2c3d4...64_karakter_hex...",
    "user": {
      "user_id": 4,
      "full_name": "Budi Santoso",
      "email": "budi@example.com",
      "role": "customer"
    }
  }
}
```

#### Respons Gagal (`422 Unprocessable Entity`)
```json
{
  "status": false,
  "message": "Data pendaftaran belum lengkap.",
  "errors": {
    "email": "Email sudah terdaftar.",
    "password": "Kata sandi minimal 8 karakter."
  }
}
```

---

### `POST /api/login`
Masuk menggunakan email dan kata sandi untuk mendapatkan Bearer token baru. Token lama pengguna akan tergantikan.

- **Akses:** Publik (dibatasi 10 percobaan gagal/menit per IP)
- **Headers:** `Content-Type: application/json`

#### Request Body
| Field | Tipe | Wajib | Aturan Validasi |
| --- | --- | --- | --- |
| `email` | `string` | Ya | Format email valid (dicocokkan secara lowercase) |
| `password` | `string` | Ya | Wajib diisi |

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "satria@nontonyuk.id",
    "password": "password123"
  }'
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Berhasil masuk. Selamat menonton!",
  "data": {
    "token": "e5f6a7b8...64_karakter_hex...",
    "user": {
      "user_id": 2,
      "full_name": "Satria",
      "email": "satria@nontonyuk.id",
      "role": "customer"
    }
  }
}
```

#### Respons Gagal
- **`422 Unprocessable Entity`** — Field tidak lengkap/format email salah (`"Email dan kata sandi wajib diisi."`)
- **`401 Unauthorized`** — Email tidak ditemukan atau kata sandi salah (`"Email atau kata sandi salah."`)
- **`429 Too Many Requests`** — Gagal ≥ 10 kali dalam 60 detik (`"Terlalu banyak percobaan masuk. Coba lagi dalam satu menit."`)

---

### `POST /api/logout`
Menghapus `api_token` milik pengguna aktif di database sehingga token saat ini tidak lagi berlaku.

- **Akses:** Token (`apiauth`)
- **Headers:** `Authorization: Bearer <token>`

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/logout \
  -H "Authorization: Bearer <token>"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Kamu sudah keluar.",
  "data": null
}
```

---

### `GET /api/me`
Memvalidasi token yang sedang digunakan dan mengembalikan profil pengguna aktif.

- **Akses:** Token (`apiauth`)
- **Headers:** `Authorization: Bearer <token>`

#### Contoh Request
```bash
curl -X GET http://localhost:8080/api/me \
  -H "Authorization: Bearer <token>"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Sesi valid",
  "data": {
    "user": {
      "user_id": 2,
      "full_name": "Satria",
      "email": "satria@nontonyuk.id",
      "phone": "081234567890",
      "role": "customer"
    }
  }
}
```

#### Respons Gagal (`401 Unauthorized`)
- Header `Authorization` tidak ada atau bukan format `Bearer <64-hex>`: `"Token tidak ditemukan. Silakan masuk terlebih dahulu."`
- Hash token tidak cocok dengan database: `"Sesi sudah berakhir. Silakan masuk kembali."`

---

## 7. Endpoint Katalog Publik

### `GET /api/movies`
Mengambil daftar film dari view `public.v_movies_lengkap_3nf`, diurutkan berdasarkan `popularity DESC, title ASC`.

- **Akses:** Publik

#### Query Parameters
| Parameter | Tipe | Default | Keterangan |
| --- | --- | --- | --- |
| `search` | `string` | `""` | Pencarian case-insensitive (`ILIKE`) pada `title` atau `original_title` |
| `age_rating` | `string` | `""` | Filter rating usia. Nilai valid: `SU`, `R13+`, `D17+`, `D21+` |
| `limit` | `integer` | `12` | Jumlah maksimal film yang dikembalikan (dibatasi maksimal `50`; jika ≤ 0 akan memakai `12`) |

#### Contoh Request
```bash
curl -s "http://localhost:8080/api/movies?search=dune&age_rating=R13%2B&limit=10"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Daftar film berhasil dimuat.",
  "data": {
    "movies": [
      {
        "movie_id": 1,
        "title": "Dune: Part Two",
        "original_title": "Dune: Part Two",
        "release_date": "2024-02-27",
        "original_language": "en",
        "duration_minutes": 166,
        "age_rating": "R13+",
        "vote_average": 8.3,
        "vote_count": 5200,
        "popularity": 950.5,
        "genre_ids": [1, 2],
        "genre_names": ["Sci-Fi", "Adventure"],
        "poster_path": "/posters/dune2.jpg",
        "backdrop_path": "/backdrops/dune2.jpg",
        "overview": "Paul Atreides unites with Chani and the Fremen while seeking revenge..."
      }
    ],
    "total": 1
  }
}
```

---

### `GET /api/showtimes`
Mengambil daftar jadwal tayang dari view `public.v_jadwal_bioskop_medan`, diurutkan berdasarkan `show_date ASC, start_time ASC, cinema_name ASC`.

- **Akses:** Publik

#### Query Parameters
| Parameter | Tipe | Keterangan |
| --- | --- | --- |
| `movie_id` | `integer` | Filter berdasarkan ID film (> 0) |
| `date` | `string` | Filter tanggal tayang dengan format `YYYY-MM-DD` |
| `kecamatan` | `string` | Filter nama kecamatan bioskop (exact match) |
| `studio_type` | `string` | Filter tipe studio (exact match, mis. `Regular`, `Premiere`, `IMAX`) |

#### Contoh Request
```bash
curl -s "http://localhost:8080/api/showtimes?movie_id=1&date=2026-12-01"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Jadwal berhasil dimuat.",
  "data": {
    "showtimes": [
      {
        "showtime_id": 38,
        "movie_id": 1,
        "movie_title": "Dune: Part Two",
        "age_rating": "R13+",
        "duration_minutes": 166,
        "poster_path": "/posters/dune2.jpg",
        "show_date": "2026-12-01",
        "start_time": "19:30",
        "studio_id": 2,
        "cinema_name": "Cinema XXI Centre Point",
        "kecamatan": "Medan Timur",
        "studio_name": "Premiere 1",
        "studio_type": "Premiere",
        "ticket_price": 100000.0,
        "total_capacity": 12,
        "seats_booked": 2,
        "seats_available": 10,
        "is_started": false,
        "starts_at": "2026-12-01T19:30:00+07:00"
      }
    ]
  }
}
```
> Field `is_started` bernilai `true` apabila waktu tayang (`Asia/Jakarta`) sudah melewati atau sama dengan waktu server saat ini.

---

### `GET /api/showtimes/{showtime_id}/seats`
Mengambil detail jadwal beserta denah seluruh kursi pada studio terkait dan status ketersediaannya (`is_booked`), diurutkan berdasarkan `row_label ASC, seat_number ASC`.

- **Akses:** Publik

#### Path Parameters
| Parameter | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- |
| `showtime_id` | `integer` | Ya | ID jadwal tayang |

#### Contoh Request
```bash
curl -s "http://localhost:8080/api/showtimes/38/seats"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Denah kursi berhasil dimuat.",
  "data": {
    "showtime": {
      "showtime_id": 38,
      "movie_id": 1,
      "movie_title": "Dune: Part Two",
      "age_rating": "R13+",
      "duration_minutes": 166,
      "poster_path": "/posters/dune2.jpg",
      "show_date": "2026-12-01",
      "start_time": "19:30",
      "studio_id": 2,
      "cinema_name": "Cinema XXI Centre Point",
      "kecamatan": "Medan Timur",
      "studio_name": "Premiere 1",
      "studio_type": "Premiere",
      "ticket_price": 100000.0,
      "total_capacity": 12,
      "seats_booked": 2,
      "seats_available": 10,
      "is_started": false,
      "starts_at": "2026-12-01T19:30:00+07:00"
    },
    "seats": [
      {
        "seat_id": 13,
        "seat_code": "A1",
        "row_label": "A",
        "seat_number": 1,
        "is_booked": false
      },
      {
        "seat_id": 19,
        "seat_code": "B3",
        "row_label": "B",
        "seat_number": 3,
        "is_booked": true
      }
    ]
  }
}
```

#### Respons Gagal (`404 Not Found`)
```json
{
  "status": false,
  "message": "Jadwal tidak ditemukan.",
  "errors": {}
}
```

---

### `GET /api/studios`
Mengambil daftar seluruh studio bioskop, ringkasan agregasi per tipe studio (`studio_types`), daftar nama bioskop unik (`cinemas`), dan daftar kecamatan unik (`kecamatan`).

- **Akses:** Publik

#### Contoh Request
```bash
curl -s "http://localhost:8080/api/studios"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Data studio berhasil dimuat.",
  "data": {
    "studios": [
      {
        "studio_id": 1,
        "cinema_name": "Cinema XXI Centre Point",
        "kecamatan": "Medan Timur",
        "address": "Jl. Jawa No. 8, Medan",
        "studio_name": "Studio 1",
        "studio_type": "Regular",
        "capacity": 20,
        "base_price": 50000.0
      }
    ],
    "studio_types": [
      {
        "studio_type": "Regular",
        "min_price": 50000.0,
        "total_studios": 3,
        "total_seats": 60,
        "cinemas": [
          "Cinema XXI Centre Point"
        ]
      }
    ],
    "cinemas": [
      "Cinema XXI Centre Point"
    ],
    "kecamatan": [
      "Medan Timur"
    ]
  }
}
```

---

## 8. Endpoint Pemesanan Customer

### `POST /api/bookings`
Membuat transaksi pemesanan tiket baru. Proses berjalan dalam transaksi database dengan penguncian baris jadwal (`SELECT ... FOR UPDATE`), pengecekan kepemilikan kursi pada studio jadwal, validasi bentrok kursi, dan pengaman constraint unik `uq_showtime_seat`. Status pembayaran langsung diset `PAID` (simulasi pembayaran demo) dengan kode booking berformat `TIX-YYYYMMDD-XXXXX`.

- **Akses:** Token (`apiauth`)
- **Headers:**
  - `Authorization: Bearer <token>`
  - `Content-Type: application/json`

#### Request Body
| Field | Tipe | Wajib | Aturan |
| --- | --- | --- | --- |
| `showtime_id` | `integer` | Ya | ID jadwal tayang (> 0), jadwal harus ada dan belum dimulai (`starts_at > now`) |
| `seat_ids` | `integer[]` | Ya | Array ID kursi tidak kosong, duplikat otomatis disaring, **maksimal 6 kursi** per transaksi, semua kursi harus milik `studio_id` dari jadwal |

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/bookings \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{
    "showtime_id": 38,
    "seat_ids": [5, 6]
  }'
```

#### Respons Sukses (`201 Created`)
```json
{
  "status": true,
  "message": "Tiket berhasil dipesan. Sampai jumpa di bioskop!",
  "data": {
    "booking": {
      "booking_id": 12,
      "booking_code": "TIX-20261201-K9M2P",
      "booking_time": "2026-12-01 20:15:30",
      "movie_title": "Dune: Part Two",
      "poster_path": "/posters/dune2.jpg",
      "age_rating": "R13+",
      "duration_minutes": 166,
      "cinema_name": "Cinema XXI Centre Point",
      "kecamatan": "Medan Timur",
      "studio_name": "Premiere 1",
      "studio_type": "Premiere",
      "show_date": "2026-12-01",
      "start_time": "19:30",
      "seat_codes": ["B1", "B2"],
      "seat_count": 2,
      "unit_price": 100000.0,
      "total_price": 200000.0,
      "payment_status": "PAID",
      "customer_name": "Satria",
      "customer_email": "satria@nontonyuk.id"
    }
  }
}
```

#### Respons Gagal
- **`422 Unprocessable Entity`** — `showtime_id` / `seat_ids` kosong, > 6 kursi, kursi bukan milik studio jadwal, atau jadwal sudah dimulai (`"Jadwal ini sudah dimulai."`).
- **`404 Not Found`** — Jadwal tidak ditemukan.
- **`409 Conflict`** — Salah satu atau lebih kursi baru saja dipesan orang lain. Mengembalikan field tambahan `conflicts`:
```json
{
  "status": false,
  "message": "Kursi B1, B2 baru saja dipesan orang lain.",
  "errors": {
    "seat_ids": "Silakan pilih kursi lain."
  },
  "conflicts": ["B1", "B2"]
}
```
- **`500 Internal Server Error`** — Kegagalan transaksi database.

---

### `GET /api/my-bookings`
Mengambil seluruh riwayat pemesanan/e-ticket milik pengguna yang sedang login, diurutkan dari transaksi terbaru (`booking_time DESC`).

- **Akses:** Token (`apiauth`)
- **Headers:** `Authorization: Bearer <token>`

#### Contoh Request
```bash
curl -s http://localhost:8080/api/my-bookings \
  -H "Authorization: Bearer <token>"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Tiket kamu berhasil dimuat.",
  "data": {
    "bookings": [
      {
        "booking_id": 1,
        "booking_code": "TIX-20261201-AB12C",
        "booking_time": "2026-12-01 14:20:00",
        "total_price": 200000.0,
        "payment_status": "PAID",
        "customer_name": "Satria",
        "customer_email": "satria@nontonyuk.id",
        "movie_title": "Dune: Part Two",
        "poster_path": "/posters/dune2.jpg",
        "age_rating": "R13+",
        "duration_minutes": 166,
        "cinema_name": "Cinema XXI Centre Point",
        "kecamatan": "Medan Timur",
        "studio_name": "Premiere 1",
        "studio_type": "Premiere",
        "show_date": "2026-12-01",
        "start_time": "19:30",
        "seat_codes": ["B3", "B4"],
        "seat_count": 2
      }
    ]
  }
}
```

---

## 9. Endpoint Admin

Seluruh endpoint di bawah ini memerlukan token dari pengguna dengan role **`admin`** (`apiauth:admin`). Jika diakses dengan token `customer`, server mengembalikan **`403 Forbidden`**:
```json
{
  "status": false,
  "message": "Akses ditolak. Halaman ini hanya untuk admin.",
  "errors": {}
}
```

---

### `GET /api/admin/dashboard`
Mengambil ringkasan metrik penjualan (`PAID`), jumlah tiket terjual, total film, jumlah jadwal hari ini, dan deret pendapatan 7 hari terakhir (termasuk hari ini, zona waktu `Asia/Jakarta`).

- **Akses:** Admin (`apiauth:admin`)
- **Headers:** `Authorization: Bearer <admin_token>`

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Ringkasan dashboard berhasil dimuat.",
  "data": {
    "stats": {
      "revenue": 1500000.0,
      "tickets_sold": 24,
      "total_movies": 8,
      "today_showtimes": 12
    },
    "revenue_7_days": [
      { "date": "2026-11-25", "revenue": 0.0 },
      { "date": "2026-11-26", "revenue": 150000.0 },
      { "date": "2026-11-27", "revenue": 200000.0 },
      { "date": "2026-11-28", "revenue": 300000.0 },
      { "date": "2026-11-29", "revenue": 400000.0 },
      { "date": "2026-11-30", "revenue": 250000.0 },
      { "date": "2026-12-01", "revenue": 200000.0 }
    ],
    "today": "2026-12-01"
  }
}
```

---

### `GET /api/admin/movies`
Mengambil seluruh daftar film (`ORDER BY title ASC`) beserta daftar master genre (`ORDER BY genre_name ASC`) untuk kebutuhan form admin.

- **Akses:** Admin (`apiauth:admin`)

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Daftar film berhasil dimuat.",
  "data": {
    "movies": [
      {
        "movie_id": 1,
        "title": "Dune: Part Two",
        "original_title": "Dune: Part Two",
        "release_date": "2024-02-27",
        "original_language": "en",
        "duration_minutes": 166,
        "age_rating": "R13+",
        "vote_average": 8.3,
        "vote_count": 5200,
        "popularity": 950.5,
        "genre_ids": [1, 2],
        "genre_names": ["Sci-Fi", "Adventure"],
        "poster_path": "/posters/dune2.jpg",
        "backdrop_path": "/backdrops/dune2.jpg",
        "overview": "..."
      }
    ],
    "genres": [
      {
        "genre_id": 1,
        "genre_name": "Action",
        "genre_description": "Film aksi dan petualangan"
      }
    ]
  }
}
```

---

### `POST /api/admin/movies`
Menambahkan film baru beserta relasi genrenya di `movie_genres`.

- **Akses:** Admin (`apiauth:admin`)
- **Headers:** `Authorization: Bearer <admin_token>`, `Content-Type: application/json`

#### Request Body
| Field | Tipe | Wajib | Aturan Validasi |
| --- | --- | --- | --- |
| `title` | `string` | Ya | Maksimal 255 karakter |
| `original_title` | `string` | Ya | Maksimal 255 karakter |
| `release_date` | `string` | Ya | Format tanggal `YYYY-MM-DD` |
| `original_language` | `string` | Ya | Maksimal 10 karakter (mis. `"en"`, `"id"`) |
| `duration_minutes` | `integer` | Ya | Bilangan bulat, `1` s.d. `599` |
| `age_rating` | `string` | Ya | Salah satu dari: `SU`, `R13+`, `D17+`, `D21+` |
| `overview` | `string` | Ya | Minimal 20 karakter |
| `genre_ids` | `integer[]` | Tidak* | *Jika key `genre_ids` dikirim, wajib array tidak kosong dan semua ID harus ada di tabel `genres` |
| `vote_average` | `number` | Tidak | Opsional (default `0`), numerik `>= 0` dan `<= 10` (`greater_than[-1]\|less_than[10.001]`) |
| `vote_count` | `integer` | Tidak | Opsional (default `0`), bilangan bulat non-negatif (`is_natural`) |
| `popularity` | `number` | Tidak | Opsional (default `0`), numerik `>= 0` (`greater_than[-1]`) |
| `poster_path` | `string` | Tidak | Opsional (default `""`), maksimal 255 karakter |
| `backdrop_path` | `string` | Tidak | Opsional (default `""`), maksimal 255 karakter |

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/admin/movies \
  -H "Authorization: Bearer <admin_token>" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Interstellar",
    "original_title": "Interstellar",
    "release_date": "2014-11-07",
    "original_language": "en",
    "duration_minutes": 169,
    "age_rating": "R13+",
    "vote_average": 8.7,
    "vote_count": 34000,
    "popularity": 820.5,
    "poster_path": "/posters/interstellar.jpg",
    "backdrop_path": "/backdrops/interstellar.jpg",
    "overview": "A team of explorers travel through a wormhole in space in an attempt to ensure humanity survival.",
    "genre_ids": [1, 2]
  }'
```

#### Respons Sukses (`201 Created`)
```json
{
  "status": true,
  "message": "Film berhasil ditambahkan.",
  "data": {
    "movie": {
      "movie_id": 9,
      "title": "Interstellar",
      "original_title": "Interstellar",
      "release_date": "2014-11-07",
      "original_language": "en",
      "duration_minutes": 169,
      "age_rating": "R13+",
      "vote_average": 8.7,
      "vote_count": 34000,
      "popularity": 820.5,
      "genre_ids": [1, 2],
      "genre_names": ["Action", "Sci-Fi"],
      "poster_path": "/posters/interstellar.jpg",
      "backdrop_path": "/backdrops/interstellar.jpg",
      "overview": "A team of explorers travel through a wormhole in space in an attempt to ensure humanity survival."
    }
  }
}
```

#### Respons Gagal (`422 Unprocessable Entity`)
```json
{
  "status": false,
  "message": "Data film belum lengkap.",
  "errors": {
    "overview": "Sinopsis minimal 20 karakter.",
    "genre_ids": "Pilih minimal satu genre."
  }
}
```

---

### `PUT /api/admin/movies/{id}`
Memperbarui data film yang sudah ada. Aturan validasi sama persis dengan `POST /api/admin/movies`. Jika `genre_ids` disertakan pada payload, relasi genre di `movie_genres` akan disinkronkan ulang.

- **Akses:** Admin (`apiauth:admin`)
- **Path Parameter:** `id` (`integer`, ID film)

#### Respons Sukses (`200 OK`)
Mengembalikan `"message": "Film berhasil diperbarui."` dengan `data.movie` terbaru.

#### Respons Gagal
- **`404 Not Found`** — `"Film tidak ditemukan."`
- **`422 Unprocessable Entity`** — `"Data film belum lengkap."`

---

### `DELETE /api/admin/movies/{id}`
Menghapus film berdasarkan ID. Film **tidak dapat dihapus** apabila masih memiliki jadwal tayang di tabel `showtimes`.

- **Akses:** Admin (`apiauth:admin`)
- **Path Parameter:** `id` (`integer`, ID film)

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Film berhasil dihapus.",
  "data": {
    "movie_id": 9
  }
}
```

#### Respons Gagal
- **`404 Not Found`** — `"Film tidak ditemukan."`
- **`409 Conflict`** — Jika film masih memiliki jadwal:
```json
{
  "status": false,
  "message": "Film ini masih punya 3 jadwal. Hapus jadwalnya terlebih dahulu.",
  "errors": {
    "movie_id": "Masih ada jadwal aktif."
  }
}
```

---

### `GET /api/admin/showtimes`
Mengambil seluruh daftar jadwal tayang (`ORDER BY show_date DESC, start_time ASC`) beserta jumlah transaksi (`bookings_count`) pada masing-masing jadwal.

- **Akses:** Admin (`apiauth:admin`)

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Daftar jadwal berhasil dimuat.",
  "data": {
    "showtimes": [
      {
        "showtime_id": 38,
        "movie_id": 1,
        "studio_id": 2,
        "movie_title": "Dune: Part Two",
        "duration_minutes": 166,
        "age_rating": "R13+",
        "poster_path": "/posters/dune2.jpg",
        "cinema_name": "Cinema XXI Centre Point",
        "kecamatan": "Medan Timur",
        "studio_name": "Premiere 1",
        "studio_type": "Premiere",
        "show_date": "2026-12-01",
        "start_time": "19:30",
        "ticket_price": 100000.0,
        "bookings_count": 1
      }
    ]
  }
}
```

---

### `POST /api/admin/showtimes`
Menambahkan jadwal tayang baru dengan validasi anti-bentrok di studio dan tanggal yang sama. Sistem otomatis menambahkan **buffer pembersihan studio 15 menit** (`CLEANUP_MINUTES = 15`) setelah durasi film selesai untuk mencegah jadwal beririsan.

- **Akses:** Admin (`apiauth:admin`)
- **Headers:** `Authorization: Bearer <admin_token>`, `Content-Type: application/json`

#### Request Body
| Field | Tipe | Wajib | Aturan Validasi |
| --- | --- | --- | --- |
| `movie_id` | `integer` | Ya | ID film yang ada di tabel `movies` |
| `studio_id` | `integer` | Ya | ID studio yang ada di tabel `studios` |
| `show_date` | `string` | Ya | Format tanggal `YYYY-MM-DD` |
| `start_time` | `string` | Ya | Format jam 24 jam `HH:MM` (regex `/^([01][0-9]\|2[0-3]):[0-5][0-9]$/`) |
| `ticket_price` | `number` | Ya | Numerik, lebih besar dari `0` |

#### Contoh Request
```bash
curl -X POST http://localhost:8080/api/admin/showtimes \
  -H "Authorization: Bearer <admin_token>" \
  -H "Content-Type: application/json" \
  -d '{
    "movie_id": 1,
    "studio_id": 2,
    "show_date": "2026-12-04",
    "start_time": "18:00",
    "ticket_price": 100000
  }'
```

#### Respons Sukses (`201 Created`)
```json
{
  "status": true,
  "message": "Jadwal berhasil ditambahkan.",
  "data": {
    "showtime_id": 45,
    "show_date": "2026-12-04",
    "start_time": "18:00",
    "movie_title": "Dune: Part Two",
    "studio_name": "Premiere 1"
  }
}
```

#### Respons Gagal
- **`422 Unprocessable Entity`** — Input tidak valid atau `movie_id`/`studio_id` tidak ditemukan.
- **`409 Conflict`** — Jadwal bentrok dengan jadwal lain pada studio dan tanggal yang sama:
```json
{
  "status": false,
  "message": "Jadwal bentrok dengan \"Dune: Part Two\" (18:00-21:01). Beri jeda minimal 15 menit antar film.",
  "errors": {
    "start_time": "Pilih jam lain atau studio berbeda."
  }
}
```

---

### `PUT /api/admin/showtimes/{id}`
Memperbarui jadwal tayang yang sudah ada. Menggunakan aturan validasi dan pengecekan bentrok yang sama dengan `POST /api/admin/showtimes` (mengecualikan jadwal yang sedang diedit dari pengecekan bentrok).

- **Akses:** Admin (`apiauth:admin`)
- **Path Parameter:** `id` (`integer`, ID jadwal)

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Jadwal berhasil diperbarui.",
  "data": {
    "showtime_id": 45,
    "show_date": "2026-12-04",
    "start_time": "18:30",
    "movie_title": "Dune: Part Two",
    "studio_name": "Premiere 1"
  }
}
```

#### Respons Gagal
- **`404 Not Found`** — `"Jadwal tidak ditemukan."`
- **`422 Unprocessable Entity`** — `"Data jadwal belum lengkap."`
- **`409 Conflict`** — Jadwal bentrok dengan jadwal lain.

---

### `DELETE /api/admin/showtimes/{id}`
Menghapus jadwal tayang. Jadwal **tidak dapat dihapus** apabila sudah memiliki transaksi di tabel `bookings`.

- **Akses:** Admin (`apiauth:admin`)
- **Path Parameter:** `id` (`integer`, ID jadwal)

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Jadwal berhasil dihapus.",
  "data": {
    "showtime_id": 45
  }
}
```

#### Respons Gagal
- **`404 Not Found`** — `"Jadwal tidak ditemukan."`
- **`409 Conflict`** — Jika jadwal sudah memiliki transaksi:
```json
{
  "status": false,
  "message": "Jadwal ini sudah punya 2 transaksi sehingga tidak bisa dihapus.",
  "errors": {
    "showtime_id": "Batalkan atau pindahkan transaksi terlebih dahulu."
  }
}
```

---

### `GET /api/admin/bookings`
Mengambil log seluruh transaksi pemesanan dari semua pengguna (`ORDER BY b.booking_time DESC`) beserta ringkasan jumlah transaksi dan total pendapatan (`PAID`).

- **Akses:** Admin (`apiauth:admin`)

#### Query Parameters
| Parameter | Tipe | Keterangan |
| --- | --- | --- |
| `date` | `string` | Filter tanggal transaksi (`booking_time::date`) dengan format `YYYY-MM-DD` |
| `search` | `string` | Pencarian case-insensitive (`ILIKE`) pada `booking_code` |

#### Contoh Request
```bash
curl -s "http://localhost:8080/api/admin/bookings?date=2026-12-01&search=TIX" \
  -H "Authorization: Bearer <admin_token>"
```

#### Respons Sukses (`200 OK`)
```json
{
  "status": true,
  "message": "Transaksi berhasil dimuat.",
  "data": {
    "bookings": [
      {
        "booking_code": "TIX-20261201-AB12C",
        "booking_time": "2026-12-01 14:20:00",
        "customer_name": "Satria",
        "customer_email": "satria@nontonyuk.id",
        "total_price": 200000.0,
        "payment_status": "PAID",
        "movie_title": "Dune: Part Two",
        "cinema_name": "Cinema XXI Centre Point",
        "studio_name": "Premiere 1",
        "show_date": "2026-12-01",
        "start_time": "19:30",
        "seat_codes": ["B3", "B4"],
        "seat_count": 2
      }
    ],
    "summary": {
      "total_transactions": 1,
      "revenue": 200000.0
    }
  }
}
```

---

## 10. Aturan Bisnis & Catatan Teknis

1. **Pencegahan Double Booking (Concurrency Control):**
   - `POST /api/bookings` membungkus proses pemesanan dalam transaksi database.
   - Baris jadwal dikunci dengan `SELECT showtime_id FROM public.showtimes WHERE showtime_id = ? FOR UPDATE` sehingga pemesanan bersamaan pada jadwal yang sama diproses secara berurutan.
   - Constraint unik `uq_showtime_seat` pada tabel `booking_seats` menjadi pengaman terakhir di level database dan mengembalikan HTTP **`409`**.
2. **Batas Pemesanan Kursi:** Maksimal **6 kursi** per transaksi (`BookingController::MAX_SEATS`).
3. **Validasi Waktu Tayang:** Pemesanan ditolak (`422`) jika waktu mulai jadwal (`show_date + start_time` dalam `Asia/Jakarta`) sudah melewati atau sama dengan waktu saat ini.
4. **Buffer Jadwal Studio (15 Menit):** Penambahan/pembaruan jadwal admin (`AdminController::CLEANUP_MINUTES`) selalu memperhitungkan `duration_minutes + 15 menit` pada jadwal baru maupun jadwal eksisting di studio dan tanggal yang sama.
5. **Integritas Referensial Saat Penghapusan:**
   - Film yang masih memiliki jadwal tidak bisa dihapus (`409`).
   - Jadwal yang sudah memiliki booking tidak bisa dihapus (`409`).
