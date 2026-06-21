# Sleepio - Aplikasi Pemesanan Hotel

## Pendahuluan

Sleepio merupakan aplikasi pemesanan hotel berbasis Flutter yang dikembangkan sebagai proyek Tugas Besar Mata Kuliah Pemrograman Berbasis Platform. Aplikasi ini dirancang untuk mempermudah proses pencarian, pemesanan, dan pengelolaan layanan hotel melalui perangkat mobile.

Sleepio menyediakan berbagai fitur utama, seperti pencarian hotel, pemesanan kamar, pembayaran digital, pengelolaan wishlist, sistem ulasan pengguna, QR Code, dan pembuatan bukti transaksi dalam format PDF. Sistem dibangun menggunakan Flutter sebagai frontend, Laravel sebagai backend REST API, dan MySQL sebagai basis data.

## Tujuan Pembelajaran

Melalui pengembangan Sleepio, tim memperoleh pengalaman dalam:

- Membangun aplikasi mobile menggunakan Flutter.
- Mengimplementasikan autentikasi, CRUD, REST API, dan state management.
- Mengintegrasikan Flutter dengan Laravel dan MySQL.
- Memanfaatkan fitur native perangkat Android.
- Mengembangkan kemampuan kerja sama tim, dokumentasi, pengujian, dan presentasi proyek.

## Tentang Sleepio

Sleepio merupakan aplikasi yang membantu pengguna dalam:

- Mencari hotel berdasarkan nama, kota, atau lokasi.
- Melihat detail hotel dan kamar.
- Melakukan pemesanan kamar.
- Menambahkan layanan tambahan (add-on).
- Melakukan pembayaran digital.
- Mengelola wishlist dan riwayat booking.
- Memberikan review setelah menginap.

## Fitur Utama

### Autentikasi dan Profil

Fitur autentikasi dan profil digunakan untuk mengelola identitas pengguna serta menjaga keamanan akses ke dalam aplikasi. Pengguna dapat membuat akun, masuk ke sistem, dan mengelola informasi profil yang dimiliki.

Fitur yang tersedia meliputi:

- Registrasi menggunakan nama, email, dan password.
- Registrasi menggunakan akun Google.
- Login menggunakan email dan password.
- Login menggunakan akun Google.
- Validasi email unik dan password minimal 6 karakter.
- Mengubah nama, email, nomor telepon, password, dan foto profil.
- Foto profil dapat dipilih melalui kamera atau galeri.
- Endpoint yang memerlukan autentikasi diamankan menggunakan Laravel Sanctum.

### Pencarian dan Daftar Hotel

Fitur pencarian hotel membantu pengguna menemukan hotel yang sesuai dengan kebutuhan secara cepat dan efisien. Sistem menyediakan berbagai opsi pencarian dan pengurutan untuk mempermudah proses pemilihan hotel.

Fitur yang tersedia meliputi:

- Menampilkan hotel rekomendasi dan hotel populer.
- Pencarian berdasarkan nama hotel, kota, dan lokasi pengguna.
- Integrasi GPS dan geocoding untuk memperoleh lokasi pengguna.
- Pengurutan berdasarkan popularitas, harga terendah, atau harga tertinggi.
- Menampilkan foto hotel, alamat, harga awal, jumlah review, dan average rating.
- Menambahkan atau menghapus hotel dari wishlist.

### Daftar dan Detail Kamar

Fitur detail kamar menyediakan informasi lengkap mengenai kamar yang tersedia pada setiap hotel. Informasi ini membantu pengguna dalam menentukan pilihan kamar yang sesuai dengan kebutuhan.

Fitur yang tersedia meliputi:

- Menampilkan daftar kamar pada setiap hotel.
- Menampilkan tipe kamar, deskripsi, kapasitas, fasilitas, dan harga per malam.
- Menampilkan foto kamar dalam bentuk carousel.
- Menampilkan average rating kamar.
- Menampilkan daftar review pengguna.
- Menampilkan lokasi hotel melalui peta.

### Pemesanan Kamar

