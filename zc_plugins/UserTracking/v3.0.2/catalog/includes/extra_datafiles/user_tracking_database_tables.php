<?php
/**
 * User Tracking -- table name (storefront).
 *
 * extra_datafiles load per plugin on both sides from v1.5.8 on; the define
 * itself lives in UserTrackingCore and is guarded.
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License v3.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('UserTrackingCore', false)) {
    require_once dirname(__DIR__, 3) . '/shared/UserTrackingCore.php';
}
UserTrackingCore::defineTables();
