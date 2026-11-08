<?php
/**
 * User Tracking -- table and page names (admin).
 *
 * The page name is defined here, not in a plugin-root filenames.php: that file
 * is auto-loaded only from v2.2.0, and admin extra_datafiles from v1.5.8.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('UserTrackingCore', false)) {
    require_once dirname(__DIR__, 3) . '/shared/UserTrackingCore.php';
}
UserTrackingCore::defineTables();

if (!defined('FILENAME_USER_TRACKING')) {
    define('FILENAME_USER_TRACKING', 'user_tracking');
}