Fitur pemesanan kamar memungkinkan pengguna melakukan reservasi hotel secara langsung melalui aplikasi. Sistem akan memproses data pemesanan dan menghasilkan kode booking secara otomatis.

Fitur yang tersedia meliputi:

- Memilih kamar, tanggal check-in, check-out, dan jumlah tamu.
- Validasi tanggal check-in dan check-out.
- Menghitung jumlah malam secara otomatis.
- Memastikan ketersediaan kamar sebelum booking.
- Menambahkan layanan tambahan (add-on).
- Menampilkan ringkasan biaya secara otomatis.
- Membuat kode booking secara otomatis.
- Status awal booking adalah pending.

### Add-On

Fitur add-on memungkinkan pengguna menambahkan layanan tambahan untuk meningkatkan kenyamanan selama menginap. Layanan tambahan dapat dipilih saat proses pemesanan berlangsung.

Layanan tambahan yang tersedia mencakup:

- Breakfast Package
- Airport Pickup
- Extra Bed
- Late Checkout
- Romantic Decoration
- Laundry Package

Fitur add-on yang tersedia mencakup:

- Dipilih saat proses booking.
- Dapat dihapus sebelum check-in.
- Hanya tersedia untuk booking berstatus pending atau paid.
- Total biaya booking dihitung ulang secara otomatis setelah perubahan add-on.

### Pembayaran

Fitur pembayaran digunakan untuk menyelesaikan transaksi pemesanan secara digital. Setelah pembayaran berhasil dilakukan, sistem akan memperbarui status booking secara otomatis.

Metode pembayaran yang tersedia:

- BCA
- BRI
- BNI
- QRIS

Fitur pembayaran:

- Satu booking hanya memiliki satu data pembayaran.
- Status booking berubah menjadi paid setelah pembayaran berhasil.
- Nomor transaksi dibuat secara otomatis.
- QR Code dibuat secara otomatis.
- PDF receipt dibuat secara otomatis.

PDF receipt berisi:

- Nomor pesanan
- Informasi pengguna
- Informasi hotel
- Informasi kamar
- Tanggal menginap
- Daftar add-on
- Metode pembayaran
- Total pembayaran

### Pembatalan Booking

Fitur pembatalan booking memberikan fleksibilitas kepada pengguna apabila terjadi perubahan rencana perjalanan. Sistem akan memproses pembatalan sesuai ketentuan yang telah ditetapkan.

Ketentuan pembatalan meliputi:

- Status masih pending atau paid.
- Belum melewati tanggal check-in.

Ketika booking dibatalkan:

- Status berubah menjadi cancelled.
- Pembayaran dikembalikan jika sudah dibayar.
- Stok kamar dipulihkan.

### Riwayat Pemesanan

Fitur riwayat pemesanan digunakan untuk menampilkan seluruh data reservasi yang pernah dilakukan oleh pengguna. Informasi ini membantu pengguna dalam memantau dan mengelola aktivitas booking.

Halaman My Booking menampilkan:

- Hotel dan kamar yang dipesan.
- Kode booking.
- Status booking.
- Tanggal check-in dan check-out.
- Jumlah malam.
- Daftar add-on.
- Metode pembayaran.
- Total pembayaran.
- QR Code.
- PDF receipt.
- Tombol pembatalan booking.
- Tombol pengelolaan add-on.
- Tombol review.

### Review

Fitur review memungkinkan pengguna memberikan penilaian dan ulasan terhadap pengalaman menginap yang telah dilakukan. Ulasan yang diberikan dapat menjadi referensi bagi pengguna lain dalam memilih hotel.

Fitur yang tersedia:

- Memberikan rating 1–5.
- Menulis komentar.
- Mengunggah foto review.
- Mengubah review.
- Menghapus review.
- Memberikan like dan unlike.
- Memberikan komentar pada review.

Ketentuan:

- Hanya untuk booking milik sendiri.
- Booking harus berstatus paid atau completed.
- Review hanya dapat dibuat setelah tanggal check-out.
- Setiap booking hanya memiliki satu review aktif.

Format foto yang didukung:

- JPG
- JPEG
- PNG
- WEBP

