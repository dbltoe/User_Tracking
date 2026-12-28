# User Tracking

Version 3.0.4 · Zen Cart 1.5.8 through 3.0.0 · PHP 7.4 through 8.5 · GPL v2 · by myZenCartZone.com (dbltoe)

Records every visit to your store, click by click: who came, where from, what they looked at, how long they stayed and what is in their cart now.

## What it does

User Tracking records every page view in your store and shows them under **Tools > User Tracking**, grouped into visits: who it was (a customer's name, or Guest), the IP address and its country, where they came from, every page they looked at and when, how long they stayed, and what is in their cart right now. You can step back through earlier days, hide spiders, search, and flag visits whose addresses contain text you name (attack probes in search terms, for instance).

It's an encapsulated plugin: everything lives in `zc_plugins/UserTracking/`, and no Zen Cart or template file is edited.

Version 3 is a rebuild of the long-running User Tracking add-on, which mc12345678 maintained through v1.5.10 (Zen Cart Plugins Library listing 159, last released in 2021). It upgrades a v1.5.x store in place, keeping its settings, menu entries and recorded visits; see Moving from v1.5.x.

## Requirements

- Zen Cart 1.5.8 through 3.0.0, on any PHP that release supports (7.4 through 8.5).
- A template whose `common/tpl_main_page.php` still has Zen Cart's `NOTIFY_FOOTER_END` line. template_default and responsive_classic do; see Templates.
- For countries: a free country database file. Optional. See Showing countries.

## Installing

1. Upload the `zc_plugins/UserTracking` folder into your store's `zc_plugins` folder.
2. In the admin, go to **Modules > Plugin Manager**, select **User Tracking** and click **Install**.
3. Open **Configuration > User Tracking** (or the **Settings** button in Plugin Manager) and put your own IP address in **Exclude These IP Addresses**, so your own clicks aren't recorded.
4. Browse your store, then open **Tools > User Tracking**.

Once it's installed, a superuser can open this guide from the **ReadMe** button in Plugin Manager.

## Upgrading from 3.0.x

Upload the new version's folder beside the old one, so both the old folder and `zc_plugins/UserTracking/v3.0.4/` are present, then in **Modules > Plugin Manager** select **User Tracking** and click **Upgrade**. Your settings and recorded visits are kept. Delete the old version folder afterwards.

## Moving from v1.5.x

Your settings, admin menu entries (and the admin profiles that use them) and every recorded visit carry over. The visits table is widened in place so IPv6 addresses and long host names fit, and gains an id, the visitor's browser, an admin flag and indexes. On a large table that step can take a minute.

> Back up your database first, as for any upgrade.

Delete the old files **before** you click Install. If any are left, Plugin Manager refuses to install and lists them. `YOUR_ADMIN` is your admin folder's name.

```
includes/auto_loaders/config.user_tracking.php
includes/classes/observers/class.user_tracking.php
includes/extra_datafiles/user_tracking_database_tables.php
includes/functions/extra_functions/user_tracking.php      (very old versions only)

YOUR_ADMIN/user_tracking.php
YOUR_ADMIN/user_tracking_config.php                       (very old versions only)
YOUR_ADMIN/includes/auto_loaders/config.user_tracking.php
YOUR_ADMIN/includes/auto_loaders/config.user_tracking_install.php
YOUR_ADMIN/includes/init_includes/init_user_tracking.php
YOUR_ADMIN/includes/classes/box_ut.php
YOUR_ADMIN/includes/classes/table_block_ut.php
YOUR_ADMIN/includes/classes/table_block-old.php
YOUR_ADMIN/includes/extra_datafiles/user_tracking_database_tables.php
YOUR_ADMIN/includes/languages/english/user_tracking.php
YOUR_ADMIN/includes/languages/english/extra_definitions/user_tracking.php
YOUR_ADMIN/includes/languages/farsi/user_tracking.php
YOUR_ADMIN/includes/languages/farsi/extra_definitions/user_tracking.php
YOUR_ADMIN/includes/installers/user_tracking/             (the whole folder)
YOUR_ADMIN/includes/geoip.inc
YOUR_ADMIN/includes/GeoIP.dat
YOUR_ADMIN/images/flags/                                  (the whole folder, if nothing else uses it)
```

If you added `<?php $zco_notifier->notify('NOTIFY_FOOTER_END'); ?>` to your template or `NOTIFY_ADMIN_FOOTER_END` to the admin footer for an old Zen Cart, leave them: Zen Cart 1.5.8 and later have both lines already, so check your file doesn't now fire the footer twice.

Two old defaults change by themselves, only if you never changed them: the WHOIS link (the old one stopped working years ago) and the "your IP" placeholder in the excluded addresses.

## Tools > User Tracking

- **Previous Day / Today / Next Day**, or pick a date. Days run midnight to midnight in your server's time zone.
- **Spiders**: visits with no session, hidden by default and listed once per IP address. Nearly all are spiders, but with Force Cookie Use on, a person's first page has no session either.
- **Admin Clicks**: admin visits are marked Admin and can be hidden.
- **Filter Words**: List All, Hide Matches (visits that asked for any filter word), or Only Matches. A matching visit is marked Filter Word.
- **Minimum Clicks** hides short visits; the search box matches an IP address, name, host, URL or page title.
- **View Clicks** opens a visit's pages, oldest first. Storefront addresses are links.
- **Cart** shows what is in the cart now, while the visitor's session lasts.
- **Delete** removes one visit; **Purge Old Records** and **Delete Records From Excluded IPs** are at the bottom. Each depends on the delete settings.

The filters are part of the page address, so a view can be bookmarked.

## Settings

All under **Configuration > User Tracking**.

| Setting | Default | What it does |
| --- | --- | --- |
| Record Storefront Visits? | true | Turn recording on or off. Recorded visits stay either way. |
| Record Admin Clicks? | true | Record admin page views as well. |
| Exclude These IP Addresses | (empty) | Never record these addresses, separated by commas. IPv6 works. |
| Visits to Record | 1 | 1 everyone; 2 only visitors with a session; 3 everyone but spiders. Zen Cart spots spiders only when Configuration > Sessions > Prevent Spider Sessions is True **and** Force Cookie Use is False; otherwise 3 records them too. With Force Cookie Use on, nobody has a session on their first page, so 2 misses first clicks (and every spider). |
| Show the Category With a Product? | true | Record a product view as "Category - Product". |
| Filter Words | common attack probes (union select, <script, ../, etc/passwd) | Text that marks a visit when it's in the address of a page the visitor opened. Only pages Zen Cart shows are recorded, so a request that ends at Page Not Found, or for a file outside Zen Cart such as `wp-login.php`, never appears. |
| Sessions Listed per Day | 50 | The most visits listed for one day, most recent first. |
| WHOIS Link | `https://www.whois.com/whois/` | Where an IP address links to; the address is added to the end. Empty for no link. |
| Country Database File | `includes/user_tracking/country.mmdb` | See Showing countries. Empty for no countries. |
| Allow Every Delete? | true | When true, every delete button works and the three below are ignored. |
| Allow Purge Old Records? / Allow Deleting a Session? / Allow Deleting Excluded IP Records? | false | Each delete on its own, when the setting above is false. |
| Keep Records For (Number) and (Unit) | 3, days | How much history Purge Old Records keeps. |
| Purge Automatically? | false | Delete older records as visitors browse (about one page view in a hundred does it). No cron job needed. |
| Delete Visit Records on Uninstall? | false | Keep the visits when you uninstall, so a re-install carries on. |

## Showing countries

Countries come from a country database file in the MaxMind DB (`.mmdb`) format, which you put on your server. Two free ones work:

- **DB-IP IP to Country Lite**: no account needed, updated monthly, free under the Creative Commons Attribution 4.0 license (credit: IP Geolocation by DB-IP, https://db-ip.com). Download the MMDB file from https://db-ip.com/db/download/ip-to-country-lite
- **MaxMind GeoLite2 Country**: needs a free MaxMind account; download the GeoLite2-Country database (GZIP or .mmdb).

Then:

1. Unzip the download (it is usually a `.gz`) to get the `.mmdb` file.
2. Upload it as `includes/user_tracking/country.mmdb` under your store's folder, creating the `user_tracking` folder. Or put it anywhere and set Country Database File to its path.
3. Open Tools > User Tracking. Each IP address now shows its country, with a flag where your browser has flag characters (Windows shows the two-letter code instead).

Replace the file now and then (monthly is plenty). Addresses on private networks, and ones the database doesn't know, show Unknown. The old `GeoIP.dat` can't be used: MaxMind retired that format in 2019, and it never knew IPv6.

## Privacy

User Tracking stores IP addresses, the pages people visit, where they came from and their browser. In many places that is personal data. Say so in your privacy notice, keep only as much history as you need (Keep Records For, Purge Automatically?), and exclude your own staff's addresses.

## Templates

Visits are recorded when your template's `common/tpl_main_page.php` fires Zen Cart's `NOTIFY_FOOTER_END`, as template_default and responsive_classic do. If Tools > User Tracking stays empty while Record Storefront Visits? is true, your template's copy of that file may have lost the line. Add it back near the end of the file, after the footer:

```
<?php $zco_notifier->notify('NOTIFY_FOOTER_END', $current_page); ?>
```

## Translating

The admin text is one array file: `zc_plugins/UserTracking/v3.0.4/admin/includes/languages/english/extra_definitions/lang.user_tracking.php`. Copy it to the same path under your language's folder name (for example `spanish`) and translate the values. Keep the final `return $define;` line. Any key you leave out falls back to English.

## For developers

Add-ons can attach to these notifiers. The record hooks fire on the storefront and in the admin; the rest on Tools > User Tracking.

| Notifier | Parameters |
| --- | --- |
| `NOTIFY_USER_TRACKING_RECORD` | p2 = &$record (array: customer_id, full_name, session_id, ip_address, time, last_page_url, referer_url, page_desc, host, user_agent, is_admin); p3 = &$skip (set true to record nothing) |
| `NOTIFY_USER_TRACKING_RECORDED` | p1 = ['record' => ..., 'id' => tracking_id] |
| `NOTIFY_ADMIN_USER_TRACKING_ACTION` | p1 = ['action' => POSTed action]; p2 = &$handled |
| `NOTIFY_ADMIN_USER_TRACKING_SESSIONS` | p1 = ['day' => timestamp]; p2 = &$sessions (grouped, filtered and sorted, before the limit) |
| `NOTIFY_ADMIN_USER_TRACKING_COUNTRY` | p1 = ['ip' => address]; p2 = &$country (null or ['iso' => 'US', 'name' => ...]) |
| `NOTIFY_ADMIN_USER_TRACKING_PAGE_TOP` | p1 = ['day' => timestamp]; p2 = &$html, printed above the list |
| `NOTIFY_ADMIN_USER_TRACKING_SESSION_EXTRA` | p1 = the session; p2 = &$html, printed in its Action cell |
| `NOTIFY_ADMIN_USER_TRACKING_FILTERS` | p1 = the page's view (its GET filters); p2 = &$html, printed inside the filter form. Register your own GET fields with `AdminRequestSanitizer` and read them yourself. |

Through `NOTIFY_ADMIN_USER_TRACKING_SESSIONS` an add-on may also set a session's `'badges'` (HTML printed after the visitor's name) and a click's `'extra'` (HTML printed after that page's title). These are printed as given, so escape what you put in them.

