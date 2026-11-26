# Connections, APIs & Functionality Audit Report

**Date:** 2026-11-12  
**Scope:** `alarm.pozarnipoplach.cz` and `admin.pozarnipoplach.cz` (syntax, Pest test suites, routes/controllers, `.env` configs, cross-project DB integration, and live local Apache/MySQL HTTP checks)

**Summary:** While all `alarm.pozarnipoplach.cz` endpoints work on their own and all unit/feature tests pass, **all API endpoints currently routed in `admin.pozarnipoplach.cz` remain broken or legacy leftovers**, and two **cross-project integration bugs** remain open (`activated_by_user_id` dropped by `alarm` during authorization, and `calendar_show` ignored by `alarm`). The local `ADMIN_URL` mismatch and stale `version.php` entry have been fixed.

---

## 1. Test Suites, Syntax & Environment Summary

| Check | `alarm.pozarnipoplach.cz` | `admin.pozarnipoplach.cz` |
|---|---|---|
| PHP syntax (`php -l`, excl. `vendor/`, `cache/`) | **0 errors** | **0 errors** |
| Pest suite (`.\vendor\bin\pest`) | **95 passed** (301 assertions, 1.71s) | **252 passed** (1017 assertions, 4.02s) |
| Production `.env` URL parity | `ADMIN_URL = https://admin.pozarnipoplach.cz`<br>`ABSOLUTE_URL = https://alarm.pozarnipoplach.cz` | `ABSOLUTE_URL = https://admin.pozarnipoplach.cz` |
| Local `.env.localhost` URL parity | `ADMIN_URL = http://adminpp.localhost` ✅<br>`ABSOLUTE_URL = http://alarm.localhost` | `ABSOLUTE_URL = http://adminpp.localhost` |
| Local MySQL (`pozarnipoplachcz`) | Connected, schema present | Connected, schema present |

---

## 2. Issues Found in `admin.pozarnipoplach.cz`

### 2.1 Broken / Unrouted API Endpoints
- **`GET /api/alarm`** (`include/routes.php` lines 246–248): includes `./view/api/get-alarm.php`, which **does not exist**. A live request to `http://adminpp.localhost/api/alarm` returns HTTP `200` with:
  - `Warning: include(./view/api/get-alarm.php): Failed to open stream: No such file or directory` (`include/routes.php:247`)
  - `Warning: Cannot modify header information - headers already sent` (`index.php:128–129`)
- **`GET /api/get-price`** (`include/routes.php`, `view/api/get-price.php`): legacy hotel/reservation script requiring missing classes (`include/class.Pricelist.php`, `include/class.ParkClosure.php`). Unauthenticated requests return `302 -> http://adminpp.localhost/login`; authorized requests would trigger a fatal error.
- **Unrouted `view/api/dispatch.php`**:
  - Not mounted in `include/routes.php`.
  - Redirects to nonexistent `/alarm-login` when no valid pincode is given.
  - Calls `$Dispatch->getRandomDispatch()` instead of `getLastDispatch()`.
  - Writes JSON to `$APPD->setData('OUTPUT_JSON', ...)`. (`Tests/Unit/ApiDispatchPageTest.php` passes only because it includes `view/api/dispatch.php` directly in isolation with mocks.)
- **Missing JSON output in `index.php`** (`index.php` lines 163–167): unlike `alarm.pozarnipoplach.cz/index.php` (lines 147–154), `admin/index.php` sets `Content-Type: application/json` when `API` is set, **but never echoes `$APPD->getData('OUTPUT_JSON')`**.

### 2.2 Broken Active Page Routes
Active (uncommented) routes in `include/routes.php` reference files that do not exist:
- `view/page/search.php` (mapped via `$CONFIG['search_url']`, configured in `tpl/app.conf` line 113)
- `view/page/mail-schedule.php` (mapped via `$CONFIG['mail_schedule_url']`, configured in `tpl/app.conf` lines 105–107)

