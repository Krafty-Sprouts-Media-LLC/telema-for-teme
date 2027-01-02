# Changelog

Dates are dd/MM/yyyy.

## [1.6.0] - 02/01/2027

Needs Telema 0.106 for a keyword to have several articles. With an older Telema, everything works as before. It asks for no new permission.

### Added

- Another plugin can say which keyword an article is for (#11). The article is linked to it, whatever its headline and address say. Yenimibo's plugin does this from 0.5.0.
- An article can be linked to a keyword that already has one: a rewrite or a new season. The editor's search finds those keywords too.
- Telema gets each article's title, and the time a scheduled one goes live. For articles already linked, press Link articles on Overview once.

### Changed

- An article moved to the trash or deleted is reported, and its keyword keeps it in its list. The keyword stays where it is.

## [1.5.0] - 02/01/2027

Needs Teme 5 and Telema 0.105 to send authors. Without either, everything else works as before. It asks for no new permission.

### Added

- A published article's author goes to Telema, and becomes its keyword's writer there when it has none (#8). It's the first name on the article's page. For articles already linked, press Link articles on Overview once.
- The editor's Keyword pane shows who writes the keyword, and says when Telema doesn't know who the author is.

## [1.4.1] - 01/01/2027

### Changed

- Ready for Teme 5. It works on Teme 4 as before.

## [1.4.0] - 29/12/2026

**After updating, open Plugins and agree to the update.** The new pane runs a script of the plugin's own in the admin, so Teme asks once, and nothing is linked or sent until someone agrees.

### Changed

- The editor has a new Keyword pane in place of the Telema panel. It says plainly whether the article is linked. When it isn't, it lists the closest keywords, with the article's address first, each with a Link button, and finds others as you type. When it is, it shows the keyword, its status and when it was last sent, with Unlink (#7).

### Fixed

- Linking by hand looks at the article's address too, not only its headline (#7).

## [1.3.0] - 29/12/2026

Needs Teme 4.4 or later. **After updating, open Plugins and agree to the update.** Telema now has pages of its own, so Teme asks once, and nothing is linked or sent until someone agrees.

### Added

- **Overview**: whether Telema answers, how many articles are linked, how many have no keyword or are waiting, and what was last sent (#5).
- **Articles**: every article with its keyword, with search and a filter. Its menu links, looks again or unlinks (#5).
- When no keyword is exactly an article's address or title, the closest ones are kept to choose from.
- Link existing articles shows how far it is, and how the last run went.

### Changed

- Settings holds only settings, in two parts: Connection and Linking.
- Administrators can open the new pages. Nobody else can until they're given **Manage keywords in Telema**.

### Fixed

- "Last sent" no longer changes when sending failed.
- Link existing articles leaves an article alone when somebody unlinked it (#6).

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
