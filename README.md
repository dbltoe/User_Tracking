# User Tracking for Zen Cart

Records every visit to your store, click by click, and shows it under **Tools > User Tracking**: who came (a customer's name, or Guest), the IP address and its country, where they came from, each page they looked at and when, how long they stayed, and what is in their cart now.

Version 3.0.0 is an encapsulated rebuild of the long-running User Tracking add-on (Plugins Library listing 159, last released as v1.5.10 in 2021). It installs from Plugin Manager, edits no core or template file, and upgrades a v1.5.x store in place, keeping its settings, menu entries and recorded visits.

- Zen Cart 1.5.8 through 3.0.0
- PHP 7.4 through 8.5
- GNU General Public License v2

## Highlights

- Visits grouped by session, with day-by-day browsing, a date picker, search by IP, name or URL, minimum-click and spider filters, and filter words that flag attack probes.
- The live cart of each visitor whose session is still open, read with Zen Cart's own Who's Online code.
- Countries for IPv4 and IPv6 from a free country database you upload (DB-IP IP to Country Lite, or MaxMind GeoLite2 Country).
- Purge by hand or automatically, and per-action delete permissions.
- Hooks for add-ons on the storefront and on the admin page.

## Install

1. Upload `zc_plugins/UserTracking` into your store's `zc_plugins` folder.
2. Admin > Modules > Plugin Manager > User Tracking > Install.
3. Configuration > User Tracking: add your own IP address to Exclude These IP Addresses.

Moving from v1.5.x? Delete the old files first; Plugin Manager lists any that are left. See [docs/INSTALL.md](docs/INSTALL.md).

## Documentation

- [docs/INSTALL.md](docs/INSTALL.md): installing, moving from v1.5.x, uninstalling
- [docs/CONFIGURATION.md](docs/CONFIGURATION.md): every setting, and showing countries
- [docs/CUSTOMIZING.md](docs/CUSTOMIZING.md): templates, translations, hooks for add-ons
- [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md): what was tested where
- `readme.html`, in the package root and in the plugin folder

## Credits

User Tracking began in 2004 with Dave Kennelly and was carried on by JeffD, Woodymon, reza, knuckle-101, corseter and mc12345678, with help from DrByte, torvista, bislewl, BlessIsaacola and Nitroedge. Version 3.0.0 is by My Zen Cart Host (dbltoe).

## License

GNU General Public License, version 2. See [LICENSE](LICENSE). Country data you add is under its own license (DB-IP Lite: CC BY 4.0; GeoLite2: MaxMind's GeoLite2 EULA).
