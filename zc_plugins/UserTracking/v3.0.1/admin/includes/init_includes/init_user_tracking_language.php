<?php
/**
 * User Tracking -- English fallback for the admin text.
 *
 * On v1.5.8 and v2.0.x a plugin's language files load for the admin's own
 * language only, with no English first, so an admin working in another
 * language would hit undefined constants (a fatal on PHP 8) in the menu and
 * on Tools > User Tracking. v2.1 and later load English first anyway. Either
 * way, after the languages load, define whatever is still missing from the
 * English file; a translation that defines a key keeps it.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

// $define is the name core's array language files use; keep any value it holds.
$utSavedDefine = $define ?? null;
$define = [];
include dirname(__DIR__) . '/languages/english/extra_definitions/lang.user_tracking.php';
foreach ($define as $utKey => $utText) {
    if (!defined($utKey)) {
        define($utKey, $utText);
    }
}
$define = $utSavedDefine;
unset($utSavedDefine, $utKey, $utText);
