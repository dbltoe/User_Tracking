# Compatibility

**Zen Cart 1.5.8 through 3.0.0, PHP 7.4 through 8.5**, from one code base.

## What was tested (2026-11-08)

| Where | Zen Cart | PHP | Database | Result |
|---|---|---|---|---|
| Test rig, Windows | 1.5.8a | 7.4, 8.0 | MariaDB 11.4 | 48/48 checks each |
| Test rig | 2.0.1 | 8.0, 8.3 | MariaDB 11.4 | 48/48 each |
| Test rig | 2.1.0 | 8.0, 8.3 | MariaDB 11.4 | 46/46 each |
| Test rig | 2.2.2 | 8.2, 8.5 | MariaDB 11.4 | 46/46 each |
| Test rig | 2.3 branch | 8.2, 8.5 | MariaDB 11.4 | 46/46 each |
| Test rig | 3.0.0-dev | 8.3, 8.5 | MariaDB 11.4 | 46/46 each |
| Linux test store (CloudLinux, LiteSpeed) | 2.2.2 | 8.4 | MariaDB 10.5 | all checks passed |

Each run went through the real Plugin Manager and covered:
- install refused while a v1.5.x file remained, then migration of a v1.5.10 store;
- storefront recording and the live cart;
- the admin page, search, delete (with and without a security token) and purge;
- the Plugin Manager buttons;
- uninstall keeping data, reinstall, uninstall deleting data, and a fresh install;
- no new debug logs.

The admin page was also run in a second admin language on 1.5.8 and 2.0.

The unit checks also pass on PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4 and 8.5, with and without mbstring, and Zen Cart's own PHPStan and coding-standard checks report nothing.

Countries were checked with DB-IP IP to Country Lite (November 2026) and with test databases at all three record sizes MaxMind DB files use.

## Notes

- A template that removed `NOTIFY_FOOTER_END` from its `tpl_main_page.php` records nothing until the line is put back (see [CUSTOMIZING.md](CUSTOMIZING.md)).
- Pages Zen Cart redirects (an unknown page to Page Not Found, for example) are recorded at the page the visitor lands on.
