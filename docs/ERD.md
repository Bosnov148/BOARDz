# BOARDz entity relationship diagram

```mermaid
erDiagram
  USERS ||--o{ LISTINGS : hosts
  USERS ||--o| ID_VERIFICATIONS : submits
  LISTINGS ||--o{ LISTING_PHOTOS : has
  LISTINGS ||--o{ LISTING_AMENITIES : has
  AMENITIES ||--o{ LISTING_AMENITIES : describes
  USERS ||--o{ RESERVATIONS : rents
  LISTINGS ||--o{ RESERVATIONS : receives
  RESERVATIONS ||--o{ RESERVATION_STATUS_LOG : records
  RESERVATIONS ||--o{ PAYMENTS : paid_by
  RESERVATIONS ||--o| RECEIPTS : produces
  PAYMENTS ||--o{ RECEIPTS : proves
  RESERVATIONS ||--o| REVIEWS : reviewed_after_stay
  LISTINGS ||--o{ REVIEWS : receives
  USERS ||--o{ REVIEWS : writes
  USERS ||--o{ FAVORITES : saves
  LISTINGS ||--o{ FAVORITES : saved_as
  LISTINGS ||--o{ MESSAGES : conversation_context
  USERS ||--o{ MESSAGES : sends
  RESERVATIONS ||--o{ SERVICE_REQUESTS : service_for
  USERS ||--o{ PHP_SESSIONS : session_owner
```

`sequences`, `login_attempts`, and `php_sessions` are operational/authentication tables. Every application table is protected by RLS with no `anon` or `authenticated` policies. The server's PHP database role performs all reads and writes after endpoint RBAC and ownership checks.
