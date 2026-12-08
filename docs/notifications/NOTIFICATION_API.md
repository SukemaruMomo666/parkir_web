# NusaPark Notification & Event Center API V1 (Phase 10)

All endpoints below require `auth.api` (`Authorization: Bearer <token>` or valid authenticated session) and return standard JSON envelopes.

## Notification Inbox Endpoints
| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/notifications` | Authenticated user | Paginated scoped notifications with `category`, `priority`, `is_read`, `date_from`, `date_to`, `q` filters and `meta.refresh_mode = polling` |
| `GET` | `/api/v1/notifications/unread-count` | Authenticated user | Unread count for actor's active scope + polling interval metadata |
| `PATCH` | `/api/v1/notifications/{id}/read` | Notification owner | Marks single notification read (`403` on cross-user/cross-tenant access) |
| `POST` | `/api/v1/notifications/read-all` | Authenticated user | Marks all unread notifications in actor scope as read |

## Preference Endpoints
| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/notifications/preferences` | Authenticated user | Lists notification channel preferences for all categories |
| `PUT` | `/api/v1/notifications/preferences` | Authenticated user | Updates category channels (`security` opt-out rejected with `422`) |

## Event Center Endpoint
| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/events` | Super Admin only (`403` for Driver/Vendor) | Inspect recorded `system_events` filterable by `event_type`, `category`, `priority`, `processing_status`, `vendor_id`, `location_id` |
