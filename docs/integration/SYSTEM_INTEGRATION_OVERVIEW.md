# System Integration Overview (Phase 13)

## Workspace Audit & Ecosystem Boundary
An inspection of `c:\laragon\www\parkir_web` confirms the present repository hosts:
1. **Website Portal & REST Backend**: Laravel 13.17 (`PHP 8.4.13`), Blade Templates, Tailwind CSS v4, Vite 8.
2. **Database Schema & Migrations**: Unified multi-tenant SQLite (dev/test) & MySQL (staging/production) schema across migrations `000001` through `000015`.
3. **IoT Edge Firmware**: Reference ESP32-S3 OV5640 / SG90 / ST7789 / magnetic sensor firmware in `firmware/`.
4. **External Integrations (Adapter Architecture)**: Payment gateway adapter (`SandboxPaymentGatewayAdapter`), HMAC signed webhook verification, OpenStreetMap Nominatim/Leaflet client integration, ANPR processing service.

**Ecosystem Gaps Outside This Repository**:
- **Desktop Application (Tauri 2 / React / TypeScript)**: Source directory NOT present in `c:\laragon\www\parkir_web` -> marked **BLOCKED**.
- **Mobile Application (Flutter)**: Source directory NOT present in `c:\laragon\www\parkir_web` -> marked **BLOCKED**.
- **Physical IoT Hardware & Live Production Server**: Not physically attached to this sandbox -> hardware field execution and live MySQL/Hostinger cutover marked **NOT TESTED**.

## End-to-End Integration Data Flow
- All portals (`/`, `/search`, `/reservations`, `/notifications`, `/vendor/*`, `/admin/*`) and REST API V1 endpoints (`/api/v1/*`) read and write to the same canonical relational tables (`vendors`, `locations`, `parking_areas`, `parking_slots`, `parking_gates`, `parking_rates`, `parking_sessions`, `reservations`, `payments`, `transactions`, `iot_devices`, `gate_commands`, `anpr_captures`, `system_events`, `notifications`, `audit_logs`).
- Real-time availability, gate checks, payment verification, and notification badges synchronize cleanly via HTTP REST + 15-second HTTP polling.
