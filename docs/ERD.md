# BOARDz entity relationship diagram

```mermaid
erDiagram
  USERS ||--o{ LISTINGS : hosts
  USERS ||--o| ID_VERIFICATIONS : submits
  LISTINGS ||--o{ LISTING_PHOTOS : has
  LISTINGS ||--o{ LISTING_AMENITIES : has
  AMENITIES ||--o{ LISTING_AMENITIES : describes
  USERS ||--o{ RESERVATIONS : rents_or_hosts
  LISTINGS ||--o{ RESERVATIONS : receives
  RESERVATIONS ||--o{ RESERVATION_STATUS_LOG : audited_by_trigger
  RESERVATIONS ||--o{ PAYMENTS : paid_by
  RESERVATIONS ||--o| RECEIPTS : produces
  PAYMENTS ||--o{ RECEIPTS : proves
  RESERVATIONS ||--o| REVIEWS : reviewed_after_stay
  LISTINGS ||--o{ REVIEWS : receives
  USERS ||--o{ REVIEWS : writes
  USERS ||--o{ FAVORITES : saves
  LISTINGS ||--o{ FAVORITES : saved_as
  LISTINGS ||--o{ MESSAGE_THREADS : contextualizes
  MESSAGE_THREADS ||--o{ MESSAGES : contains
  USERS ||--o{ MESSAGE_THREADS : participates_in
  USERS ||--o{ MESSAGES : sends_or_receives
  RESERVATIONS ||--o{ SERVICE_REQUESTS : service_for
  USERS ||--o{ PHP_SESSIONS : session_owner
```

`message_threads` represents a listing conversation (renter–host before or after booking) or a support conversation (member–administrator). `messages` stores individual messages in a thread. Admin inbox access is limited to support threads in which the admin is a participant.

`sequences`, `login_attempts`, and `php_sessions` are operational/authentication tables. Every application table is protected by RLS with no `anon` or `authenticated` policies. The server's PHP database role performs all reads and writes after endpoint RBAC and ownership checks.



## Registration flow without email OTP

The current registration endpoint inserts a user and ID-verification record after validating the submitted details and uploading both required identity images. There is no `registration_otps` table in the fresh schema.
