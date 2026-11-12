<?php
/**
 * User Tracking -- admin auto-loader: one init script, no classes.
 *
 * The observer is NOT listed: core's init_observers.php finds and constructs
 * auto.user_tracking_admin.php itself, and a second load would be a "Cannot
 * redeclare class" fatal on every admin page.
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License v3.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

// After the languages (and their extra_definitions) have loaded.
$autoLoadConfig[200][] = [
    'autoType' => 'init_script',
    'loadFile' => 'init_user_tracking_language.php',
];
