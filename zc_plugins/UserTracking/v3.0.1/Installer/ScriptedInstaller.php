<?php
/**
 * User Tracking -- Plugin Manager installer.
 *
 * Limited to the API every supported release has (v1.5.8 -> v3.0.0):
 *
 *   - Zen Cart calls only executeInstall(), executeUninstall() and
 *     executeUpgrade() (v3.0.0 adds optional validate and pre hooks that
 *     older releases never call). Any other method here is a helper.
 *   - Returning false does not refuse an install; an errorContainer entry
 *     does. All checks run before anything is written: nothing rolls back.
 *   - executeUpgrade() takes an optional argument; v2.0.x passes none.
 *   - Database work goes through executeInstallerSql() or the queryFactory;
 *     the configuration helpers added in v2.0.1/v2.1.0 don't exist on v1.5.8
 *     (and 2.1+'s addConfigurationGroup() duplicates groups on upgrade).
 *
 * Every step is idempotent, so an upgrade is a re-run of the install.
 *
 * Moving from the old, non-encapsulated User Tracking (v1.3 -> v1.5.10):
 * the store's settings (same keys), admin menu entries (same page keys, so
 * admin profiles keep their access) and every recorded visit are kept. The
 * table is widened in place: IPv6 addresses, long host names, an id, a user
 * agent, an admin flag and indexes. The install is refused while the old
 * files are still on the server, and says which.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

// Guarded: on a version upgrade the old version's files may already have
// loaded this class from the other version folder ("Cannot redeclare class").
if (!class_exists('UserTrackingCore', false)) {
    require_once dirname(__DIR__) . '/shared/UserTrackingCore.php';
}

class ScriptedInstaller extends ScriptedInstallBase
{
    public const CONFIG_GROUP_TITLE = 'User Tracking';

    /** Titles v1.5.x gave the group; adopted and renamed. */
    public const LEGACY_GROUP_TITLES = ['User Tracking Config', 'User Tracking'];

    /** plugin_control.unique_key: the zc_plugins folder name. */
    public const PLUGIN_KEY = 'UserTracking';

    /** The page keys v1.5.x registered, kept so admin profiles keep their access. */
    public const PAGE_TOOLS = 'UserTracking';
    public const PAGE_CONFIG = 'UserTrackingConfig';

    /** Keys v1.5.x used that this version doesn't (its own version checker, a misnamed key). */
    public const RETIRED_KEYS = ['CONFIG_USER_TRACKING_VERSION', 'USER_TRACKING_PLUGIN_CHECK', 'CONFIG_USER_TRACKING_USER_BAD_SEARCH_WORDS'];

    /** Columns that prove an existing user_tracking table is this plugin's (any version). */
    public const OWNERSHIP = ['session_id', 'ip_address', 'time_entry', 'last_page_url', 'page_desc'];

    protected function executeInstall()
    {
        UserTrackingCore::defineTables();

        // 1. Refusals, before anything is written.
        $legacy = UserTrackingCore::legacyFilesPresent(DIR_FS_CATALOG, DIR_FS_ADMIN);
        if ($legacy !== []) {
            $this->errorContainer->addError(
                0,
                'User Tracking was not installed: files from the old (v1.5.x) User Tracking are still on the server. '
                . 'Both copies would record every visit. Delete these, then install again (your settings and visit '
                . 'history are kept): ' . implode(', ', array_map(static function ($f) {
                    return htmlspecialchars($f, ENT_QUOTES, 'UTF-8');
                }, $legacy)),
                true
            );
            return false;
        }
        if ($this->utForeignTable()) {
            $this->errorContainer->addError(
                0,
                'User Tracking was not installed: the database already has a table named "' . TABLE_USER_TRACKING
                . '" that belongs to something else. Rename or remove that table, then install again.',
                true
            );
            return false;
        }

        // 2. Table: create, or bring an older one up to date.
        if (!$this->utTableExists()) {
            if (!$this->utCreateTable()) {
                return false;
            }
        } elseif (!$this->utUpgradeTable()) {
            return false;
        }

        // 3. Settings.
        $groupId = $this->utGetOrCreateConfigGroup();
        if ($groupId === 0) {
            return false;
        }
        if (!$this->utAddConfigurationKeys($groupId)) {
            return false;
        }
        $this->utMigrateValues();

        // 4. Menus.
        $this->utRegisterAdminPages($groupId);

        $this->utLog('User Tracking: installed/upgraded.');
        $this->utRefreshPluginDescription();
        return true;
    }

    protected function executeUpgrade($oldVersion = null)
    {
        return $this->executeInstall();
    }

    protected function executeUninstall()
    {
        UserTrackingCore::defineTables();
        zen_deregister_admin_pages([self::PAGE_TOOLS, self::PAGE_CONFIG]);

        $deleteData = $this->utExistingValue('USER_TRACKING_DELETE_ON_UNINSTALL') === 'true';
        if ($deleteData && $this->utTableExists() && !$this->utForeignTable()) {
            $this->executeInstallerSql("DROP TABLE IF EXISTS " . TABLE_USER_TRACKING);
        }

        $groupId = $this->utGetConfigGroupId();
        if ($groupId > 0) {
            $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_group_id = " . $groupId);
            $this->executeInstallerSql("DELETE FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = " . $groupId);
        }
        // Strays outside the group, by name: this plugin's keys only, never an add-on's.
        $ours = array_merge(array_map(static function ($k) {
            return $k['key'];
        }, $this->utConfigurationKeys()), self::RETIRED_KEYS);
        $this->executeInstallerSql(
            "DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key IN ('" . implode("', '", $ours) . "')"
        );

        $this->utLog('User Tracking: uninstalled' . ($deleteData ? ', visit records deleted.' : ', visit records kept.'));
        $this->utRefreshPluginDescription();
        return true;
    }

    /**
     * Save the manifest's description again, now that the Settings page has
     * been registered (install, upgrade) or removed (uninstall). v1.5.8, v2.0
     * and v2.1 store plugin_control.description only when Plugin Manager first
     * sees the plugin; v2.2+ re-read the manifest on every visit anyway.
     */
    protected function utRefreshPluginDescription(): bool
    {
        if (!defined('TABLE_PLUGIN_CONTROL')) {
            return true;
        }
        $manifest = require dirname(__DIR__) . '/manifest.php';
        if (!is_array($manifest) || !isset($manifest['pluginDescription'])) {
            return true;
        }
        return $this->executeInstallerSql(
            "UPDATE " . TABLE_PLUGIN_CONTROL . "
                SET description = '" . $this->dbConn->prepare_input($manifest['pluginDescription']) . "'
              WHERE unique_key = '" . $this->dbConn->prepare_input(self::PLUGIN_KEY) . "'
              LIMIT 1"
        ) !== false;
    }

    /* ----------------------------------------------------------------- *
     * Table
     * ----------------------------------------------------------------- */

    protected function utTableExists(): bool
    {
        $r = UserTrackingCore::fresh($this->dbConn, "SHOW TABLES LIKE '" . $this->dbConn->prepare_input(TABLE_USER_TRACKING) . "'");
        return !$r->EOF;
    }

    /**
     * @return array column name => lower-cased type without integer display
     *               widths, plus " null" when the column allows NULL (every
     *               target column is NOT NULL, so that counts as a difference)
     */
    protected function utColumns(): array
    {
        $columns = [];
        $c = UserTrackingCore::fresh($this->dbConn, "SHOW COLUMNS FROM " . TABLE_USER_TRACKING);
        while (!$c->EOF) {
            $columns[$c->fields['Field']] = self::normalizeType((string)$c->fields['Type'])
                . (strtoupper((string)$c->fields['Null']) === 'YES' ? ' null' : '');
            $c->MoveNext();
        }
        return $columns;
    }

    /** "int(10) unsigned" and MySQL 8's "int unsigned" are the same type. */
    public static function normalizeType(string $type): string
    {
        return (string)preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', strtolower(trim($type)));
    }

    protected function utForeignTable(): bool
    {
        if (!$this->utTableExists()) {
            return false;
        }
        return array_diff(self::OWNERSHIP, array_keys($this->utColumns())) !== [];
    }

    /**
     * The target shape. A new install creates exactly this; an older table
     * is altered toward it, one difference at a time.
     *
     * @return array column => [definition, normalized type]
     */
    public static function columnSpec(): array
    {
        return [
            'customer_id' => ['int(11) NOT NULL DEFAULT 0', 'int'],
            'full_name' => ["varchar(64) NOT NULL DEFAULT ''", 'varchar(64)'],
            'session_id' => ["varchar(128) NOT NULL DEFAULT ''", 'varchar(128)'],
            'ip_address' => ["varchar(45) NOT NULL DEFAULT ''", 'varchar(45)'],
            'time_entry' => ['int(10) unsigned NOT NULL DEFAULT 0', 'int unsigned'],
            'time_last_click' => ['int(10) unsigned NOT NULL DEFAULT 0', 'int unsigned'],
            'last_page_url' => ["varchar(255) NOT NULL DEFAULT ''", 'varchar(255)'],
            'referer_url' => ["varchar(255) NOT NULL DEFAULT ''", 'varchar(255)'],
            'page_desc' => ["varchar(64) NOT NULL DEFAULT ''", 'varchar(64)'],
            'customers_host_address' => ["varchar(255) NOT NULL DEFAULT ''", 'varchar(255)'],
            'user_agent' => ["varchar(255) NOT NULL DEFAULT ''", 'varchar(255)'],
            'is_admin' => ['tinyint(1) NOT NULL DEFAULT 0', 'tinyint'],
        ];
    }

    /** @return array index name => column */
    public static function indexSpec(): array
    {
        return [
            'idx_ut_time_entry' => 'time_entry',
            'idx_ut_session_id' => 'session_id',
            'idx_ut_ip_address' => 'ip_address',
        ];
    }

    protected function utCreateTable(): bool
    {
        $lines = ['tracking_id int(10) unsigned NOT NULL AUTO_INCREMENT'];
        foreach (self::columnSpec() as $column => $spec) {
            $lines[] = $column . ' ' . $spec[0];
        }
        $lines[] = 'PRIMARY KEY (tracking_id)';
        foreach (self::indexSpec() as $index => $column) {
            $lines[] = 'KEY ' . $index . ' (' . $column . ')';
        }
        return $this->executeInstallerSql(
            "CREATE TABLE IF NOT EXISTS " . TABLE_USER_TRACKING . " (\n  " . implode(",\n  ", $lines) . "\n)"
        ) !== false;
    }

    /**
     * Bring a v1.x table (no id, varchar timestamps, 15-character IPs, MyISAM)
     * or an earlier v3.x table up to the current shape, keeping every row. Only
     * what differs is altered, so an up-to-date table is left alone.
     */
    protected function utUpgradeTable(): bool
    {
        $t = TABLE_USER_TRACKING;
        $columns = $this->utColumns();
        $spec = self::columnSpec();

        // Values strict mode would refuse to convert: empty timestamps, NULL ids.
        foreach (['time_entry', 'time_last_click'] as $column) {
            if (isset($columns[$column]) && $columns[$column] !== $spec[$column][1]) {
                if ($this->executeInstallerSql("UPDATE " . $t . " SET " . $column . " = '0' WHERE " . $column . " IS NULL OR TRIM(" . $column . ") = '' OR " . $column . " NOT REGEXP '^[0-9]+$'") === false) {
                    return false;
                }
            }
        }
        foreach ($spec as $column => $def) {
            if (isset($columns[$column]) && strpos($def[0], 'NOT NULL') !== false) {
                $default = strpos($def[1], 'varchar') === 0 ? "''" : '0';
                if ($this->executeInstallerSql("UPDATE " . $t . " SET " . $column . " = " . $default . " WHERE " . $column . " IS NULL") === false) {
                    return false;
                }
            }
        }

        $addingAdminFlag = !isset($columns['is_admin']);
        $alter = [];
        if (!isset($columns['tracking_id'])) {
            $alter[] = $this->utHasPrimaryKey()
                ? 'ADD tracking_id int(10) unsigned NOT NULL AUTO_INCREMENT FIRST, ADD UNIQUE KEY idx_ut_tracking_id (tracking_id)'
                : 'ADD tracking_id int(10) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST';
        }
        foreach ($spec as $column => $def) {
            if (!isset($columns[$column])) {
                $alter[] = 'ADD ' . $column . ' ' . $def[0];
            } elseif ($columns[$column] !== $def[1]) {
                $alter[] = 'MODIFY ' . $column . ' ' . $def[0];
            }
        }
        $indexes = $this->utIndexes();
        foreach (self::indexSpec() as $index => $column) {
            if (!in_array($column, $indexes, true)) {
                $alter[] = 'ADD KEY ' . $index . ' (' . $column . ')';
            }
        }
        if ($alter !== [] && $this->utEngine() === 'myisam') {
            // The table is rebuilt for the ALTER anyway; InnoDB stops a purge
            // from locking the whole table against every storefront insert.
            $alter[] = 'ENGINE=InnoDB';
        }
        if ($alter === []) {
            return true;
        }
        if ($this->executeInstallerSql("ALTER TABLE " . $t . " " . implode(', ', $alter)) === false) {
            return false;
        }
        if ($addingAdminFlag) {
            $this->utFlagLegacyAdminRows();
        }
        return true;
    }

    /**
     * v1.x recorded admin clicks like a customer's: the admin's id in
     * customer_id (so it would link to that customer) and, often, the literal
     * "admin_ip_address" as the host. Mark them by the admin folder in the
     * address, or by that marker, once, when the admin flag is first added.
     */
    protected function utFlagLegacyAdminRows(): void
    {
        $t = TABLE_USER_TRACKING;
        $where = ["customers_host_address = 'admin_ip_address'"];
        if (defined('DIR_WS_ADMIN') && DIR_WS_ADMIN !== '' && DIR_WS_ADMIN !== '/') {
            // LIKE wildcards in a folder name are literal characters here.
            $like = addcslashes((string)DIR_WS_ADMIN, "%_\\");
            $where[] = "last_page_url LIKE '" . $this->dbConn->prepare_input($like) . "%'";
        }
        $this->executeInstallerSql("UPDATE " . $t . " SET is_admin = 1 WHERE " . implode(' OR ', $where));
        $this->executeInstallerSql("UPDATE " . $t . " SET customers_host_address = '' WHERE customers_host_address = 'admin_ip_address'");
    }

    protected function utHasPrimaryKey(): bool
    {
        $k = UserTrackingCore::fresh($this->dbConn, "SHOW KEYS FROM " . TABLE_USER_TRACKING . " WHERE Key_name = 'PRIMARY'");
        return !$k->EOF;
    }

    /** @return string[] the columns that lead an index */
    protected function utIndexes(): array
    {
        $first = [];
        $k = UserTrackingCore::fresh($this->dbConn, "SHOW KEYS FROM " . TABLE_USER_TRACKING);
        while (!$k->EOF) {
            if ((int)$k->fields['Seq_in_index'] === 1) {
                $first[] = (string)$k->fields['Column_name'];
            }
            $k->MoveNext();
        }
        return $first;
    }

    protected function utEngine(): string
    {
        $s = UserTrackingCore::fresh($this->dbConn, "SHOW TABLE STATUS LIKE '" . $this->dbConn->prepare_input(TABLE_USER_TRACKING) . "'");
        return $s->EOF ? '' : strtolower((string)$s->fields['Engine']);
    }

    /* ----------------------------------------------------------------- *
     * Configuration
     * ----------------------------------------------------------------- */

    public function utConfigurationKeys(): array
    {
        $yesNo = "zen_cfg_select_option(array('true', 'false'), ";
        return [
            ['key' => 'ZEN_CONFIG_USER_TRACKING', 'title' => 'Record Storefront Visits?', 'value' => 'true', 'sort_order' => 10, 'set_function' => $yesNo,
             'description' => 'Record every storefront page view? Turn off to stop recording without losing what has been recorded.'],
            ['key' => 'ADMIN_CONFIG_USER_TRACKING', 'title' => 'Record Admin Clicks?', 'value' => 'true', 'sort_order' => 20, 'set_function' => $yesNo,
             'description' => 'Record admin page views too? They show in Tools > User Tracking marked Admin, and can be hidden there.'],
            ['key' => 'CONFIG_USER_TRACKING_EXCLUDED', 'title' => 'Exclude These IP Addresses', 'value' => '', 'sort_order' => 30, 'set_function' => '',
             'description' => 'IP addresses that are never recorded, separated by commas: yours, your staff\'s, your testers\'. IPv6 addresses work too.'],
            ['key' => 'CONFIG_USER_TRACKING_TRACK_TYPE_RECORD', 'title' => 'Visits to Record', 'value' => '1', 'sort_order' => 40, 'set_function' => "zen_cfg_select_option(array('1', '2', '3'), ",
             'description' => 'Which storefront views to record:<br>1 - every visitor, spiders included<br>2 - only visitors whose session has started<br>3 - everyone except spiders<br><br>Zen Cart spots spiders only when Configuration > Sessions > Prevent Spider Sessions is True and Force Cookie Use is False; otherwise 3 records spiders too.<br><br>With Force Cookie Use on, no visitor has a session on their first page (Zen Cart is still testing the cookie), so 2 misses that first click and its referrer, and never records spiders, which don\'t return the cookie.'],
            ['key' => 'ZEN_CONFIG_SHOW_USER_TRACKING_CATEGORY', 'title' => 'Show the Category With a Product?', 'value' => 'true', 'sort_order' => 50, 'set_function' => $yesNo,
             'description' => 'Record a product view as "Category - Product" rather than just the product name.'],
            ['key' => 'CONFIG_USER_TRACKING_USER_FILTER_WORDS', 'title' => 'Filter Words', 'value' => 'union+select,union%20select,%3Cscript,..%2F,etc/passwd', 'sort_order' => 60, 'set_function' => '',
             'description' => 'Text that marks a visit when it appears in the address of a page the visitor opened, separated by commas. Tools > User Tracking can then show only those visits, or hide them. The defaults catch common attack probes in search and page addresses.<br><br>Only pages Zen Cart actually shows are recorded: an address that redirects to Page Not Found, or a file outside Zen Cart such as wp-login.php, is never seen here.'],
            ['key' => 'CONFIG_USER_TRACKING_SESSION_LIMIT', 'title' => 'Sessions Listed per Day', 'value' => '50', 'sort_order' => 70, 'set_function' => '',
             'description' => 'The most sessions Tools > User Tracking lists for one day, most recent first.'],
            ['key' => 'USER_TRACKING_WHOIS_URL', 'title' => 'WHOIS Link', 'value' => UserTrackingCore::DEFAULT_WHOIS_URL, 'sort_order' => 80, 'set_function' => '',
             'description' => 'Each IP address in Tools > User Tracking links here, with the address added to the end. Leave empty for no link.'],
            ['key' => 'USER_TRACKING_GEOIP_FILE', 'title' => 'Country Database File', 'value' => 'includes/user_tracking/country.mmdb', 'sort_order' => 90, 'set_function' => '',
             'description' => 'A MaxMind DB (.mmdb) country database, as a path from your store\'s folder (or a full server path). Free ones: DB-IP "IP to Country Lite" (no account) or MaxMind GeoLite2 Country (free account). See the ReadMe, Showing Countries. Leave empty to show no countries.'],
            ['key' => 'CONFIG_USER_TRACKING_ADMIN_CAN_DELETE', 'title' => 'Allow Every Delete?', 'value' => 'true', 'sort_order' => 100, 'set_function' => $yesNo,
             'description' => 'Allow every delete on Tools > User Tracking? When true, the three settings below are ignored.'],
            ['key' => 'CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_RECORDS', 'title' => 'Allow Purge Old Records?', 'value' => 'false', 'sort_order' => 110, 'set_function' => $yesNo,
             'description' => 'When the setting above is false: allow Purge Old Records?'],
            ['key' => 'CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_SESSIONS', 'title' => 'Allow Deleting a Session?', 'value' => 'false', 'sort_order' => 120, 'set_function' => $yesNo,
             'description' => 'When the setting above is false: allow deleting one session?'],
            ['key' => 'CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_IP', 'title' => 'Allow Deleting Excluded IP Records?', 'value' => 'false', 'sort_order' => 130, 'set_function' => $yesNo,
             'description' => 'When the setting above is false: allow deleting everything recorded from the excluded IP addresses?'],
            ['key' => 'CONFIG_USER_TRACKING_PURGE_NUMBER', 'title' => 'Keep Records For (Number)', 'value' => '3', 'sort_order' => 140, 'set_function' => '',
             'description' => 'How much history to keep, with the unit below: 3 and days keeps three days. Older records go when you click Purge Old Records, or by themselves when Purge Automatically? is true.'],
            ['key' => 'CONFIG_USER_TRACKING_PURGE_UNITS', 'title' => 'Keep Records For (Unit)', 'value' => '1440', 'sort_order' => 150, 'set_function' => "zen_cfg_select_option(array('60', '1440', '10080', '43200'), ",
             'description' => 'The unit for the number above:<br>60 - hours<br>1440 - days<br>10080 - weeks<br>43200 - months (30 days)'],
            ['key' => 'USER_TRACKING_AUTO_PURGE', 'title' => 'Purge Automatically?', 'value' => 'false', 'sort_order' => 160, 'set_function' => $yesNo,
             'description' => 'When true, records older than the purge period are deleted as visitors browse (about one page view in a hundred does it), so the table can\'t grow without limit. No cron job needed.'],
            ['key' => 'USER_TRACKING_DELETE_ON_UNINSTALL', 'title' => 'Delete Visit Records on Uninstall?', 'value' => 'false', 'sort_order' => 900, 'set_function' => $yesNo,
             'description' => 'When false, uninstalling keeps the recorded visits, so a re-install (or a move to a later version) picks up where it left off.'],
        ];
    }

    protected function utAddConfigurationKeys(int $groupId): bool
    {
        $db = $this->dbConn;
        foreach ($this->utConfigurationKeys() as $key) {
            $setFunction = $key['set_function'] === '' ? 'NULL' : "'" . $db->prepare_input($key['set_function']) . "'";
            $ok = $this->executeInstallerSql(
                "INSERT IGNORE INTO " . TABLE_CONFIGURATION . "
                    (configuration_title, configuration_key, configuration_value, configuration_description,
                     configuration_group_id, sort_order, date_added, use_function, set_function)
                 VALUES
                    ('" . $db->prepare_input($key['title']) . "', '" . $db->prepare_input($key['key']) . "',
                     '" . $db->prepare_input($key['value']) . "', '" . $db->prepare_input($key['description']) . "',
                     " . $groupId . ", " . (int)$key['sort_order'] . ", now(), NULL, " . $setFunction . ")"
            );
            if ($ok === false) {
                return false;
            }
            // The value belongs to the owner and survives; the wording, order,
            // group and input type belong to the plugin. v1.5.5's installer
            // filed the filter-words key under group 0, which this also fixes.
            $ok = $this->executeInstallerSql(
                "UPDATE " . TABLE_CONFIGURATION . "
                    SET configuration_title = '" . $db->prepare_input($key['title']) . "',
                        configuration_description = '" . $db->prepare_input($key['description']) . "',
                        configuration_group_id = " . $groupId . ",
                        sort_order = " . (int)$key['sort_order'] . ",
                        set_function = " . $setFunction . "
                  WHERE configuration_key = '" . $db->prepare_input($key['key']) . "'
                  LIMIT 1"
            );
            if ($ok === false) {
                return false;
            }
        }
        $this->executeInstallerSql(
            "DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key IN ('" . implode("', '", self::RETIRED_KEYS) . "')"
        );
        return true;
    }

    /** v1.5.x defaults that were placeholders or dead links; changed only if the owner never changed them. */
    protected function utMigrateValues(): void
    {
        $db = $this->dbConn;
        $this->executeInstallerSql(
            "UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '" . $db->prepare_input(UserTrackingCore::DEFAULT_WHOIS_URL) . "'"
            . " WHERE configuration_key = 'USER_TRACKING_WHOIS_URL' AND configuration_value = '" . $db->prepare_input(UserTrackingCore::LEGACY_WHOIS_URL) . "'"
        );
        $this->executeInstallerSql(
            "UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = ''"
            . " WHERE configuration_key = 'CONFIG_USER_TRACKING_EXCLUDED' AND TRIM(configuration_value) = 'your IP'"
        );
    }

    protected function utExistingValue(string $key): string
    {
        $r = UserTrackingCore::fresh(
            $this->dbConn,
            "SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = '" . $this->dbConn->prepare_input($key) . "' LIMIT 1"
        );
        return $r->EOF ? '' : (string)$r->fields['configuration_value'];
    }

    /**
     * This plugin's group: the one its keys already sit in (v1.5.x or an
     * earlier v3.x), else one with a title v1.5.x used, else none (0).
     */
    protected function utGetConfigGroupId(): int
    {
        $r = UserTrackingCore::fresh(
            $this->dbConn,
            "SELECT configuration_group_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('ZEN_CONFIG_USER_TRACKING', 'CONFIG_USER_TRACKING_VERSION', 'CONFIG_USER_TRACKING_SESSION_LIMIT')"
            . " AND configuration_group_id > 0 ORDER BY configuration_group_id LIMIT 1"
        );
        if (!$r->EOF) {
            $id = (int)$r->fields['configuration_group_id'];
            $g = UserTrackingCore::fresh($this->dbConn, "SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = " . $id);
            if (!$g->EOF) {
                return $id;
            }
        }
        foreach (self::LEGACY_GROUP_TITLES as $title) {
            $g = UserTrackingCore::fresh(
                $this->dbConn,
                "SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_title = '" . $this->dbConn->prepare_input($title) . "' LIMIT 1"
            );
            if (!$g->EOF) {
                return (int)$g->fields['configuration_group_id'];
            }
        }
        return 0;
    }

    protected function utGetOrCreateConfigGroup(): int
    {
        $db = $this->dbConn;
        $id = $this->utGetConfigGroupId();
        if ($id > 0) {
            $this->executeInstallerSql(
                "UPDATE " . TABLE_CONFIGURATION_GROUP . "
                    SET configuration_group_title = '" . $db->prepare_input(self::CONFIG_GROUP_TITLE) . "',
                        configuration_group_description = 'Record and review storefront visits, click by click.',
                        visible = 1
                  WHERE configuration_group_id = " . $id . " LIMIT 1"
            );
            return $id;
        }
        $ok = $this->executeInstallerSql(
            "INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
                (configuration_group_title, configuration_group_description, sort_order, visible)
             VALUES ('" . $db->prepare_input(self::CONFIG_GROUP_TITLE) . "',
                     'Record and review storefront visits, click by click.', 0, 1)"
        );
        if ($ok === false) {
            return 0;
        }
        $id = $this->utGetConfigGroupId();
        if ($id > 0) {
            $this->executeInstallerSql(
                "UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = " . $id . " WHERE configuration_group_id = " . $id . " LIMIT 1"
            );
        }
        return $id;
    }

    /**
     * Configuration > User Tracking and Tools > User Tracking. The v1.5.x page
     * keys are re-registered, not renamed: admin_pages_to_profiles refers to
     * them, so limited admin profiles keep their access across the move.
     */
    protected function utRegisterAdminPages(int $groupId): void
    {
        zen_deregister_admin_pages([self::PAGE_TOOLS, self::PAGE_CONFIG]);
        zen_register_admin_page(self::PAGE_CONFIG, 'BOX_TOOLS_USER_TRACKING_CONFIG', 'FILENAME_CONFIGURATION', 'gID=' . $groupId, 'configuration', 'Y', $groupId);
        zen_register_admin_page(self::PAGE_TOOLS, 'BOX_TOOLS_USER_TRACKING', 'FILENAME_USER_TRACKING', '', 'tools', 'Y', $groupId);
    }

    protected function utLog(string $message): void
    {
        if (function_exists('zen_record_admin_activity')) {
            zen_record_admin_activity($message, 'info');
        }
    }
}
