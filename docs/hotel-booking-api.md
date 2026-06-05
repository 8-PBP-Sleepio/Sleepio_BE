# Sleepio Hotel Booking API

## Artisan Commands

```bash
composer require laravel/sanctum
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan serve
```

Untuk reset database lokal development:

```bash
php artisan migrate:fresh --seed
```

## Main Files

- Migrations: `database/migrations/2026_05_25_000000_create_personal_access_tokens_table.php`, `database/migrations/2026_05_25_000100_create_hotel_booking_tables.php`
- Models: `app/Models/*`
- API controllers: `app/Http/Controllers/Api/*`
- Booking logic: `app/Services/BookingService.php`
- Routes: `routes/api.php`
- Config: `config/hotel_booking.php`

## Folder Structure

```text
app/
  Http/Controllers/Api/
    Auth/
    Bookings/
    Catalog/
    Hotels/
    Notifications/
    Payments/
    Profile/
    Reviews/
    Rooms/
    Uploads/
  Models/
  Services/BookingService.php
database/
  factories/
  migrations/
  seeders/
routes/api.php
```

## Auth Header

```http
Authorization: Bearer <access_token>
Accept: application/json
Content-Type: application/json
```

## Postman Payload Examples

### Register

`POST /api/v1/auth/register`

```json
{
  "name": "Kinaya",
  "email": "kinaya@example.com",
  "password": "password123",
  "password_confirmation": "password123",
  "phone": "081234567890"
}
```

### Login

`POST /api/v1/auth/login`

```json
{
  "email": "test@example.com",
  "password": "password",
  "device_name": "flutter-android"
}
```

### Search Hotels

`GET /api/v1/hotels?search=yogyakarta&per_page=10`

Pencarian hotel mencocokkan `name`, `city`, dan `address`, lalu daftar tetap diurutkan dari rating tertinggi ke terendah.

Alternatif pencarian lokasi:

`GET /api/v1/hotels?location=malioboro&per_page=10`

Field `average_rating` pada hotel dihitung dari semua review kamar di hotel tersebut, jadi halaman home bisa langsung memakai endpoint ini untuk daftar rekomendasi/popular.

### List Rooms Per Hotel

`GET /api/v1/hotels/1/rooms`

Alternatif query yang setara:

`GET /api/v1/rooms?hotel_id=1`

### Room Detail

`GET /api/v1/hotels/1/rooms/1`

Room detail response memuat:

- `room_images` untuk carousel foto kamar
- `facilities` untuk fasilitas kamar
- `average_rating` untuk rating kamar dari seluruh review
- `reviews` beserta `review_images` dan `user`

### Create Hotel

`POST /api/v1/hotels`

```json
{
  "name": "Sleepio Malioboro",
  "description": "Hotel nyaman dekat pusat kota.",
  "address": "Jl. Malioboro No. 1",
  "city": "Yogyakarta",
  "latitude": -7.79558,
  "longitude": 110.36949,
  "thumbnail": "uploads/hotels/sleepio.jpg",
  "images": [
    "uploads/hotels/lobby.jpg",
    "uploads/hotels/pool.jpg"
  ]
}
```

### Create Room

`POST /api/v1/rooms`

```json
{
  "hotel_id": 1,
  "room_type_id": 2,
  "room_number": "DLX-101",
  "title": "Deluxe City View",
  "description": "Kamar luas dengan pemandangan kota.",
  "capacity": 2,
  "price_per_night": 750000,
  "total_room": 8,
  "available_room": 8,
  "facility_ids": [1, 2, 4],
  "images": [
    "uploads/rooms/dlx-101-1.jpg",
    "uploads/rooms/dlx-101-2.jpg"
  ]
}
```

### Create Booking

`POST /api/v1/bookings`

```json
{
  "room_id": 1,
  "check_in": "2026-06-01",
  "check_out": "2026-06-03",
  "guest_total": 2,
  "addons": [
    { "id": 1, "qty": 2 },
    { "id": 3, "qty": 1 }
  ]
}
```

Business logic:

- `total_night = check_out - check_in`
- `subtotal = price_per_night * total_night`
- `booking_addons.subtotal = addon.price * qty`
- `admin_fee = (subtotal + addon_subtotal) * HOTEL_BOOKING_ADMIN_FEE_RATE`
- `total_price = subtotal + addon_subtotal + admin_fee`
- `booking_code`, `qr_code`, dan `pdf_receipt` dibuat otomatis

### Create Payment

`POST /api/v1/payments`

```json
{
  "booking_id": 1,
  "payment_method": "BCA",
  "payment_status": "success",
  "payment_proof": "uploads/payments/proof.jpg"
}
```

Jika `payment_status` adalah `success`, `paid_at` dan `transaction_id` dibuat otomatis bila belum dikirim.

### Create Review

`POST /api/v1/reviews`

Headers:

```http
Authorization: Bearer <access_token>
Accept: application/json
```

JSON body dengan foto yang sudah di-upload:

```json
{
  "booking_id": 1,
  "rating": 5,
  "comment": "Kamarnya bersih dan staff ramah.",
  "image_urls": [
    "uploads/reviews/review-1.jpg"
  ]
}
```

Review hanya bisa dibuat untuk booking milik user yang statusnya `completed`, dan satu booking hanya boleh punya satu review.

Kalau ingin upload foto review langsung dari galeri atau kamera, pakai `form-data`:

```text
booking_id: 1
rating: 5
comment: Kamarnya bersih dan staff ramah.
images[]: <file>
images[]: <file>
```

Backend akan menyimpan file ke folder `uploads/reviews` dan mengembalikan `review_images` di response.

### Upload Image

`POST /api/v1/uploads/images`

Form-data:

```text
image: <file>
folder: rooms
```

## Standard JSON Response

```json
{
  "status": true,
  "message": "Booking created successfully.",
  "data": {
    "id": 1,
    "booking_code": "SLP-20260525-ABC123",
    "status": "pending",
    "total_price": 1725000
  }
}
```

Paginated response adds `meta` and `links` beside `data`.
