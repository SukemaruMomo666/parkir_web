# Desktop Application Release Guide (Tauri 2 / React / TypeScript)

## Current Status: **BLOCKED**
An audit of `c:\laragon\www\parkir_web` confirms that **no Tauri 2 / React / TypeScript desktop repository or source directory exists** in this workspace. Only the Laravel 13 backend/web repository and `firmware/` directory are present.

## Prerequisites When Desktop Source Is Supplied
Once the Tauri 2 workspace is added or linked:
1. Point `API_BASE_URL` in Tauri frontend environment config to `https://<production-domain>/api/v1`.
2. Add the desktop custom origin (`tauri://localhost`, `http://tauri.localhost`) to `CORS_ALLOWED_ORIGINS` in `.env` (consumed by `config/cors.php`) only if WebView requests trigger browser CORS preflight.
3. Build release installers (`npm run tauri build`) with valid Windows Authenticode / macOS notarization certificates and test live auth + polling against `/api/v1/notifications` and `/api/v1/parking-sessions/*`.
