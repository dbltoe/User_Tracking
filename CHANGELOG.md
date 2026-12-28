# Changelog

## v3.0.4 (2026-12-28)

- Fixed: a visit wasn't recorded when its page address, referrer, browser name or other recorded text held the word NULL in capitals, and it left an error in the logs folder. Zen Cart's database class saves such text as a null value (no value at all), which the visits table refuses. The text is now saved as it arrived.
- Nothing else changes on the storefront, in Tools > User Tracking or in the settings.

Upgrading: put the v3.0.4 folder beside the old one and click **Upgrade** in Admin > Modules > Plugin Manager. Your settings and recorded visits are kept.

## v3.0.3 (2026-12-22)

- On Tools > User Tracking, the date and search boxes now escape their values with PHP's own `htmlspecialchars()` call, written out where each value is printed. They were already escaped, through the page's helper; the output is the same, character for character. The Plugins Library's scan doesn't follow the helper and listed the two lines.
- Nothing changes in how the plugin works, on the storefront or in the settings.

Upgrading: put the v3.0.3 folder beside the old one and click **Upgrade** in Admin > Modules > Plugin Manager. Your settings and recorded visits are kept.

## v3.0.2 (2026-12-20)

- Tested on Zen Cart 2.0.2, 2.1.1 and 2.2.3, which are now in the manifest's list of supported versions.
- **readme.html is replaced by README.md.** The ReadMe button in Plugin Manager opens it inside the admin, for superusers only, in its own window (`index.php?cmd=user_tracking_readme`); it is no longer a public file under `zc_plugins/`. The same README.md is at the root of the download.
- **Fixed: a damaged or out-of-date visits table no longer cuts off the page.** Zen Cart stops a page on any database error, so a failed insert ended every storefront page at the footer with "WARNING: An Error occurred" and broke every admin page, Plugin Manager included. The visit is now skipped and the page served as normal. One warning, at most every 10 minutes, with a note in `logs/user_tracking_storage_error.log`, says how to repair it: in Plugin Manager, **Uninstall**, then **Install** (the recorded visits are kept unless Delete Visit Records on Uninstall? is true).
- The author shown in Plugin Manager is now myZenCartZone.com (dbltoe).
- The Forum Thread button in Plugin Manager opens the plugin's new support thread on the Zen Cart forum.
- README.md has a new Donations section.
- Nothing else changes on the storefront, in Tools > User Tracking or in the settings.

Upgrading: put the v3.0.2 folder beside the old one and click **Upgrade** in Admin > Modules > Plugin Manager. Your settings and recorded visits are kept.

## v3.0.1 (2026-11-08)

### Fixed
- A page whose heading is defined but empty (the home page on some templates, such as Bootstrap 5 children) was recorded with a blank page title. It now falls back to the navbar title, then to the store's Home label (or the page name).

## v3.0.0 (2026-11-08)

Rebuilt as an encapsulated plugin for Zen Cart 1.5.8 through 3.0.0 and PHP 7.4 through 8.5. There are no core or template files to edit.

### Moving from v1.5.x
- Settings, admin menu entries (and the admin profiles that use them) and every recorded visit carry over.
- The visits table is widened in place: full IPv6 addresses, host names up to 255 characters (upstream GitHub issues 3 and 8), an id, the visitor's browser, an admin flag, indexes, and InnoDB.
- Admin clicks recorded by v1.5.x are marked as admin.
- Delete the old files first. Plugin Manager refuses to install while any remain and lists them.

### Security
- Fixed SQL injection in the delete-session action.
- Every recorded value (names, addresses, referrers, page titles) is escaped on the admin page.
- Shopping carts are read with Zen Cart's own Who's Online code instead of swapping the admin's session by hand.
- Removed the version checker that called zen-cart.com from every admin page.

### Countries
- Countries now come from a MaxMind DB (.mmdb) country file you upload: DB-IP IP to Country Lite (free, no account) or MaxMind GeoLite2 Country. IPv6 addresses work too.
- The 2017 GeoIP.dat, geoip.inc and 200 flag images are gone; flags are drawn as characters.

### New
- Search by IP, name, host or URL; a date picker; bookmarkable views.
- Purge Automatically?, Delete Visit Records on Uninstall?, and the visitor's browser.
- Visits without a session are listed one per IP address and labeled honestly ("No Session (Usually a Spider)").
- Hooks for add-ons on the storefront and the admin page.

### Fixed
- PHP 8 warnings and deprecations, including `zen_get_categories_name()` and a missing `NAVBAR_TITLE`.
- Admin clicks are recorded only when Record Admin Clicks? is on.
- Setting descriptions now say when Visits to Record = 3 can't tell spiders apart (Force Cookie Use on).

## v1.5.10 and earlier

See Zen Cart Plugins Library listing 159.
