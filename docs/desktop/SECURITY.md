# Keamanan NusaPark Control Center (Phase 11)

## Kontrol Keamanan Aplikasi Desktop
1. **Tauri 2 Security & Least-Privilege Capabilities**:
   - [`desktop/src-tauri/tauri.conf.json`](file:///c:/laragon/www/parkir_web/desktop/src-tauri/tauri.conf.json) mengaktifkan `withGlobalTauri: false` dan Content Security Policy (CSP) ketat.
   - [`desktop/src-tauri/capabilities/default.json`](file:///c:/laragon/www/parkir_web/desktop/src-tauri/capabilities/default.json) membatasi izin hanya `core:default` dan `core:window:allow-set-title`; **tidak menggunakan `tauri-plugin-shell`** atau eksekusi command OS bebas.
2. **Penyimpanan Token Aman (Tanpa Plaintext)**:
   - Pada runtime native Tauri 2, Bearer token disimpan di OS Keyring melalui [`desktop/src-tauri/src/secure_storage.rs`](file:///c:/laragon/www/parkir_web/desktop/src-tauri/src/secure_storage.rs) (`keyring` crate).
   - Pada mode browser/test, token hanya disimpan di memori proses volatil (`secureTokenStorage.ts`), tidak pernah ke `localStorage`, `sessionStorage`, atau file konfigurasi.
3. **Otorisasi Role & Permission Backend**:
   - Akun `Driver` ditolak pada saat login desktop (`isControlCenterEligible`).
   - Setiap request dilindungi token Bearer Laravel (`auth.api`), tenant middleware, serta `PermissionGuard` pada aksi sensitif (`open_gate`, review ANPR, konfigurasi integrasi).
   - Pada error HTTP `401`, interceptor `apiClient` langsung menghapus token dan mengembalikan pengguna ke halaman login.
4. **Kredensial Integrasi & API Monitor**:
   - Kredensial legacy integration bersifat write-only dan di-hash di backend (`credential_hash`); tidak pernah dikembalikan di response JSON.
   - URL query parameter & payload API Monitor menyensor kunci sensitif (`token`, `password`, `secret`, `authorization`, `api_key`) menjadi `[REDACTED]`.
5. **Keamanan Remote Support**:
   - Fitur diagnosa tidak membuka remote desktop atau remote shell; tindakan manual dan catatan teknisi wajib otorisasi permission & tercatat di `audit_logs`.
