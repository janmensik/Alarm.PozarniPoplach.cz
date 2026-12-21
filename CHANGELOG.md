# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.27.0] - 2026-12-21

### Changed
- Some classes moved to shared PozarniPoplach.cz-lib repo
- Libs update

## [0.26.0] - 2026-12-19

### Changed
- Libs update

## [0.25.1] - 2026-12-06

### Changed
- Libs update

### Added
- calendar events show when calendar_show is enabled and no ad is active
- activated_by_user_id during device pairing is kept

## [0.24.0] - 2026-11-26

### Changed
- Libs update

## [0.23.0] - 2026-11-12

### Changed
- Libs update

## [0.22.0] - 2026-11-03

### Changed
- Libs update

## [0.20.2] - 2026-10-11

## [0.21.0] - 2026-10-24

### Changed
- Libs update

## [0.20.2] - 2026-10-11

### Changed
- Libs optimization update and security fixes by Jules

## [0.20.2] - 2026-10-08

### Changed
- Libs update

## [0.20.1] - 2026-10-04

### Changed
- Device authentication via login in Admin panel
- Libs update
- Requires Admin.Pozarnipoplach.cz at least version 0.20+

## [0.19.7] - 2026-09-27

### Changed
- Docs cleanup

## [0.19.7] - 2026-09-26

### Changed
- Libs update

## [0.19.6] - 2026-09-22

### Changed
- Libs update

### Added
- .htaccess cache for static files
- Unit tests

## [0.19.5] - 2026-09-17

### Added
- .htaccess cache for static files
- Unit tests

### Changed
- Security and optimization fixes by Jules
- classes refactoring and optimization
- Libs update

## [0.19.1] - 2026-09-11

### Changed
- Security and optimization fixes by Jules
- Libs update
- Perf optimization for dispatches and ads

## [0.19.0] - 2026-09-06

### Changed
- Libs update
- Perf optimization for dispatches and ads

## [0.18.0] - 2026-08-27

### Changed
- Libs update

## [0.17.0] - 2026-07-23

### Changed
- Security and optimization fixes by Jules

## [0.16.0] - 2026-07-11

### Changed
- Email Import cronjob - lower limit on emails per run and moved it into constant

## [0.15.0] - 2026-07-05

### Changed
- Optimization and Security fixes by Jules
- page.Alarm.html optimization

## [0.14.0] - 2026-06-12

### Changed
- Libs update

### Added
+ More unit tests

## [0.13.0] - 2026-06-09

### Changed
- Better browser caching handling (index.php and CSS)
- FIX: getAd in class.Ad.php return only active ads

## [0.12.0] - 2026-06-07

### Added
+ PHP ICS calendar parser johngrogg/ics-parser
+ Display 3 calendar events in case Peacetime and no ad
+ class.Calendar.php
+ class.Unit.php
+ GET /calendar

### Changed
- Security headers
- APP in Smarty default constants positive list

## [0.11.2] - 2026-06-03

### Changed
- Libs update
- Unit test improvements
- Class Ad and Dispatch definition fixes

## [0.11.1] - 2026-05-31

### Changed
- Fixed No Translate for HTML templates
- More robust auto reload on newer version
- More padding on outer bevel (for TV's overscan)

### Added
- Unit tests

## [0.11.0] - 2026-05-28

### Changed
- Fixed No Translate for HTML templates
- Added unit tests

## [0.10.0] - 2026-05-21

### Changed
- Fixed dispatch show interval.
- Fixed Last dispatch ordering

## [0.9.2] - 2026-05-16

### Added
- Auto-reload feature for kiosk mode (via /api/version polling).
- Test coverage for version API.

## [0.9.1] - 2026-05-14

### Changed
- Libs update.
- Panel activation working.
- Switch to Tailwind for CSS, Alpine.js for dynamic
