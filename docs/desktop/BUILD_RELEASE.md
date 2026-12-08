# Panduan Build & Rilis Installer NusaPark Control Center (Phase 11)

## Status Verifikasi Build di Host Saat Ini
- **TypeScript (`npx tsc -b` / `tsc --noEmit`) & Vite Production Bundle (`npm run build`)**: Siap diverifikasi dengan Node.js `v24.13.0` + npm `11.6.2`.
- **Native Rust / Tauri 2 Installer (`npm run tauri build`)**: **NOT TESTED / BLOCKED di host ini** karena toolchain `rustc` dan `cargo` belum terpasang di Windows ini.

## Langkah Membangun Installer Target OS (Windows / macOS / Linux)
1. **Pasang Prasyarat Sistem Target**:
   - Pasang Rust via `winget install Rustlang.Rustup` (Windows) atau `curl --proto '=https' --tlsv1.2 -sSf https://sh.rustup.rs | sh` (macOS/Linux).
   - Windows: pastikan Visual Studio C++ Build Tools & Microsoft Edge WebView2 terpasang.
   - Linux (Ubuntu/Debian): `sudo apt install libwebkit2gtk-4.1-dev build-essential curl wget file libxdo-dev libssl-dev libayatana-appindicator3-dev librsvg2-dev`.
2. **Konfigurasi Environment Production**:
   - Atur `VITE_API_BASE_URL_PROD=https://<domain-api-produksi>/api/v1` dan `VITE_DEFAULT_ENV=production` saat build rilis.
3. **Verifikasi Frontend & Test Sebelum Bundling**:
   ```bash
   cd desktop
   npm test
   npm run build
   ```
4. **Kompilasi Installer Native Tauri 2**:
   ```bash
   cd desktop
   npm run tauri build
   ```
   Output installer akan dihasilkan pada:
   - Windows: `desktop/src-tauri/target/release/bundle/msi/` dan `.../nsis/`
   - macOS: `desktop/src-tauri/target/release/bundle/dmg/`
   - Linux: `desktop/src-tauri/target/release/bundle/deb/` dan `.../appimage/`
5. **Code Signing (Produksi)**:
   - Tandatangani binary `.exe`/`.msi` dengan Windows Authenticode certificate dan `.dmg`/`.app` dengan Apple Developer ID + notarization sebelum distribusi ke tim operasional.
