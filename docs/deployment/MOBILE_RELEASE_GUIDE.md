# Mobile Application Release Guide (Flutter)

## Current Status: **BLOCKED**
An audit of `c:\laragon\www\parkir_web` confirms that **no Flutter mobile repository or source code exists** in this workspace. Mobile builds and APK/AAB/IPA releases cannot be built or tested from this workspace alone.

## Integration Checklist When Flutter Repo Is Linked
1. Configure Flutter API base URL to HTTPS `https://<production-domain>/api/v1` and enable certificate pinning if required by enterprise policy.
2. Integrate REST endpoints:
   - Auth & Token issuance (`/api/v1/auth/*` + Bearer tokens)
   - Discovery & Availability polling (`/api/v1/parking/locations`, `/api/v1/parking/locations/{id}/availability`)
   - Reservations & QR check-in tickets (`/api/v1/reservations/*`)
   - Payments & Notification Polling (`/api/v1/payments`, `/api/v1/notifications*`)
3. Run `flutter build appbundle --release` and `flutter build ipa --release` on a dedicated CI runner with keystore/signing credentials.