Ukuran maksimal foto adalah 2 MB.

### Notifikasi

Fitur notifikasi digunakan untuk memberikan informasi terkait aktivitas pengguna dan pemesanan yang dilakukan. Dengan adanya fitur ini, pengguna dapat memperoleh informasi penting secara lebih cepat.

Notifikasi yang tersedia terdiri dari:

- Perubahan status booking.
- Informasi pembayaran.
- Pengingat pemberian review setelah check-out.

## Alur Pengguna

1. Pengguna melakukan registrasi atau login.
2. Pengguna mencari hotel berdasarkan nama, kota, atau lokasi.
3. Pengguna melihat detail hotel dan kamar.
4. Pengguna memilih kamar dan tanggal menginap.
5. Pengguna menambahkan add-on.
6. Pengguna membuat booking.
7. Pengguna melakukan pembayaran.
8. Pengguna memperoleh QR Code dan PDF receipt.
9. Pengguna mengelola booking melalui halaman My Booking.
10. Pengguna membatalkan booking apabila memenuhi syarat.
11. Pengguna memberikan review setelah menginap.

## Fitur Bonus

### Login dengan Google

Sleepio mendukung autentikasi menggunakan akun Google. Google ID Token diverifikasi oleh backend sebelum sistem memberikan token autentikasi kepada pengguna.

### Sistem Notifikasi

Backend telah menyediakan pengelolaan data notifikasi. Fitur pengingat otomatis setelah check-out dapat dikembangkan lebih lanjut menggunakan Firebase Cloud Messaging.

### Fitur Native

Aplikasi memanfaatkan fitur native perangkat Android sebagai berikut:

**Camera dan Gallery**

Digunakan untuk:

- Mengambil foto profil.
- Memilih foto profil.
- Mengambil foto review.
- Memilih foto review.

**GPS dan Location Service**

Digunakan untuk:

- Mendeteksi lokasi pengguna.
- Membantu pencarian hotel berdasarkan lokasi.

Selain itu, aplikasi memanfaatkan penyimpanan lokal perangkat untuk menyimpan sementara foto profil dan file PDF receipt.

## Teknologi yang Digunakan

- **Frontend:** Flutter, Dart
- **Backend:** Laravel 12, PHP 8.2
- **Database:** MySQL
- **API:** REST API
- **Autentikasi:** Laravel Sanctum, Google Sign-In
- **Peta dan Lokasi:** Google Maps, Flutter Map, Geolocator, Geocoding
- **Dokumen:** DomPDF, PDF, Printing
- **Media:** Camera, Image Picker, Image Cropper
- **QR Code:** QR Flutter

## Arsitektur Sistem

Sleepio menggunakan arsitektur client-server.

Flutter berfungsi sebagai frontend yang berkomunikasi dengan backend Laravel melalui REST API berformat JSON.

Backend menangani autentikasi, hotel, kamar, booking, pembayaran, wishlist, review, notifikasi, serta pembuatan QR Code dan PDF receipt. Seluruh data utama disimpan dalam MySQL, sedangkan endpoint yang memerlukan data pribadi diamankan menggunakan Laravel Sanctum.

Struktur frontend dipisahkan ke dalam folder:

```
pages
widgets
models
client
services
utils
theme
```

Struktur backend dipisahkan ke dalam folder:

```
controllers
models
services
routes
migrations
tests
```

Pendekatan ini membuat kode lebih modular, mudah dipelihara, dan mudah dikembangkan.

## Persyaratan Non-Fungsional

- Antarmuka mengikuti desain Figma.
- Tampilan responsif untuk perangkat Android.
- Struktur kode modular dan mudah dipelihara.
- Form memiliki validasi input yang sesuai.
- Proses asynchronous memiliki loading state dan error handling.
- Komunikasi frontend dan backend menggunakan REST API.
- Endpoint privat dilindungi menggunakan token autentikasi.
- Proses penting menggunakan transaksi database untuk menjaga konsistensi data.

## ERD APLIKASI SLEEPIO
![ERD Sleepio](ERD_SLEEPIO.png)

