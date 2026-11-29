# USUComm — Laravel starter

UI awal memakai arah desain Figma **Sage & Ivory**: background ivory `#F7F8F3`, sage green `#52796F`, surface `#E6EBDD`, Plus Jakarta Sans, card rounded, dan layout responsif.

## Sudah ada
- Register, login, logout (Laravel session/auth).
- Dashboard dan navigasi.
- Halaman Random Match (simulasi UI).
- Halaman Teman, Pesan, Profil, dan Pengaturan.
- Database users: nama, email, NIM, fakultas, prodi, tahun masuk.

## Belum aktif
Verifikasi email/NIM USU, chat real-time, friend request, video/voice call WebRTC, admin dashboard, upload/edit profil, dan matching antar pengguna. Tombol Random Match saat ini hanya demo UI, bukan pencarian partner sungguhan.

## Menjalankan di Windows + XAMPP
1. Extract folder ini.
2. Pastikan PHP 8.2+, Composer, dan Node.js tersedia. Start MySQL di XAMPP.
3. Buat database `usucomm` di phpMyAdmin.
4. Buka terminal di folder project, jalankan:
   ```bash
   composer install
   copy .env.example .env
   php artisan key:generate
   php artisan migrate
   php artisan serve
   ```
5. Buka `http://127.0.0.1:8000`.

Pastikan `.env` memakai `DB_DATABASE=usucomm`, `DB_USERNAME=root`, dan password MySQL sesuai konfigurasi XAMPP. Untuk sekarang register menerima email apa pun; validasi domain email resmi USU belum dipasang.
