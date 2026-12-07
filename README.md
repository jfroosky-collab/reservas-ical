# Accommodation iCalendar Booking Requests

A WordPress plugin that displays accommodation availability calendars, imports external iCalendar feeds (for example, VRBO exports), calculates nightly prices by season, and collects booking requests that require owner confirmation.

> **Status:** Refactoring in progress. This repository documents the current implementation and its known limitations. It is not a real-time channel manager and does not guarantee availability across external booking platforms.

## Features

- Import blocked dates from external iCalendar feeds.
- Schedule feed synchronization through WordPress Cron.
- Display one or all configured accommodation calendars using shortcodes.
- Apply recurring seasonal nightly prices, including date ranges crossing the year boundary.
- Enforce minimum stay requirements.
- Collect booking requests for owner review.
- Manage pending, confirmed, and rejected requests in the WordPress dashboard.
- Send request notifications and customer acknowledgements by email.
- Export local pending and confirmed requests through private per-accommodation iCalendar URLs for RentTools.IO and other compatible platforms.

## Requirements

- WordPress 6.0 or later.
- PHP 7.4 or later.
- A publicly reachable iCalendar feed URL for each configured property.

## Installation

1. Upload the plugin ZIP through **Plugins → Add New → Upload Plugin**.
2. Activate the plugin.
3. Open **Settings → Reservas iCal**.
4. Configure each property's name, iCalendar feed URL, owner email, minimum stay, and seasonal prices.
5. Run the manual synchronization once to import the initial availability.
6. Add `[reservas_alojamentos]` to a page to display all configured properties, or `[reserva_alojamento id="1"]` to display one property (IDs 1–3).

## Seasonal pricing

Each season uses `MM-DD` start and end values and a nightly price in euros. Ranges repeat every year. A season crossing the year boundary can be entered as `12-26` through `01-02`.

The checkout date is exclusive: the night beginning on the checkout date is not charged. If any night in the selected stay has no configured price, the request is rejected. If season ranges overlap, the first matching range in the configured list wins.

## Availability and booking workflow

Imported iCalendar events are treated as unavailable dates. Pending and confirmed requests created on this WordPress site also block dates locally. Rejected requests release their dates.

A submitted request is not a confirmed reservation. The property owner must review and confirm it. Pending and confirmed requests created on this site are exported through a private iCalendar feed for each accommodation. Imported external events are not re-exported, preventing the same external reservations from being sent back in a synchronization loop.

## Cron configuration

WordPress Cron is traffic-dependent by default. For more predictable synchronization, configure a real server cron to call `wp-cron.php` at an appropriate interval. Avoid scheduling the real cron more frequently than the configured synchronization interval.

## Development and tests

The iCalendar parser, settings handling, seasonal pricing, booking management, calendar synchronization, and calendar export are separated into dedicated classes. Each has lightweight smoke/regression checks. These are isolated PHP smoke tests with WordPress function stubs, not full WordPress integration or browser end-to-end tests.

Run the regression checks with:

```bash
php tests/parser-smoke.php
php tests/pricing-smoke.php
php tests/booking-manager-smoke.php
php tests/calendar-sync-smoke.php
php tests/calendar-export-smoke.php
```

## Architecture

- `includes/class-ical-parser.php`: parses supported iCalendar event date ranges.
- `includes/class-settings.php`: provides defaults and sanitizes plugin settings.
- `includes/class-pricing.php`: calculates nightly seasonal prices and formats the breakdown.
- `includes/class-booking-manager.php`: validates and stores booking requests, including local overlap checks.
- `includes/class-calendar-sync.php`: fetches external feeds, parses availability, manages synchronization locks, and schedules WP-Cron.
- `includes/class-calendar-export.php`: generates private per-property iCalendar feeds containing local pending and confirmed requests.
- `admin/class-admin.php`: administration screens, settings registration, manual sync, and booking status actions.
- `public/class-public.php`: public shortcodes, frontend rendering, assets, and AJAX booking submissions.
- `reservas-ical-vrbo.php`: plugin bootstrap and private booking-request post type registration.

## Known limitations

- The parser currently handles basic `VEVENT` date ranges, cancelled events, and folded content lines. It does **not** implement full RFC 5545 support, including recurrence expansion (`RRULE`), recurrence exceptions (`EXDATE`), or complete timezone semantics.
- iCalendar synchronization is periodic, not real-time.
- External platforms only receive local requests when they refresh the exported iCalendar URL; propagation is not real-time and depends on the platform's import interval.
- The export feed includes local pending and confirmed requests, but does not re-export imported external events.
- Email delivery depends on the WordPress mail configuration.
- Availability can change on an external platform after the last successful feed synchronization.

## Privacy

The plugin stores contact details and booking-request information in the WordPress database. Site operators must configure an appropriate privacy notice, retention policy, access controls, and lawful basis for processing personal data.

## License

License to be confirmed by the project owner before public distribution.


## Booking request processing

Booking validation and persistence are handled by `RIV_Booking_Manager`. The manager validates customer details, ISO dates, minimum and maximum stay lengths, guest count, and seasonal pricing before creating a request.

Before checking availability and inserting a request, it acquires a short-lived, per-accommodation database option lock. This serializes booking submissions handled by this plugin for the same accommodation. The lock is released in a `finally` block and stale locks can be recovered after the configured timeout.

Availability checks use half-open date intervals (`check-in` inclusive, `check-out` exclusive), so consecutive stays can share a checkout/check-in date without overlapping. Local pending and confirmed requests are checked separately from the latest successfully synchronized external iCal dates.

**Limitations:** this lock only coordinates requests handled by this WordPress installation. It cannot reserve inventory on VRBO, Airbnb, or another external platform. External calendar feeds may be delayed, and availability must still be confirmed by the property owner. The smoke tests use WordPress function stubs; they are not a substitute for integration tests on a real WordPress installation.

## Architecture update

The WordPress administration screens and booking status actions are encapsulated in `RIV_Admin`. Booking status changes use POST requests with nonce verification and capability checks rather than state-changing GET links.


## Public frontend

The public-facing shortcodes, calendar markup, frontend asset registration, local date aggregation, and AJAX booking submission handler are encapsulated in `RIV_Public` (`public/class-public.php`). The existing shortcodes remain unchanged:

- `[reservas_alojamentos]`
- `[reserva_alojamento id="1"]` (IDs 1–3)

Frontend assets retain their existing handles and are enqueued when a property calendar is rendered.


## Refactor stage 7

- Reduced the main plugin class to a bootstrap and private booking-request post type registration.
- Registered the calendar synchronization callback directly with the cron hook.
- Added deactivation cleanup for the scheduled synchronization event and synchronization lock.
- Aligned frontend asset versions with the plugin release version.
- Hardened the server-side consent check and added separate logging for owner/customer email delivery failures.

## Release readiness

This repository is a development/portfolio project and has not yet been validated through a complete WordPress installation, browser-based booking flow, or multi-user concurrency test. Install and test it on a staging WordPress site before using it with real booking requests. In particular, verify shortcode rendering, AJAX submission, email delivery, cron scheduling, manual synchronization, status transitions, and upgrade behavior against a copy of the existing site's data.
