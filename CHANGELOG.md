# Changelog

Dates are dd/MM/yyyy.

## [1.2.0] - 28/12/2026

After updating, press Link existing articles again: it finds the articles 1.1.0 missed.

### Fixed

- Articles are matched to keywords by their address first, as in the WordPress plugin, and by title only when that finds nothing. "National Parks in Wyoming: Fees and Best Times to Visit" at `/national-parks-in-wyoming/` now finds "national parks in wyoming" (#4).

### Changed

- The setting Link by title is now called Link by itself.

## [1.1.0] - 26/12/2026

Needs Teme 2.4 or later.

### Changed

- A keyword moves to Pending as soon as its article is sent for review, and back as soon as it's returned. It took up to five minutes (#2).
- Link existing articles sends the date each article was first published, not the day you linked it (#1).

## [1.0.0] - 18/12/2026

### Added

- Links articles to keywords by title, or by hand in the editor's Telema panel.
- Keeps each keyword's status, address and published date up to date.
- Holds changes while Telema is away, and sends them when it's back.
- Check connection, Link existing articles, and the last 20 exchanges, on the settings page.
