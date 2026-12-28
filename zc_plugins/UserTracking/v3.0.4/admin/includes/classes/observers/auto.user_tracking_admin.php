<?php
/**
 * User Tracking -- records admin page views, when User Tracking (ADMIN) is on.
 *
 * Constructed by core's init_observers.php (every release 1.5.8 -> 3.0.0);
 * no auto_loader entry. NOTIFY_ADMIN_FOOTER_END is fired by admin/includes/
 * footer.php on every supported release.
 *
 * The same NOTIFY_USER_TRACKING_RECORD / NOTIFY_USER_TRACKING_RECORDED hooks
 * fire here as on the storefront, with 'is_admin' => 1 in the record.
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!class_exists('UserTrackingCore', false)) {
    require_once dirname(__DIR__, 4) . '/shared/UserTrackingCore.php';
}

class zcObserverUserTrackingAdmin extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }

    /**
     * @param mixed $callingClass
     * @param string $notifier
     */
    public function updateNotifyAdminFooterEnd(&$callingClass, $notifier)
    {
        if (!defined('ADMIN_CONFIG_USER_TRACKING') || ADMIN_CONFIG_USER_TRACKING !== 'true') {
            return;
        }
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        if ($adminId <= 0) {
            // The login page and its kin: there is no one to attribute it to.
            return;
        }
        try {
            $this->record($adminId);
        } catch (\Throwable $e) {
            trigger_error('User Tracking: ' . $e->getMessage(), E_USER_WARNING);
        }
    }

    protected function record(int $adminId): void
    {
        global $db;

        $ip = UserTrackingCore::visitorIp();
        if (in_array($ip, UserTrackingCore::excludedIps((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_EXCLUDED', '')), true)) {
            return;
        }

        $name = 'Admin';
        $a = $db->Execute("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id = " . $adminId . " LIMIT 1");
        if (!$a->EOF) {
            $name = 'Admin: ' . $a->fields['admin_name'];
        }

        $record = [
            'customer_id' => $adminId,
            'full_name' => $name,
            'session_id' => function_exists('zen_session_id') ? (string)zen_session_id() : (string)session_id(),
            'ip_address' => $ip,
            'time' => time(),
            'last_page_url' => (string)($_SERVER['REQUEST_URI'] ?? ''),
            'referer_url' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
            'page_desc' => $this->pageDescription(),
            'host' => '',
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'is_admin' => 1,
        ];

        $skip = false;
        $this->notify('NOTIFY_USER_TRACKING_RECORD', [], $record, $skip);
        if ($skip === true || !is_array($record)) {
            return;
        }

        // A damaged table must not take down every admin page (Plugin Manager,
        // where it's repaired, included): failOpen() notes the error instead.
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
    }

    /** The page heading, the configuration group's title, or the page name. */
    protected function pageDescription(): string
    {
        global $db;

        if (defined('HEADING_TITLE') && HEADING_TITLE !== '') {
            $desc = (string)HEADING_TITLE;
        } elseif (isset($_GET['gID']) && (int)$_GET['gID'] > 0) {
            $g = $db->Execute(
                "SELECT configuration_group_title FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_id = " . (int)$_GET['gID'] . " LIMIT 1"
            );
            $desc = $g->EOF ? '' : (string)$g->fields['configuration_group_title'];
        } else {
            $desc = '';
        }
        if ($desc === '') {
            $desc = isset($_GET['cmd']) && is_string($_GET['cmd']) ? $_GET['cmd'] : basename((string)($GLOBALS['PHP_SELF'] ?? ''), '.php');
        }
        return html_entity_decode(strip_tags($desc), ENT_QUOTES, 'UTF-8');
    }
}