### 2.3 Broken Legacy Cron & Config Typo
- **`cron.brevo-sender.php`**: requires missing legacy files (`lib/class.Database.php`, `lib/class.Modul.php`, `include/class.Reservation.php`, `include/class.Gatecode.php`, `include/class.MailSchedule.php`).
- **`tpl/app.conf` line 3**: typo in `APP_EMAIL = "info@poyarnipoplach.cz"`.

---

## 3. `alarm.pozarnipoplach.cz` Endpoints & Functionality

### 3.1 Live HTTP Smoke Tests (`http://alarm.localhost`)
- `GET /` → HTTP `200`
- `GET /api/version` → HTTP `200` (`{"success":true,"version":"d3b5b5b84bc9f585e07d0bf2b0d2c4c1"}`)
- `GET /api/dispatch` (unauthenticated) → HTTP `401` (`{"success":false,"error":"Unauthorized"}`)
- `GET /api/calendar` (unauthenticated) → HTTP `401` (`{"success":false,"error":"Unauthorized"}`)
- `GET /api/auth/device/poll?code=ZZZZZZZZ` → HTTP `200` (`{"success":false,"error":"Session expired or not found","status":"expired"}`)
- `GET /api/auth/device/validate` (missing credentials) → HTTP `200` (`{"success":false,"error":"Missing parameters"}`)
- `GET /activate/abcd2345` → HTTP `301` → `http://adminpp.localhost/activate/ABCD2345` ✅
- `GET /goto/ad/999999` → HTTP `200`
- `GET /nonexistent` → HTTP `404`

### 3.2 Recently Fixed in `alarm.pozarnipoplach.cz`
- Updated `ADMIN_URL=http://adminpp.localhost` in `.env.localhost` (`/activate/*` redirect now targets `http://adminpp.localhost/activate/...`).
- Removed stale `tpl/page.activate.html` entry from `$files_to_track` in `view/api/version.php`.

---

## 4. Cross-Project Integration Issues (`alarm` ↔ `admin`)

1. **`activated_by_user_id` is lost during live device authorization (Bug):**
   - `admin.pozarnipoplach.cz/view/page/activate.php` saves `activated_by_user_id` into `alarm_device_session`.
   - When the kiosk completes pairing via `alarm.pozarnipoplach.cz/api/auth/device/authorize` (`view/api/device-authorize.php`), it calls **`alarm`'s** `DeviceAuth::authorizeDevice()` (`alarm.pozarnipoplach.cz/include/class.DeviceAuth.php` lines 118–163), which **does not select or copy `activated_by_user_id`** into `alarm_device_authorized`.
   - Only `admin.pozarnipoplach.cz/include/class.DeviceAuth.php` (lines 118–166) copies `activated_by_user_id`, even though `admin` does not expose `/api/auth/device/authorize`. Consequently, `activated_by_user_name` joined in `admin/include/class.Device.php` line 10 stays empty for live pairings.

2. **`calendar_show` setting in `admin` is not enforced by `alarm`:**
   - `admin` manages `alarm_device_authorized.calendar_show` (`0`/`1`) in `include/class.Device.php` (lines 10–55), `view/page/device-edit.php`, `tpl/page.device-edit.html`, and `tpl/page.devices.html`.
   - `alarm`'s `DeviceAuth::validateDevice()` (`alarm.pozarnipoplach.cz/include/class.DeviceAuth.php` lines 203–218), `view/api/calendar.php`, and `tpl/page.alarm.html` (line 317) never select or check `calendar_show`.

---

## 5. Remaining Recommended Fixes

1. Sync `activated_by_user_id` selection and insertion into `alarm.pozarnipoplach.cz/include/class.DeviceAuth.php` (`authorizeDevice()` and `checkSessionStatusWithExtraFields()`), and enforce `calendar_show` if calendar visibility should be controlled per device.
2. Clean up `admin.pozarnipoplach.cz`'s broken `/api/*` routes, missing `search`/`mail-schedule` routes, legacy `cron.brevo-sender.php`, typo in `tpl/app.conf`, and add `echo $APPD->getData('OUTPUT_JSON');` in `admin.pozarnipoplach.cz/index.php` if `admin` should serve JSON APIs.
