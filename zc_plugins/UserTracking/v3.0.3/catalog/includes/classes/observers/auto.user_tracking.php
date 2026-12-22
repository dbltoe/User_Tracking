<?php
/**
 * User Tracking -- records each storefront page view.
 *
 * Found and constructed by core's init_observers.php (every release 1.5.8 ->
 * 3.0.0): the class name is camelize() of this file's name. It needs no
 * auto_loader entry, and must not have one (a second include is a "Cannot
 * redeclare class" fatal on every page).
 *
 * Listens to NOTIFY_FOOTER_END, fired at the end of tpl_main_page.php in
 * template_default and responsive_classic on every supported release. A
 * template whose own tpl_main_page.php dropped that line records nothing; the
 * readme says how to put it back.
 *
 * Hooks for add-ons (each fired through this observer, so attach to it or to
 * the global notifier):
 *   NOTIFY_USER_TRACKING_RECORD    $p1 = [], $p2 = &$record (array, edit freely),
 *                                  $p3 = &$skip (set true to record nothing)
 *   NOTIFY_USER_TRACKING_RECORDED  $p1 = ['record' => $record, 'id' => insert id]
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!class_exists('UserTrackingCore', false)) {
    require_once dirname(__DIR__, 4) . '/shared/UserTrackingCore.php';
}

class zcObserverUserTracking extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_FOOTER_END']);
    }

    /**
     * @param mixed $callingClass
     * @param string $notifier
     * @param mixed $currentPage
     */
    public function updateNotifyFooterEnd(&$callingClass, $notifier, $currentPage = null)
    {
        // Not installed yet (keys missing) or switched off.
        if (!defined('ZEN_CONFIG_USER_TRACKING') || ZEN_CONFIG_USER_TRACKING !== 'true') {
            return;
        }
        try {
            $this->record(is_string($currentPage) ? $currentPage : (string)($GLOBALS['current_page_base'] ?? ''));
        } catch (\Throwable $e) {
            // A tracking failure must never cost the shopper the page.
            trigger_error('User Tracking: ' . $e->getMessage(), E_USER_WARNING);
        }
    }

    protected function record(string $pageBase): void
    {
        global $db;

        $sessionStarted = !empty($GLOBALS['session_started']);
        $isSpider = !empty($GLOBALS['spider_flag']);
        if (!UserTrackingCore::shouldRecordStorefront((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_TRACK_TYPE_RECORD', '1'), $sessionStarted, $isSpider)) {
            return;
        }

        $ip = UserTrackingCore::visitorIp();
        if (in_array($ip, UserTrackingCore::excludedIps((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_EXCLUDED', '')), true)) {
            return;
        }

        $customerId = (int)($_SESSION['customer_id'] ?? 0);
        $fullName = 'Guest';
        if ($customerId > 0) {
            $c = $db->Execute(
                "SELECT customers_firstname, customers_lastname FROM " . TABLE_CUSTOMERS
                . " WHERE customers_id = " . $customerId . " LIMIT 1"
            );
            if (!$c->EOF) {
                $fullName = trim($c->fields['customers_firstname'] . ' ' . $c->fields['customers_lastname']);
            }
        }

        $record = [
            'customer_id' => $customerId,
            'full_name' => $fullName,
            'session_id' => $sessionStarted && function_exists('zen_session_id') ? (string)zen_session_id() : '',
            'ip_address' => $ip,
            'time' => time(),
            'last_page_url' => (string)($_SERVER['REQUEST_URI'] ?? ''),
            'referer_url' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
            'page_desc' => $this->pageDescription($pageBase),
            'host' => (string)($_SESSION['customers_host_address'] ?? ''),
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'is_admin' => 0,
        ];

        $skip = false;
        $this->notify('NOTIFY_USER_TRACKING_RECORD', [], $record, $skip);
        if ($skip === true || !is_array($record)) {
            return;
        }

        // A damaged table must not cost the shopper the page: failOpen() keeps
        // core from dying on the error and notes it instead.
        UserTrackingCore::defineTables();
        $id = 0;
        $recorded = UserTrackingCore::failOpen($db, static function () use ($db, $record, &$id): void {
            $db->perform(TABLE_USER_TRACKING, UserTrackingCore::performArray($record));
            $id = (int)$db->Insert_ID();
        });
        if (!$recorded) {
            return;
        }
        $this->notify('NOTIFY_USER_TRACKING_RECORDED', ['record' => $record, 'id' => $id]);

        // Like PHP's own session garbage collection: one view in a hundred
        // trims the table, so no scheduler is needed.
        if (UserTrackingCore::isOn('USER_TRACKING_AUTO_PURGE') && random_int(1, UserTrackingCore::AUTO_PURGE_ODDS) === 1) {
            UserTrackingCore::failOpen($db, static function () use ($db): void {
                UserTrackingCore::purge($db, time());
            });
        }
    }

    /** "Category - Product", the category, or the page's own title. */
    protected function pageDescription(string $pageBase): string
    {
        $desc = '';
        $productsId = isset($_GET['products_id']) ? (int)$_GET['products_id'] : 0;
        $cPath = isset($_GET['cPath']) && is_string($_GET['cPath']) ? $_GET['cPath'] : '';

        if ($cPath !== '' && UserTrackingCore::isOn('ZEN_CONFIG_SHOW_USER_TRACKING_CATEGORY') && function_exists('zen_parse_category_path')) {
            $path = zen_parse_category_path($cPath);
            $categoryId = (int)end($path);
            if ($categoryId > 0 && function_exists('zen_get_category_name')) {
                $desc = (string)zen_get_category_name($categoryId);
            }
        }
        if ($productsId > 0 && function_exists('zen_get_products_name')) {
            $name = (string)zen_get_products_name($productsId);
            $desc = $desc !== '' && $name !== '' ? $desc . ' - ' . $name : ($name !== '' ? $name : $desc);
        }
        // The page's own title, skipping any that is defined but empty (some
        // templates blank HEADING_TITLE on the home page); then the page name,
        // with the store's own "Home" label for the main page.
        foreach (['HEADING_TITLE', 'NAVBAR_TITLE'] as $constant) {
            if ($desc !== '') {
                break;
            }
            if (defined($constant)) {
                $desc = self::plain((string)constant($constant));
            }
        }
        if ($desc === '') {
            $isHome = $pageBase === '' || $pageBase === 'index';
            $desc = $isHome ? (defined('HEADER_TITLE_CATALOG') ? self::plain((string)HEADER_TITLE_CATALOG) : 'Home') : $pageBase;
        }
        return self::plain($desc);
    }

    /** Language files may carry markup or entities; the column is plain text. */
    protected static function plain(string $s): string
    {
        return trim(html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8'));
    }
}
