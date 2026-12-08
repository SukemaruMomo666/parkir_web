# Panduan Setup & Menjalankan NusaPark Control Center (Phase 11)

## Prasyarat Lingkungan
1. **Node.js `20 LTS` / `24.x`** dan **npm** (diverifikasi di host: `Node v24.13.0`, `npm 11.6.2`).
2. **Backend Laravel 13 NusaPark** berjalan (mis. `php artisan serve --port=8000`).
3. **Untuk Mode Native Tauri 2 (Desktop Window + OS Keyring)**:
   - **Rust & Cargo** (`rustup` stable toolchain — catatan: saat verifikasi lokal, `rustc`/`cargo` belum terpasang di host Windows ini).
   - **Windows**: WebView2 Runtime & MSVC C++ Build Tools.

## Menjalankan Frontend Development Server
```bash
cd desktop
npm install
npm run dev
```
Aplikasi dev server berjalan di `http://127.0.0.1:1420`.

## Menjalankan Mode Native Desktop Tauri 2 (Setelah Rust Terpasang)
```bash
cd desktop
npm run tauri dev
```

## Menguji Koneksi Backend Lokal
Pada halaman **Settings** atau **Login**:
- Pilih Environment **Development** dengan Backend API URL default `http://127.0.0.1:8000/api/v1`.
- Pastikan `CORS_ALLOWED_ORIGINS` di `.env` backend mengizinkan `http://localhost:1420` dan `tauri://localhost` (sudah menjadi default di [`config/cors.php`](file:///c:/laragon/www/parkir_web/config/cors.php)).
