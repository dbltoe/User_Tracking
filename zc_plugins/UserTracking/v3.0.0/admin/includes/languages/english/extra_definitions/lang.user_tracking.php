<?php
/**
 * User Tracking -- admin text (English).
 *
 * In extra_definitions so the menu labels exist before the menus are drawn.
 * The menu keys BOX_TOOLS_USER_TRACKING and BOX_TOOLS_USER_TRACKING_CONFIG are
 * the ones v1.5.x registered, kept so existing admin profiles keep working.
 *
 * A translation is a copy of this file in the language's folder. Any key a
 * translation leaves out falls back to this English text (see
 * init_user_tracking_language.php), on every release.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

$define = [
    'BOX_TOOLS_USER_TRACKING' => 'User Tracking',
    'BOX_TOOLS_USER_TRACKING_CONFIG' => 'User Tracking',

    'USER_TRACKING_HEADING' => 'User Tracking',
    'USER_TRACKING_INTRO' => 'Each visit to your store, click by click, grouped by session. Idle time counts from now to the session\'s last click.',
    'USER_TRACKING_OFF' => 'Storefront visits aren\'t being recorded: set Configuration > User Tracking > Record Storefront Visits? to true.',

    'USER_TRACKING_DAY' => 'Day',
    'USER_TRACKING_PREVIOUS_DAY' => 'Previous Day',
    'USER_TRACKING_NEXT_DAY' => 'Next Day',
    'USER_TRACKING_TODAY' => 'Today',
    'USER_TRACKING_SPIDERS' => 'Spiders',
    'USER_TRACKING_ADMINS' => 'Admin Clicks',
    'USER_TRACKING_SHOW' => 'Show',
    'USER_TRACKING_HIDE' => 'Hide',
    'USER_TRACKING_FILTER_WORDS' => 'Filter Words',
    'USER_TRACKING_FILTER_ALL' => 'List All',
    'USER_TRACKING_FILTER_HIDE' => 'Hide Matches',
    'USER_TRACKING_FILTER_ONLY' => 'Only Matches',
    'USER_TRACKING_MIN_CLICKS' => 'Minimum Clicks',
    'USER_TRACKING_SEARCH' => 'IP, Name or URL',
    'USER_TRACKING_BUTTON_SHOW' => 'Show',
    'USER_TRACKING_BUTTON_RESET' => 'Reset',

    'USER_TRACKING_TOTALS' => '%4$s: page views %1$u, visitors %2$u, spiders %3$u.',
    'USER_TRACKING_SHOWING' => 'Showing %1$u of %2$u matching sessions (the Session Limit setting is %3$u).',
    'USER_TRACKING_NONE' => 'No visits match.',

    'USER_TRACKING_COL_VISITOR' => 'Visitor',
    'USER_TRACKING_COL_TIME' => 'Time',
    'USER_TRACKING_COL_CLICKS' => 'Clicks',
    'USER_TRACKING_COL_CART' => 'Cart',
    'USER_TRACKING_COL_ACTION' => 'Action',

    'USER_TRACKING_GUEST' => 'Guest',
    'USER_TRACKING_SPIDER' => 'No Session (Usually a Spider)',
    'USER_TRACKING_ADMIN_BADGE' => 'Admin',
    'USER_TRACKING_FILTER_BADGE' => 'Filter Word',
    'USER_TRACKING_SESSION' => 'Session',
    'USER_TRACKING_IP' => 'IP',
    'USER_TRACKING_HOST' => 'Host',
    'USER_TRACKING_COUNTRY' => 'Country',
    'USER_TRACKING_UNKNOWN_COUNTRY' => 'Unknown',
    'USER_TRACKING_AGENT' => 'Browser',
    'USER_TRACKING_START' => 'Start',
    'USER_TRACKING_END' => 'End',
    'USER_TRACKING_TOTAL_TIME' => 'Total',
    'USER_TRACKING_IDLE' => 'Idle',
    'USER_TRACKING_REFERRER' => 'Came From',
    'USER_TRACKING_DIRECT' => 'Direct or unknown',
    'USER_TRACKING_VIEW_CLICKS' => 'Pages: %u',
    'USER_TRACKING_CART_EMPTY' => 'Empty',
    'USER_TRACKING_CART_GONE' => 'Session ended',
    'USER_TRACKING_CART_TOTAL' => 'Subtotal: %s',

    'USER_TRACKING_BUTTON_DELETE_SESSION' => 'Delete',
    'USER_TRACKING_CONFIRM_DELETE_SESSION' => 'Delete every click in this session?',
    'USER_TRACKING_MAINTENANCE' => 'Maintenance',
    'USER_TRACKING_BUTTON_PURGE' => 'Purge Old Records',
    'USER_TRACKING_PURGE_HELP' => 'Deletes every record older than %s (Configuration > User Tracking > Keep Records For).',
    'USER_TRACKING_CONFIRM_PURGE' => 'Delete every record older than the purge period?',
    'USER_TRACKING_BUTTON_DELETE_IPS' => 'Delete Records From Excluded IPs',
    'USER_TRACKING_DELETE_IPS_HELP' => 'Deletes everything recorded from %s before they were excluded.',
    'USER_TRACKING_CONFIRM_DELETE_IPS' => 'Delete every record from the excluded IP addresses?',
    'USER_TRACKING_UNIT_60' => '%u hour(s)',
    'USER_TRACKING_UNIT_1440' => '%u day(s)',
    'USER_TRACKING_UNIT_10080' => '%u week(s)',
    'USER_TRACKING_UNIT_43200' => '%u month(s)',

    'USER_TRACKING_PURGED' => 'Records older than %s deleted.',
    'USER_TRACKING_PURGE_OFF' => 'Nothing purged: Keep Records For (Number) and (Unit) don\'t give a period.',
    'USER_TRACKING_IPS_DELETED' => 'Records from %s deleted.',
    'USER_TRACKING_NO_IPS' => 'No IP addresses are excluded, so there was nothing to delete.',
    'USER_TRACKING_SESSION_DELETED' => 'Session deleted.',
    'USER_TRACKING_NOT_ALLOWED' => 'That isn\'t allowed by the User Tracking settings.',

    'USER_TRACKING_GEO_MISSING' => 'Countries aren\'t shown: there is no country database at %s. See the ReadMe, Showing Countries.',
    'USER_TRACKING_GEO_INVALID' => 'Countries aren\'t shown: %s isn\'t a MaxMind DB (.mmdb) file this page can read.',
    'USER_TRACKING_GEO_CREDIT' => 'Country data: %s',
];

return $define;