## LINK FIGMA

https://www.figma.com/design/dfPvqu6ldWE4oDwal6pjSb/PBP-Hotel-Kel-8?node-id=0-1&t=u2pV3Nmms4eAOcAv-1

## PEMBAGIAN TUGAS DAN TANGGUNG JAWAB

| No | Nama | NPM | Tanggung Jawab Fungsional |
|----|------|-----|---------------------------|
| 1 | Kinaya Situru'Palilu | 230712402 | Booking Kamar dan Fitur Native (Flutter dan Laravel) |
| 2 | Rachel Patricia Susanto | 230712411 | Autentikasi & Profil dan PDF & QR Code (Flutter dan Laravel) |
| 3 | Louisa Toguan Simanjuntak | 230712697 | Detail Kamar dan Fasilitas Kamar (Flutter dan Laravel) |
| 4 | Beatrix Regina Gracia Coloay | 230712665 | Pencarian & Daftar Hotel dan Sistem Review (Flutter dan Laravel) |

## Detail Tanggung Jawab per Fungsional

### 1. Kinaya Situru' Palilu — Booking Kamar dan Fitur Native

- Alur pemesanan kamar: pemilihan tanggal check-in/check-out, jumlah tamu, validasi tanggal, dan perhitungan otomatis jumlah malam.
- Pengelolaan add-on saat booking (Breakfast Package, Airport Pickup, Extra Bed, Late Checkout, Romantic Decoration, Laundry Package).
- Pembatalan booking beserta pengembalian pembayaran dan pemulihan stok kamar.
- Edti Add-on
- Integrasi fitur native perangkat Android (kamera dan galeri pada profil serta review, GPS/location service).
- Backend: BookingController, model Booking, BookingAddon, Addon.

### 2. Rachel Patricia Susanto — Autentikasi & Profil, PDF & QR Code

- Registrasi dan login (email/password serta Google Sign-In), validasi email unik dan password.
- Pengelolaan profil pengguna: ubah nama, email, nomor telepon, password, dan foto profil.
- Pembuatan PDF receipt otomatis (nomor pesanan, info pengguna, hotel, kamar, tanggal menginap, add-on, metode pembayaran, total).
- Pembuatan QR Code otomatis untuk setiap booking yang sudah dibayar.
- Backend: AuthController, ReceiptPdfService, model User.

### 3. Louisa Toguan Simanjuntak — Detail Kamar dan Fasilitas Kamar

- `hotel_detail_page.dart` — halaman detail hotel (carousel foto, info hotel, common facilities, deskripsi, daftar kamar tersedia, lokasi peta, review, rekomendasi hotel).
- `room_detail_page.dart` — halaman detail kamar (carousel foto kamar, deskripsi, grid fasilitas, harga per malam, kapasitas, tombol Book Now).
- `all_facilities_page.dart` — halaman daftar lengkap fasilitas hotel dalam bentuk accordion per kategori.
- `reviews_page.dart` — halaman daftar review dengan filter Latest, Most Popular, dan Picture, beserta rating summary dan distribusi bintang.
- `review_detail_page.dart` — halaman detail satu review (photo gallery, like, comment, reply).
- HotelController — endpoint detail hotel beserta kamar dan review terkait.
- ReviewController — endpoint CRUD review beserta filter sort (latest/popular/picture) dan distribusi rating.
- Model Facility, RoomFacility, Review, ReviewImage, ReviewComment, ReviewLike.

### 4. Beatrix Regina Gracia Coloay — Pencarian & Daftar Hotel, Sistem Review

- Halaman beranda: Mengembangkan halaman beranda yang menampilkan daftar hotel rekomendasi dan hotel populer.
- Pencarian hotel: Mengimplementasikan fitur pencarian hotel berdasarkan nama hotel, kota, dan lokasi pengguna
- Pengurutan daftar hotel (popularitas, harga terendah, harga tertinggi).
- Pengelolaan wishlist (tambah/hapus hotel dari wishlist).
- Halaman penulisan dan pengelolaan review pengguna dari sisi Flutter (form input rating, komentar, dan unggah foto review).

