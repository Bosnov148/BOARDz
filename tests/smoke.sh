#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:-${BOARDZ_BASE_URL:-}}"
if [[ -z "$BASE_URL" ]]; then
  echo "Usage: tests/smoke.sh https://your-boardz-domain.vercel.app" >&2
  exit 2
fi
BASE_URL="${BASE_URL%/}"

for page in / /explore.html /listing.html /checkout.html /trips.html /saved.html /messages.html /host.html /admin.html /auth.html /receipt.html /privacy.html /terms.html /rental-guidelines.html; do
  code="$(curl -sS -o /dev/null -w '%{http_code}' "$BASE_URL$page")"
  if [[ "$code" != "200" ]]; then
    echo "FAIL $page returned HTTP $code" >&2
    exit 1
  fi
  echo "PASS $page (HTTP $code)"
done

health="$(curl -fsS "$BASE_URL/api/health")"
if ! grep -q '"ok":true' <<<"$health"; then
  echo "FAIL /api/health did not report ok=true" >&2
  echo "$health" >&2
  exit 1
fi
if ! grep -q '"schema_ready":true' <<<"$health"; then
  echo "FAIL /api/health reports schema_ready=false" >&2
  echo "$health" >&2
  exit 1
fi
if ! grep -q '"pdo_pgsql":true' <<<"$health" || ! grep -q '"curl":true' <<<"$health" || ! grep -q '"curl_multi":true' <<<"$health"; then
  echo "FAIL deployed runtime is missing a required PHP extension" >&2
  echo "$health" >&2
  exit 1
fi
echo "PASS /api/health ($health)"

headers="$(mktemp)"
cookies="$(mktemp)"
trap 'rm -f "$headers" "$cookies"' EXIT
csrf="$(curl -fsS -D "$headers" -c "$cookies" "$BASE_URL/api/auth/csrf")"
if ! grep -qi 'Set-Cookie: BOARDZSESSID=' "$headers" || ! grep -qi 'Secure' "$headers" || ! grep -qi 'HttpOnly' "$headers" || ! grep -qi 'SameSite=Lax' "$headers"; then
  echo "FAIL session cookie flags are missing" >&2
  cat "$headers" >&2
  exit 1
fi
if ! grep -Eq '"csrf":"[a-f0-9]{64}"' <<<"$csrf"; then
  echo "FAIL CSRF endpoint did not return a 64-character token" >&2
  echo "$csrf" >&2
  exit 1
fi
echo "PASS database-backed session cookie flags and CSRF token"
echo "Smoke tests passed. Complete Admin → Stack Check and Admin → Double-book test for transaction and Storage proof."
