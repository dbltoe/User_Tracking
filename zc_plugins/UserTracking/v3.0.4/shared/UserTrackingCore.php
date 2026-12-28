<?php
/**
 * User Tracking -- the logic both sides share.
 *
 * Plain PHP 7.4 -> 8.5: no enums, readonly, typed class constants, constructor
 * promotion or `new` in initializers, so one file parses on every PHP that a
 * supported Zen Cart release (1.5.8 -> 3.0.0) runs on.
 *
 * Nothing here runs on load. The storefront observer, the admin observer, the
 * admin page and the installer each require this file behind a class_exists()
 * guard: during a Plugin Manager upgrade the old version's copy may already be
 * loaded from the other version folder.
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

class UserTrackingCore
{
    /** Column widths of the user_tracking table; values are cut to fit before insert. */
    public const MAX_URL = 255;
    public const MAX_HOST = 255;
    public const MAX_AGENT = 255;
    public const MAX_NAME = 64;
    public const MAX_DESC = 64;
    public const MAX_SESSION = 128;
    public const MAX_IP = 45;

    /** One page view in this many runs a retention purge, when Purge Automatically? is on. */
    public const AUTO_PURGE_ODDS = 100;

    /** The prefix that groups a session-less visit (a spider, usually) by IP in the admin list. */
    public const NO_SESSION_PREFIX = 'nosession:';

    /** The logs-folder note of a visit that couldn't be recorded, and how often it may be rewritten. */
    public const STORAGE_NOTE = 'user_tracking_storage_error.log';
    public const STORAGE_NOTE_SECONDS = 600;

    /** The old WHOIS default, dead for years; an upgrade replaces it only if the owner never changed it. */
    public const LEGACY_WHOIS_URL = 'http://www.dnsstuff.com/tools/whois.ch?ip=';
    public const DEFAULT_WHOIS_URL = 'https://www.whois.com/whois/';

    /**
     * Files of the old, non-encapsulated User Tracking (v1.3 -> v1.5.10). While
     * any of these remain, both copies would record every click and the old
     * admin page would answer for cmd=user_tracking, so the installer refuses.
     * Paths are relative to the store root (catalog) or the admin folder.
     */
    public const LEGACY_CATALOG_FILES = [
        'includes/auto_loaders/config.user_tracking.php',
        'includes/classes/observers/class.user_tracking.php',
        'includes/extra_datafiles/user_tracking_database_tables.php',
        'includes/functions/extra_functions/user_tracking.php',
    ];
    public const LEGACY_ADMIN_FILES = [
        'user_tracking.php',
        'user_tracking_config.php',
        'includes/auto_loaders/config.user_tracking.php',
        'includes/auto_loaders/config.user_tracking_install.php',
        'includes/init_includes/init_user_tracking.php',
        'includes/classes/box_ut.php',
        'includes/classes/table_block_ut.php',
        'includes/classes/class.user_tracking.php',
        'includes/extra_datafiles/user_tracking_database_tables.php',
        'includes/functions/extra_functions/user_tracking.php',
        'includes/languages/english/user_tracking.php',
        'includes/languages/english/extra_definitions/user_tracking.php',
        'includes/languages/farsi/user_tracking.php',
        'includes/languages/farsi/extra_definitions/user_tracking.php',
        'includes/installers/user_tracking',
        'includes/geoip.inc',
    ];

    public static function defineTables(): void
    {
        if (!defined('TABLE_USER_TRACKING')) {
            define('TABLE_USER_TRACKING', DB_PREFIX . 'user_tracking');
        }
    }

    /**
     * A configuration value, or $default when the key isn't defined (during
     * install, or a key a later release added). zen_config() would do this but
     * is v3.0.0 only.
     *
     * @param mixed $default
     * @return mixed
     */
    public static function setting(string $key, $default = '')
    {
        return defined($key) ? constant($key) : $default;
    }

    public static function isOn(string $key): bool
    {
        return self::setting($key, 'false') === 'true';
    }

    /**
     * The IP addresses that are never recorded. The old default value "your IP"
     * was a placeholder, not an address.
     *
     * @return string[]
     */
    public static function excludedIps(string $list): array
    {
        $ips = [];
        $list = (string)preg_replace('/\byour\s+IP\b/i', '', $list);
        foreach (preg_split('/[\s,]+/', $list) ?: [] as $ip) {
            $ip = trim($ip);
            if ($ip !== '') {
                $ips[] = $ip;
            }
        }
        return array_values(array_unique($ips));
    }

    /** @return string[] */
    public static function filterWords(string $list): array
    {
        $words = [];
        foreach (explode(',', $list) as $word) {
            $word = trim($word);
            if ($word !== '') {
                $words[] = $word;
            }
        }
        return $words;
    }

    /** True when a URL contains any of the owner's filter words (case-insensitive). */
    public static function matchesFilterWord(string $url, array $words): bool
    {
        foreach ($words as $word) {
            if ($word !== '' && stripos($url, $word) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * The visitor's address: core's zen_get_ip_address() where it's loaded
     * (it honors TRUSTED_PROXIES on the releases that have it), else
     * REMOTE_ADDR. Either way only characters an IPv4/IPv6 address can hold.
     */
    public static function visitorIp(): string
    {
        $ip = function_exists('zen_get_ip_address') ? (string)zen_get_ip_address() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        // Older releases can hand back a proxy list ("client, proxy"): the client is first.
        $ip = trim(explode(',', $ip)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
        // Not an address: keep what could be part of one, so it's still visible, and nothing else.
        $ip = preg_replace('~[^a-fA-F0-9.:]~', '', $ip);
        return self::cut((string)$ip, self::MAX_IP);
    }

    /**
     * Whether this storefront view is recorded, given Type of User Interaction
     * to Record: 1 everyone, 2 only visitors with a session, 3 everyone except
     * spiders. Any other value counts as 1, as it always did.
     */
    public static function shouldRecordStorefront(string $type, bool $sessionStarted, bool $isSpider): bool
    {
        if ($type === '2') {
            return $sessionStarted;
        }
        if ($type === '3') {
            return !$isSpider;
        }
        return true;
    }

    /** Seconds kept by Purge this Number x Purge Units (units are minutes). */
    public static function retentionSeconds($number, $units): int
    {
        $number = (int)$number;
        $units = (int)$units;
        if ($number <= 0 || $units <= 0) {
            return 0;
        }
        return $number * $units * 60;
    }

    /** The cutoff for a purge, or 0 when the retention settings make no sense (then nothing is purged). */
    public static function purgeCutoff(int $now): int
    {
        $keep = self::retentionSeconds(self::setting('CONFIG_USER_TRACKING_PURGE_NUMBER', 0), self::setting('CONFIG_USER_TRACKING_PURGE_UNITS', 0));
        return $keep > 0 ? $now - $keep : 0;
    }

    /**
     * Delete every record older than the retention period.
     *
     * @param queryFactory $db
     */
    public static function purge($db, int $now): int
    {
        $cutoff = self::purgeCutoff($now);
        if ($cutoff <= 0) {
            return 0;
        }
        self::defineTables();
        $db->Execute("DELETE FROM " . TABLE_USER_TRACKING . " WHERE time_entry < " . (int)$cutoff);
        return method_exists($db, 'affectedRows') ? (int)$db->affectedRows() : 0;
    }

    /**
     * Run recording work (the insert, the auto purge) so that a failed query
     * never costs anyone the page.
     *
     * Core's queryFactory answers an SQL error with "An Error occurred" and
     * die() through a fatal E_USER_ERROR, which no try/catch can stop, so a
     * damaged or outdated user_tracking table would cut off every storefront
     * page at the footer and every admin page, Plugin Manager included. For
     * this work that's switched off: a failed query just leaves its error
     * number, the work is abandoned, and storageFailed() notes it. Core's
     * own switch and error fields are put back afterwards.
     *
     * @param queryFactory $db
     * @return bool true when every query in $work succeeded
     */
    public static function failOpen($db, callable $work): bool
    {
        $die = $db->dieOnErrors;
        $number = $db->error_number;
        $text = $db->error_text;
        $db->dieOnErrors = false;
        $db->error_number = 0;
        $db->error_text = '';
        $failed = '';
        try {
            $work();
        } catch (\Throwable $e) {
            $failed = get_class($e) . ': ' . $e->getMessage();
        } finally {
            $db->dieOnErrors = $die;
        }
        if ($failed === '' && (int)$db->error_number !== 0) {
            $failed = 'MySQL error ' . (int)$db->error_number . ': ' . (string)$db->error_text;
        }
        $db->error_number = $number;
        $db->error_text = $text;
        if ($failed === '') {
            return true;
        }
        self::storageFailed($failed);
        return false;
    }

    /**
     * A visit couldn't be recorded: note it in the logs folder at most once
     * every 10 minutes, as one small file that's overwritten, never appended,
     * with one warning beside it. The visitor's own details are never written.
     */
    public static function storageFailed(string $detail): void
    {
        $file = self::storageNoteFile();
        if ($file === '') {
            return;
        }
        $written = is_file($file) ? filemtime($file) : false;
        if ($written !== false && $written > time() - self::STORAGE_NOTE_SECONDS) {
            return;
        }
        $note = date('Y-m-d H:i:s') . ' ' . self::cut((string)preg_replace('/\s+/', ' ', $detail), 300);
        @file_put_contents($file, $note . "\n", LOCK_EX);
        trigger_error(
            'User Tracking: a visit could not be recorded, so it was skipped and the page was served as normal. '
            . 'Repair the table in Modules, Plugin Manager, User Tracking: Uninstall, then Install (the recorded visits are kept '
            . 'unless Delete Visit Records on Uninstall? is true). ' . $note,
            E_USER_WARNING
        );
    }

    /** The note of the last visit that couldn't be recorded, in the logs folder; '' when there's no logs folder. */
    public static function storageNoteFile(): string
    {
        $dir = defined('DIR_FS_LOGS') ? rtrim((string)DIR_FS_LOGS, '/\\') : '';
        return ($dir !== '' && is_dir($dir)) ? $dir . '/' . self::STORAGE_NOTE : '';
    }

    /**
     * The insert-ready record, as $db->perform() takes it.
     *
     * The text is bound as 'stringIgnoreNull': core binds a 'string' that holds
     * the word NULL anywhere in it as SQL null, which these columns refuse.
     *
     * @param array $r  customer_id, full_name, session_id, ip_address, time,
     *                  last_page_url, referer_url, page_desc, host, user_agent, is_admin
     * @return array
     */
    public static function performArray(array $r): array
    {
        $time = (int)($r['time'] ?? time());
        return [
            ['fieldName' => 'customer_id', 'value' => (int)($r['customer_id'] ?? 0), 'type' => 'integer'],
            ['fieldName' => 'full_name', 'value' => self::cut((string)($r['full_name'] ?? ''), self::MAX_NAME), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'session_id', 'value' => self::cut((string)($r['session_id'] ?? ''), self::MAX_SESSION), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'ip_address', 'value' => self::cut((string)($r['ip_address'] ?? ''), self::MAX_IP), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'time_entry', 'value' => $time, 'type' => 'integer'],
            ['fieldName' => 'time_last_click', 'value' => $time, 'type' => 'integer'],
            ['fieldName' => 'last_page_url', 'value' => self::cut((string)($r['last_page_url'] ?? ''), self::MAX_URL), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'referer_url', 'value' => self::cut((string)($r['referer_url'] ?? ''), self::MAX_URL), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'page_desc', 'value' => self::cut((string)($r['page_desc'] ?? ''), self::MAX_DESC), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'customers_host_address', 'value' => self::cut((string)($r['host'] ?? ''), self::MAX_HOST), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'user_agent', 'value' => self::cut((string)($r['user_agent'] ?? ''), self::MAX_AGENT), 'type' => 'stringIgnoreNull'],
            ['fieldName' => 'is_admin', 'value' => empty($r['is_admin']) ? 0 : 1, 'type' => 'integer'],
        ];
    }

    /** Cut to $max characters without splitting a UTF-8 character. */
    public static function cut(string $s, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($s, 0, $max, 'UTF-8');
        }
        // No mbstring: count characters with PCRE's UTF-8 mode instead.
        if (preg_match('/^.{0,' . max(0, $max) . '}/us', $s, $m) === 1) {
            return $m[0];
        }
        // Not valid UTF-8 at all: bytes are the best there is.
        return strlen($s) > $max ? substr($s, 0, $max) : $s;
    }

    /**
     * The key the admin list groups clicks by: the session, or for a visit
     * with no session (a spider) its IP address, so two spiders don't merge.
     */
    public static function groupKey(string $sessionId, string $ip): string
    {
        return $sessionId !== '' ? $sessionId : self::NO_SESSION_PREFIX . $ip;
    }

    /** [session_id, ip_address] back out of a group key. */
    public static function splitGroupKey(string $key): array
    {
        if (strpos($key, self::NO_SESSION_PREFIX) === 0) {
            return ['', substr($key, strlen(self::NO_SESSION_PREFIX))];
        }
        return [$key, ''];
    }

    /** "01:02:03" for a number of seconds (hours may exceed 24). */
    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * A regional-indicator flag ("🇺🇸") for a two-letter country code: no
     * image files to ship. Browsers without flag glyphs (Windows) show the two
     * letters instead, which still reads.
     */
    public static function flag(string $isoCode): string
    {
        $isoCode = strtoupper($isoCode);
        if (!preg_match('/^[A-Z]{2}$/', $isoCode)) {
            return '';
        }
        $out = '';
        foreach (str_split($isoCode) as $letter) {
            // U+1F1E6..U+1F1FF, always four UTF-8 bytes; encoded by hand so
            // neither mbstring nor intl is needed.
            $cp = 0x1F1E6 + ord($letter) - 65;
            $out .= chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F))
                . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        return $out;
    }

    /**
     * The legacy files still present.
     *
     * @return string[] paths as the store owner sees them
     */
    public static function legacyFilesPresent(string $catalogRoot, string $adminRoot, string $adminLabel = 'YOUR_ADMIN/'): array
    {
        $found = [];
        foreach (self::LEGACY_CATALOG_FILES as $rel) {
            if (file_exists(rtrim($catalogRoot, '/\\') . '/' . $rel)) {
                $found[] = $rel;
            }
        }
        foreach (self::LEGACY_ADMIN_FILES as $rel) {
            if (file_exists(rtrim($adminRoot, '/\\') . '/' . $rel)) {
                $found[] = $adminLabel . $rel;
            }
        }
        return $found;
    }

    /**
     * Run a SELECT past the storefront query cache: read-after-write in the
     * same request (installer, purge counts) needs fresh rows.
     *
     * @param queryFactory $db
     * @return queryFactoryResult
     */
    public static function fresh($db, string $sql)
    {
        return $db->Execute($sql, false, false, 0, true);
    }
}
