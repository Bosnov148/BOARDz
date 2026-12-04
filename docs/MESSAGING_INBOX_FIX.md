# BOARDz messaging inbox fix

## Problem observed

The renter's CSRF/session request returned HTTP 200, but the `GET /api/messages` inbox request returned HTTP 500.

## Cause addressed

The inbox SQL previously bound PHP boolean values (`$isAdmin` and `!$isAdmin`) to PostgreSQL boolean comparisons in a native PDO prepared statement. With PDO native prepares, a PHP `false` value can be serialized as an empty string, which PostgreSQL cannot parse as a boolean. This could make the inbox query fail for renter/host accounts.

## Change

`api/index.php` now builds one of two fixed, developer-authored SQL filters:

- Admin: support threads in which the Admin is a participant.
- Renter/host: threads in which the current user is a participant.

All user-specific values remain PDO parameters. No user input is interpolated into SQL. The change removes boolean parameters from the WHERE clause.

## Deploy

1. Replace `api/index.php` in the existing GitHub working copy with the supplied updated file.
2. Run `php -l api/index.php` if PHP is installed locally.
3. Run `git add api/index.php docs/MESSAGING_INBOX_FIX.md`.
4. Commit and push to `main`.
5. Wait for Vercel Production deployment to show Ready.
6. Log in as a verified renter and open Messages. The inbox request should return HTTP 200.
7. Test creating a listing conversation and sending a message. Creating a thread should return 201; sending a message should return 201.

If the request still returns HTTP 500, inspect the matching Vercel Runtime Log entry for `/api/messages`; the response shown in Chrome is a generic error wrapper and does not reveal the underlying SQL exception.