The table is `TABLE_USER_TRACKING` (`user_tracking` with your prefix); its key is `tracking_id`.

## Troubleshooting

- **Install refused, naming files**: delete the listed v1.5.x files, then Install again.
- **Nothing recorded**: check Record Storefront Visits?, that your own address isn't excluded, and Templates.
- **Countries say the file is missing or can't be read**: check the path in Country Database File, and that you uploaded the unzipped `.mmdb`, not the `.gz` or a `.csv`.
- **The table is large**: lower Keep Records For and turn on Purge Automatically?.
- Anything else: look in your store's `logs/` folder for a `myDEBUG` file from the time it happened.
- Questions are welcome in the support thread on the Zen Cart forum (https://www.zen-cart.com/threads/207579?page=1#post-1348475), which the Forum Thread button in Plugin Manager also opens.

## Uninstalling

Modules > Plugin Manager > User Tracking > Uninstall removes the settings and menu entries. The recorded visits stay unless Delete Visit Records on Uninstall? is true. Then delete the `zc_plugins/UserTracking` folder, and the country file if you added one.

## More documentation

The download also has a `docs` folder: `INSTALL.md` (installing, moving from v1.5.x, uninstalling), `CONFIGURATION.md` (every setting, and showing countries), `CUSTOMIZING.md` (templates, translations, hooks for add-ons) and `COMPATIBILITY.md` (what was tested where).

## Donations

This plugin is free. If it has saved you time or money, a donation is always welcome.

- Donate to JEANDRET, who maintains this plugin: https://myzencartzone.com/index.php?main_page=page&id=215
- Donate to Zen Cart, the free, open-source software this plugin runs on: https://www.zen-cart.com/donate

## Changelog

See `CHANGELOG.md`. Version 3.0.4 fixes visits that weren't recorded when their page address, referrer or browser name held the word NULL in capitals.

## License

User Tracking is free software under the GNU General Public License, version 2 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html); the full text is in `LICENSE`. Copyright © 2026 myZenCartZone.com (dbltoe).

Country data, when you add it, is under its own license (DB-IP Lite: CC BY 4.0; GeoLite2: MaxMind's GeoLite2 EULA).
