# Configuration

**Configuration > User Tracking.**

| Setting | Default | What it does |
|---|---|---|
| Record Storefront Visits? | true | Turn recording on or off. Recorded visits stay either way. |
| Record Admin Clicks? | true | Record admin page views as well. They're marked Admin and can be hidden. |
| Exclude These IP Addresses | (empty) | Never record these addresses, separated by commas. IPv6 works. |
| Visits to Record | 1 | 1 everyone; 2 only visitors with a session; 3 everyone but spiders. See the note below. |
| Show the Category With a Product? | true | Record a product view as "Category - Product". |
| Filter Words | common attack probes | Text that marks a visit when it's in the address of a page the visitor opened. |
| Sessions Listed per Day | 50 | The most visits Tools > User Tracking lists for one day, most recent first. |
| WHOIS Link | https://www.whois.com/whois/ | Where an IP address links; the address is added to the end. Empty for no link. |
| Country Database File | includes/user_tracking/country.mmdb | See below. Empty for no countries. |
| Allow Every Delete? | true | When true, every delete button works and the three below are ignored. |
| Allow Purge Old Records? / Allow Deleting a Session? / Allow Deleting Excluded IP Records? | false | Each delete on its own, when the setting above is false. |
| Keep Records For (Number) and (Unit) | 3, days | How much history Purge Old Records keeps. |
| Purge Automatically? | false | Delete older records as visitors browse (about one page view in a hundred). No cron job needed. |
| Delete Visit Records on Uninstall? | false | Keep the visits when you uninstall, so a re-install carries on. |

**Visits to Record and spiders.** Zen Cart spots spiders only when Configuration > Sessions > Prevent Spider Sessions is True **and** Force Cookie Use is False. Otherwise option 3 records spiders too. With Force Cookie Use on, nobody has a session on their first page, so option 2 misses every first click (and every spider).

**Filter Words** only see pages Zen Cart shows. A request that ends at Page Not Found, or one for a file outside Zen Cart such as `wp-login.php`, never reaches the plugin.

## Showing countries

Countries come from a country database in the MaxMind DB (`.mmdb`) format, which you put on your server. Either free one works:

- **DB-IP IP to Country Lite**: no account needed, updated monthly, Creative Commons Attribution 4.0 (credit: [IP Geolocation by DB-IP](https://db-ip.com)). Download the MMDB file from <https://db-ip.com/db/download/ip-to-country-lite>.
- **MaxMind GeoLite2 Country**: needs a free MaxMind account. Download "GeoLite2 Country" in the GZIP (.mmdb) format.

1. Unzip the download to get the `.mmdb` file.
2. Upload it as `includes/user_tracking/country.mmdb` under your store's folder (create the folder), or anywhere else and set Country Database File to its path.
3. Open Tools > User Tracking: each IP address shows its country.

Replace the file now and then; monthly is plenty. Private and unknown addresses show Unknown. Zen Cart's own `includes/.htaccess` blocks direct downloads of the file on servers that honor `.htaccess` (Apache, LiteSpeed). nginx ignores `.htaccess`; the data is public either way, but you can keep the file outside the web root and give its full path instead.
