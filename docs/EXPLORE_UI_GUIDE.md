# BOARDz Interactive Explore UI

This guide describes the interactive Explore refresh added to `public/assets/js/app.js` and `public/assets/css/elegant.css`.

## User-facing controls

The Explore page now provides:

- Search by listing name, street, description, or Davao landmark/barangay text.
- Category chips for the existing property types.
- Barangay/location selection.
- Minimum and maximum monthly rent using both numeric inputs and a dual range slider. The numeric values and slider positions stay synchronized.
- Property type, guest capacity, check-in/check-out dates, amenities, minimum guest rating, and verified-host filters.
- Date-aware availability filtering. Both dates are required; check-out must be later than check-in. The API excludes listings with active reservations overlapping the requested date range.
- Sorting by Recommended, Price low-to-high, Price high-to-low, Top rated, and Newest.
- Result count, current result range, pagination, removable active-filter chips, and Clear all.

## Quick picks

The page includes one-click presets:

- **Under ₱5,000** sets the maximum monthly rent to ₱5,000.
- **Verified hosts** filters to listings owned by ID-verified hosts.
- **Student-friendly** searches for `USEP` and caps the monthly budget at ₱8,000.
- **Family stays** sets the guest capacity filter to at least two guests.

Quick picks update the Explore query string and retain other filter settings where appropriate. Users can remove individual active-filter chips or clear every filter.

## Mobile and desktop behavior

- At desktop widths, filters appear in a sticky sidebar beside the results.
- At mobile widths (760 px and below), the filter sidebar becomes a bottom sheet with a dimmed backdrop, close button, scrollable filter content, and a persistent footer containing Clear all and Show places actions.
- The mobile sheet closes with its close button, backdrop, or Escape key. Background scrolling is locked while the sheet is open.
- Category chips and quick picks scroll horizontally on narrow screens.
- Result cards, sorting controls, pagination, and the comparison dock adapt to narrow widths.

## Compare places

Explore result cards have a **Compare** control. Users can select up to three listings and open a side-by-side comparison showing monthly rent, property type, location, bedrooms, bathrooms, guest capacity, rating, host verification, and current availability status.

The comparison selection is client-side and temporary. It is not saved to the user's account or database, and it resets when the page is reloaded. This is a convenience feature, not a reservation or availability lock.

## API integration

The frontend uses the existing `GET /api/listings` endpoint; no database schema change is required for this UI update. The endpoint already accepts the following query parameters:

`q`, `type`, `barangay`, `min_price`, `max_price`, `rating`, `verified_host`, `amenities`, `guests`, `check_in`, `check_out`, `sort`, `page`, and `limit`.

The PHP API constructs the filtering conditions using PDO prepared statements. Only the sort column/order fragments are selected from fixed server-defined options. Date-overlap filtering uses active reservation statuses (`Confirmed`, `Reserved`, and `On Hold`).

## Files changed

- `public/assets/js/app.js` — Explore rendering, filter state, query-string navigation, active chips, quick picks, range synchronization, comparison selection/modal, mobile sheet interactions.
- `public/assets/css/elegant.css` — desktop sticky sidebar, responsive mobile bottom sheet, active chips, range controls, quick picks, result toolbar, comparison dock/modal, focus/hover states.

The API, database schema, seed data, and environment variables are unchanged by this Explore UI refresh.

## Verification performed

The following checks were run in the build workspace:

- `npm run check:js` — passed.
- `npm run check:php` — passed.
- `bash -n tests/smoke.sh` — passed.
- Browser smoke test using a local mock API at 360 px, 768 px, and 1280 px — no horizontal overflow.
- Mobile filter sheet opened and displayed a scrollable filter panel with backdrop.
- Numeric price inputs and range sliders synchronized.
- Selecting listings updated the comparison dock; the comparison modal displayed the selected listings.
- No browser JavaScript errors were reported during the mock-data interaction test.

These are local UI checks using a mock API response. They do not prove that the live Supabase database or deployed Vercel site is working. After deployment, test the filters against your actual published listings and verify date availability with real reservation records.
