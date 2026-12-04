# BOARDz initial administrator and demonstration accounts

Run `supabase/schema.sql`, `supabase/rls.sql`, `supabase/seed.sql`, and `supabase/storage_setup.sql` in that order for a fresh project.

## Administrator

- **Email:** `admin@boardz.ph`
- **Password:** `BzAdmin!F7Eg7At-y-J9W59!sYbQ`
- **Role:** `admin`
- **Verification:** `Verified`
- **Active:** `true`

Change the initial password before public launch. The password is stored in PostgreSQL as a PHP `password_hash()` value, not plaintext.

## Demonstration host accounts

Both sample hosts are synthetic course-demo profiles. They are not real people and are not evidence of actual government-ID verification. Their seeded listings are assigned to these host user IDs so the listings appear in each host's My Listings dashboard.

| Name | Email | Password | Seeded listings |
|---|---|---|---:|
| Demo Host - Maria Santos | `demo.host.maria@boardz.ph` | `DemoHost!2026` | 2 |
| Demo Host - Juan Dela Cruz | `demo.host.juan@boardz.ph` | `DemoHost!2026` | 2 |

## Demonstration renter accounts

| Name | Email | Password |
|---|---|---|
| Demo Renter - Ana Reyes | `demo.renter.ana@boardz.ph` | `DemoRenter!2026` |
| Demo Renter - Marco Garcia | `demo.renter.marco@boardz.ph` | `DemoRenter!2026` |

These seeded accounts are email-verified and ID-verified in the demo database to allow end-to-end classroom testing. They do not have real identity documents. Do not use these synthetic accounts to represent real members in a public production marketplace. Remove them or replace them with actual user registrations before launch.

## Sample listings

`seed.sql` inserts four example properties in Davao City and connects them to the two demo host accounts. Sample photos are remote illustrative Unsplash images; they are not photos uploaded by the fictional demo hosts and do not represent confirmed available rental properties. Real hosts should upload their own photos through the BOARDz host form.
