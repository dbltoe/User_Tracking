# Installing User Tracking

## New install

1. Back up your database.
2. Upload the `zc_plugins/UserTracking` folder into your store's `zc_plugins` folder.
3. In the admin, go to **Modules > Plugin Manager**, select **User Tracking** and click **Install**.
4. Open **Configuration > User Tracking** (or the **Settings** button in Plugin Manager) and put your own IP address in **Exclude These IP Addresses**.
5. Optional: add a country database. See [CONFIGURATION.md](CONFIGURATION.md#showing-countries).
6. Browse your store, then open **Tools > User Tracking**.

## Moving from v1.5.x

Your settings, admin menu entries and recorded visits carry over. The visits table is altered in place, which can take a minute on a large table.

1. Back up your database.
2. Delete the old files. `YOUR_ADMIN` is your admin folder's name.

   ```
   includes/auto_loaders/config.user_tracking.php
   includes/classes/observers/class.user_tracking.php
   includes/extra_datafiles/user_tracking_database_tables.php
   includes/functions/extra_functions/user_tracking.php        (very old versions)
   YOUR_ADMIN/user_tracking.php
   YOUR_ADMIN/user_tracking_config.php                         (very old versions)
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
   YOUR_ADMIN/includes/installers/user_tracking/               (the whole folder)
   YOUR_ADMIN/includes/geoip.inc
   YOUR_ADMIN/includes/GeoIP.dat
   YOUR_ADMIN/images/flags/                                    (if nothing else uses it)
   ```

3. Upload and install as for a new install. If Plugin Manager refuses and lists files, delete those and click Install again.

If you once added `NOTIFY_FOOTER_END` to your template or `NOTIFY_ADMIN_FOOTER_END` to the admin footer for an old Zen Cart, check the line isn't now there twice: Zen Cart 1.5.8 and later already have both.

## Uninstalling

**Modules > Plugin Manager > User Tracking > Un-Install** removes the settings and menu entries. The recorded visits stay unless **Delete Visit Records on Uninstall?** is true. Then delete `zc_plugins/UserTracking`, and the country file if you added one.
