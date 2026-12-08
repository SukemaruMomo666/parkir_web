# NusaPark Control Center Desktop Release Guide (Tauri 2)

## 1. Artefak Konfigurasi Release yang Disiapkan
- Config Tauri khusus production: [`desktop/src-tauri/tauri.prod.conf.json`](file:///c:/laragon/www/parkir_web/desktop/src-tauri/tauri.prod.conf.json) dengan Content Security Policy ketat (`connect-src 'self' https://* wss://*`, tanpa `http://localhost` atau `http://127.0.0.1`).
- Template environment produksi: [`desktop/.env.production.example`](file:///c:/laragon/www/parkir_web/desktop/.env.production.example) dengan `VITE_DEFAULT_ENV=production`.
- Tidak ada API secret atau token hardcoded di frontend bundle; token autentikasi disimpan di OS-backed `secureTokenStorage`.
- Kontrol gerbang manual selalu melewati `POST /api/v1/gates/{id}/commands` dengan alasan wajib & konfirmasi keselamatan.

## 2. Prasyarat Build Windows Installer (`.msi` / `.exe` NSIS)
- Node.js `v20+` LTS
- **Rust Toolchain (`rustup` / `cargo`)** + **MSVC Build Tools** + **Microsoft Edge WebView2** *(pada host audit saat ini `cargo` berstatus `NOT FOUND`, sehingga build binary native belum dapat dijalankan di mesin ini)*.

## 3. Langkah Build Production
```powershell
cd desktop
copy .env.production.example .env.production
# Edit VITE_API_BASE_URL_PROD=https://api.<domain-anda>/api/v1
npm ci
npm run test
npx tauri build --config src-tauri/tauri.prod.conf.json
```
Installer dihasilkan pada `desktop/src-tauri/target/release/bundle/nsis/` dan `/msi/` untuk diuji pada komputer operator terpisah sebelum distribusi (penandatanganan code-signing Authenticode disarankan agar tidak memicu peringatan Windows SmartScreen).
