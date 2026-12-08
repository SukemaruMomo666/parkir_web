# NusaPark Control Center — Arsitektur Aplikasi Desktop (Phase 11)

## Ringkasan Sistem
**NusaPark Control Center** adalah aplikasi desktop khusus Super Admin, Admin/Technical Admin, dan Vendor Operator/Owner yang dibangun di direktori terpisah [`desktop/`](file:///c:/laragon/www/parkir_web/desktop/package.json) tanpa mencampur kode frontend dengan codebase web Laravel.

- **Runtime Container**: Tauri 2 (`src-tauri/`) dengan Rust backend minimal untuk integrasi OS Keyring.
- **UI & State**: React 19 + TypeScript (strict) + Vite 6 + Tailwind CSS v4.
- **Komunikasi Backend**: Centralized `apiClient` ke Laravel REST API V1 (`/api/v1/*`) dengan HTTP Polling (default `15 detik`, dapat dikonfigurasi).

## Struktur Modular
```text
desktop/
  src/
    components/       # ConfirmModal, EmptyState, ErrorBanner, MetricCard, PermissionGuard, StatusBadge
    hooks/            # usePolling.ts
    layouts/          # DesktopLayout.tsx (sidebar NOC + telemetry bar)
    pages/            # LoginPage + 10 halaman Control Center
    services/         # apiClient + Auth/Dashboard/Device/Gate/Anpr/Network/Integration/Event services
    stores/           # AuthContext.tsx, SettingsContext.tsx
    types/            # Domain & adapter TypeScript contracts
    utils/            # secureTokenStorage, permissions, apiTelemetry, formatters
    __tests__/        # Vitest + RTL controlCenter.test.tsx
  src-tauri/
    src/              # lib.rs, main.rs, secure_storage.rs (OS keyring)
    capabilities/     # default.json (least-privilege Tauri 2 capabilities)
    icons/            # 32x32.png, 128x128.png, icon.png, icon.ico
```

## Prinsip Desain NOC
- Tidak ada angka operasional dummy; bila API belum merespons atau kosong, halaman menampilkan `EmptyState` atau `ErrorBanner`.
- Seluruh kontrol gerbang melewati backend Gate Command Engine (`POST /api/v1/gates/{id}/commands`) — tidak pernah mengakses servo/hardware langsung dari desktop.
