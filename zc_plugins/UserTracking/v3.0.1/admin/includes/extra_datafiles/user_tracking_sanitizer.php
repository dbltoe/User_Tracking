<?php
/**
 * User Tracking -- admin request sanitizing for Tools > User Tracking.
 *
 * Every admin GET/POST field runs through AdminRequestSanitizer (breakpoint
 * 70, v1.5.8 -> v3.0.0), and a field nobody registered is sanitized strictly:
 * the search box would lose quotes, & and %. Registering here works on every
 * release because application_bootstrap.php requires the sanitizer class
 * before it loads plugin extra_datafiles. Scoped to this page only.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (class_exists('AdminRequestSanitizer')) {
    AdminRequestSanitizer::getInstance()->addComplexSanitization([
        // Free-text search: an IP, a name, or part of a URL.
        'utq' => ['sanitizerType' => 'WORDS_AND_SYMBOLS_REGEX', 'method' => 'get', 'pages' => ['user_tracking']],
        // A session id, or "nosession:" + an IPv4/IPv6 address.
        'sid' => ['sanitizerType' => 'SIMPLE_ALPHANUM_PLUS', 'method' => 'both', 'pages' => ['user_tracking']],
        'utdate' => ['sanitizerType' => 'SIMPLE_ALPHANUM_PLUS', 'method' => 'get', 'pages' => ['user_tracking']],
    ]);
}
