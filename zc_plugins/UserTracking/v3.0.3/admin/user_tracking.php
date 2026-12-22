<?php
/**
 * User Tracking -- Tools > User Tracking.
 *
 *   index.php?cmd=user_tracking                     today's sessions
 *   ...&utdate=2026-11-07&spiders=1&admins=0        a day, with filters (GET, so a view can be bookmarked)
 *   ...&filter=only|hide&min=3&utq=checkout         filter words, minimum clicks, search
 *   ...&sid=<session id>                            that session's clicks open
 *
 * Changes are POSTs carrying `action`: core's init_sessions refuses any admin
 * POST with an action and without the session's securityToken before this
 * file runs (every release 1.5.8 -> 3.0.0), and zen_draw_form() adds it.
 *
 * Hooks for add-ons:
 *   NOTIFY_ADMIN_USER_TRACKING_ACTION      $p1 = ['action' => ...], $p2 = &$handled (bool)
 *   NOTIFY_ADMIN_USER_TRACKING_SESSIONS    $p1 = ['day' => start of day], $p2 = &$sessions (grouped, filtered, sorted)
 *   NOTIFY_ADMIN_USER_TRACKING_COUNTRY     $p1 = ['ip' => ...], $p2 = &$country (null or ['iso','name'])
 *   NOTIFY_ADMIN_USER_TRACKING_PAGE_TOP    $p1 = ['day' => ...], $p2 = &$html (printed above the list)
 *   NOTIFY_ADMIN_USER_TRACKING_SESSION_EXTRA $p1 = $session, $p2 = &$html (printed in the session's Action cell)
 *   NOTIFY_ADMIN_USER_TRACKING_FILTERS     $p1 = $view (this page's GET view), $p2 = &$html (printed inside the
 *                                          filter form, before Show; an add-on registers its own GET fields
 *                                          with AdminRequestSanitizer and reads them itself)
 *
 * A session in $sessions may also be given, by the SESSIONS hook:
 *   'badges' => html printed after the visitor's name
 *   'clicks'[n]['extra'] => html printed after that page's title
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

// Reached only as admin/index.php?cmd=user_tracking, and index.php loads the
// bootstrap (which defines IS_ADMIN_FLAG) before routing here.
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

require 'includes/application_top.php';

if (!class_exists('UserTrackingCore', false)) {
    require_once __DIR__ . '/../shared/UserTrackingCore.php';
}
if (!class_exists('UserTrackingGeo', false)) {
    require_once __DIR__ . '/../shared/UserTrackingGeo.php';
}
UserTrackingCore::defineTables();

// Cart subtotals are formatted by core's currencies class, which the admin
// only builds on pages that show money.
if (!isset($currencies) || !is_object($currencies)) {
    if (!class_exists('currencies')) {
        require_once DIR_WS_CLASSES . 'currencies.php';
    }
    $currencies = new currencies();
}

$utNow = time();
$utH = static function ($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, CHARSET);
};
$utCan = static function (string $specific): bool {
    return UserTrackingCore::isOn('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE') || UserTrackingCore::isOn($specific);
};
$utPeriod = static function (): string {
    $number = (int)UserTrackingCore::setting('CONFIG_USER_TRACKING_PURGE_NUMBER', 0);
    $units = (int)UserTrackingCore::setting('CONFIG_USER_TRACKING_PURGE_UNITS', 0);
    $key = 'USER_TRACKING_UNIT_' . $units;
    return defined($key) ? sprintf(constant($key), $number) : ($number . ' x ' . $units . ' min');
};

/* ------------------------------------------------------------------ *
 * The view: day and filters, from GET
 * ------------------------------------------------------------------ */

$utDateParam = isset($_GET['utdate']) && is_string($_GET['utdate']) ? $_GET['utdate'] : '';
$utDay = 0;
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $utDateParam, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
    $utDay = (int)mktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]);
}
if ($utDay <= 0) {
    $utDay = (int)mktime(0, 0, 0, (int)date('n', $utNow), (int)date('j', $utNow), (int)date('Y', $utNow));
}
$utDayEnd = (int)mktime(0, 0, 0, (int)date('n', $utDay), (int)date('j', $utDay) + 1, (int)date('Y', $utDay));
$utView = [
    'utdate' => date('Y-m-d', $utDay),
    'spiders' => (isset($_GET['spiders']) && $_GET['spiders'] === '1') ? '1' : '0',
    'admins' => (isset($_GET['admins']) && $_GET['admins'] === '0') ? '0' : '1',
    'filter' => (isset($_GET['filter']) && in_array($_GET['filter'], ['hide', 'only'], true)) ? $_GET['filter'] : 'all',
    'min' => isset($_GET['min']) ? max(1, min(999, (int)$_GET['min'])) : 1,
    'utq' => isset($_GET['utq']) && is_string($_GET['utq']) ? trim(UserTrackingCore::cut($_GET['utq'], 100)) : '',
];
$utOpen = isset($_GET['sid']) && is_string($_GET['sid']) ? $_GET['sid'] : '';

/** This view's query string (raw, for zen_href_link() and zen_draw_form()), plus or minus some parameters. */
$utQuery = static function (array $changes = []) use ($utView): string {
    $params = array_merge($utView, $changes);
    $parts = [];
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || ($k === 'min' && (int)$v === 1)) {
            continue;
        }
        $parts[] = $k . '=' . rawurlencode((string)$v);
    }
    return implode('&', $parts);
};
/** The page's own address with this view; HTML-ready, as core's zen_href_link() returns it. */
$utLink = static function (array $changes = []) use ($utQuery): string {
    return zen_href_link(FILENAME_USER_TRACKING, $utQuery($changes), 'SSL');
};

/* ------------------------------------------------------------------ *
 * Actions (POST)
 * ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && is_string($_POST['action'])) {
    $utAction = $_POST['action'];
    $utHandled = false;
    $zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_ACTION', ['action' => $utAction], $utHandled);

    if (!$utHandled) {
        switch ($utAction) {
            case 'purge':
                if (!$utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_RECORDS')) {
                    $messageStack->add_session(USER_TRACKING_NOT_ALLOWED, 'error');
                } elseif (UserTrackingCore::purgeCutoff($utNow) <= 0) {
                    $messageStack->add_session(USER_TRACKING_PURGE_OFF, 'warning');
                } else {
                    UserTrackingCore::purge($db, $utNow);
                    $messageStack->add_session(sprintf(USER_TRACKING_PURGED, $utPeriod()), 'success');
                }
                break;

            case 'delete_ips':
                $utIps = UserTrackingCore::excludedIps((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_EXCLUDED', ''));
                if (!$utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_IP')) {
                    $messageStack->add_session(USER_TRACKING_NOT_ALLOWED, 'error');
                } elseif ($utIps === []) {
                    $messageStack->add_session(USER_TRACKING_NO_IPS, 'warning');
                } else {
                    $utIn = [];
                    foreach ($utIps as $utIp) {
                        $utIn[] = "'" . $db->prepare_input($utIp) . "'";
                    }
                    $db->Execute("DELETE FROM " . TABLE_USER_TRACKING . " WHERE ip_address IN (" . implode(',', $utIn) . ")");
                    $messageStack->add_session(sprintf(USER_TRACKING_IPS_DELETED, $utH(implode(', ', $utIps))), 'success');
                }
                break;

            case 'delete_session':
                $utKey = isset($_POST['sid']) && is_string($_POST['sid']) ? $_POST['sid'] : '';
                if (!$utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_SESSIONS')) {
                    $messageStack->add_session(USER_TRACKING_NOT_ALLOWED, 'error');
                } elseif ($utKey !== '') {
                    [$utSession, $utIp] = UserTrackingCore::splitGroupKey($utKey);
                    if ($utSession !== '') {
                        $db->Execute("DELETE FROM " . TABLE_USER_TRACKING . " WHERE session_id = '" . $db->prepare_input($utSession) . "'");
                    } else {
                        // A session-less visitor is one IP's session-less clicks on this day.
                        $db->Execute(
                            "DELETE FROM " . TABLE_USER_TRACKING . " WHERE session_id = '' AND ip_address = '" . $db->prepare_input($utIp) . "'"
                            . " AND time_entry >= " . $utDay . " AND time_entry < " . $utDayEnd
                        );
                    }
                    $messageStack->add_session(USER_TRACKING_SESSION_DELETED, 'success');
                }
                break;
        }
    }
    // zen_href_link() joins parameters with &amp; for HTML; a Location header needs a bare &.
    zen_redirect(str_replace('&amp;', '&', $utLink()));
}

/* ------------------------------------------------------------------ *
 * The day's clicks, grouped into sessions
 * ------------------------------------------------------------------ */

$utWords = UserTrackingCore::filterWords((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_USER_FILTER_WORDS', ''));
$utRows = $db->Execute(
    "SELECT customer_id, full_name, session_id, ip_address, time_entry, last_page_url, referer_url, page_desc,"
    . " customers_host_address, user_agent, is_admin"
    . " FROM " . TABLE_USER_TRACKING
    . " WHERE time_entry >= " . $utDay . " AND time_entry < " . $utDayEnd
    . " ORDER BY time_entry ASC"
);

$utSessions = [];
$utViews = 0;
foreach ($utRows as $utRow) {
    $utViews++;
    $utKey = UserTrackingCore::groupKey((string)$utRow['session_id'], (string)$utRow['ip_address']);
    $utTime = (int)$utRow['time_entry'];
    if (!isset($utSessions[$utKey])) {
        $utSessions[$utKey] = [
            'key' => $utKey,
            'session_id' => (string)$utRow['session_id'],
            'ip' => (string)$utRow['ip_address'],
            'host' => (string)$utRow['customers_host_address'],
            'customer_id' => 0,
            'name' => '',
            'is_admin' => false,
            'agent' => (string)$utRow['user_agent'],
            'referrer' => (string)$utRow['referer_url'],
            'start' => $utTime,
            'end' => $utTime,
            'filter_hit' => false,
            'clicks' => [],
        ];
    }
    $utS = &$utSessions[$utKey];
    $utS['end'] = max($utS['end'], $utTime);
    if ((int)$utRow['is_admin'] === 1) {
        $utS['is_admin'] = true;
    }
    // The last known name wins: a guest who logs in mid-session becomes the customer.
    if ($utRow['full_name'] !== '' && $utRow['full_name'] !== 'Guest') {
        $utS['name'] = (string)$utRow['full_name'];
        $utS['customer_id'] = (int)$utRow['customer_id'];
    }
    if ($utS['host'] === '' && $utRow['customers_host_address'] !== '') {
        $utS['host'] = (string)$utRow['customers_host_address'];
    }
    if (!$utS['filter_hit'] && UserTrackingCore::matchesFilterWord((string)$utRow['last_page_url'], $utWords)) {
        $utS['filter_hit'] = true;
    }
    $utS['clicks'][] = [
        'time' => $utTime,
        'url' => (string)$utRow['last_page_url'],
        'desc' => (string)$utRow['page_desc'],
    ];
    unset($utS);
}

$utVisitorCount = 0;
$utSpiderCount = 0;
foreach ($utSessions as $utS) {
    if ($utS['session_id'] === '') {
        $utSpiderCount++;
    } else {
        $utVisitorCount++;
    }
}

$utSearch = $utView['utq'];
$utSessions = array_filter($utSessions, static function (array $s) use ($utView, $utSearch): bool {
    if ($utView['spiders'] === '0' && $s['session_id'] === '') {
        return false;
    }
    if ($utView['admins'] === '0' && $s['is_admin']) {
        return false;
    }
    if ($utView['filter'] === 'hide' && $s['filter_hit']) {
        return false;
    }
    if ($utView['filter'] === 'only' && !$s['filter_hit']) {
        return false;
    }
    if (count($s['clicks']) < $utView['min']) {
        return false;
    }
    if ($utSearch !== '') {
        if (stripos($s['ip'], $utSearch) !== false || stripos($s['name'], $utSearch) !== false
            || stripos($s['host'], $utSearch) !== false || stripos($s['session_id'], $utSearch) === 0) {
            return true;
        }
        foreach ($s['clicks'] as $c) {
            if (stripos($c['url'], $utSearch) !== false || stripos($c['desc'], $utSearch) !== false) {
                return true;
            }
        }
        return false;
    }
    return true;
});

// Most recently active first.
uasort($utSessions, static function (array $a, array $b): int {
    return $b['end'] <=> $a['end'];
});

$zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_SESSIONS', ['day' => $utDay], $utSessions);

$utMatching = count($utSessions);
$utLimit = max(1, (int)UserTrackingCore::setting('CONFIG_USER_TRACKING_SESSION_LIMIT', 50));
$utSessions = array_slice($utSessions, 0, $utLimit, true);

/* ------------------------------------------------------------------ *
 * Countries and carts, for the sessions shown only
 * ------------------------------------------------------------------ */

$utGeoPath = (string)UserTrackingCore::setting('USER_TRACKING_GEOIP_FILE', '');
$utGeoFile = $utGeoPath === '' ? '' : (preg_match('~^([a-zA-Z]:)?[/\\\\]~', $utGeoPath) ? $utGeoPath : DIR_FS_CATALOG . ltrim($utGeoPath, '/\\'));
$utGeo = new UserTrackingGeo($utGeoFile);
$utLanguage = isset($_SESSION['languages_code']) && is_string($_SESSION['languages_code']) ? $_SESSION['languages_code'] : 'en';

$utCart = null;
if (class_exists('WhosOnline')) {
    if (!class_exists('UserTrackingCart', false)) {
        require_once __DIR__ . '/../shared/UserTrackingCart.php';
    }
    $utCart = new UserTrackingCart();
}

foreach ($utSessions as $utKey => $utS) {
    $utCountry = $utGeo->ok() ? $utGeo->country($utS['ip'], $utLanguage) : null;
    $zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_COUNTRY', ['ip' => $utS['ip']], $utCountry);
    $utSessions[$utKey]['country'] = is_array($utCountry) ? $utCountry : null;
    $utSessions[$utKey]['cart'] = ($utCart !== null && !$utS['is_admin']) ? $utCart->forSession($db, $utS['session_id'], $utNow) : null;
}

$utTopHtml = '';
$zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_PAGE_TOP', ['day' => $utDay], $utTopHtml);

$utCatalogBase = (defined('ENABLE_SSL_CATALOG') && ENABLE_SSL_CATALOG === 'true' && defined('HTTPS_CATALOG_SERVER')) ? HTTPS_CATALOG_SERVER : (defined('HTTP_CATALOG_SERVER') ? HTTP_CATALOG_SERVER : '');
$utAdminBase = defined('HTTP_SERVER') ? HTTP_SERVER : '';
$utWhois = (string)UserTrackingCore::setting('USER_TRACKING_WHOIS_URL', UserTrackingCore::DEFAULT_WHOIS_URL);
$utIsToday = date('Y-m-d', $utDay) === date('Y-m-d', $utNow);
$utPrevDay = date('Y-m-d', (int)mktime(0, 0, 0, (int)date('n', $utDay), (int)date('j', $utDay) - 1, (int)date('Y', $utDay)));
$utNextDay = date('Y-m-d', $utDayEnd);

/** A link to a recorded URL, only if it's a path on this store (never javascript: or another site). */
$utUrlLink = static function (string $url, string $base, string $text) use ($utH): string {
    if ($url === '' || $url[0] !== '/' || (isset($url[1]) && $url[1] === '/') || $base === '') {
        return $utH($text);
    }
    return '<a href="' . $utH($base . $url) . '" target="_blank" rel="noopener noreferrer">' . $utH($text) . '</a>';
};
$utReferrer = static function (string $url) use ($utH): string {
    if ($url === '') {
        return $utH(USER_TRACKING_DIRECT);
    }
    if (preg_match('~^https?://~i', $url)) {
        return '<a href="' . $utH($url) . '" target="_blank" rel="noopener noreferrer nofollow">' . $utH($url) . '</a>';
    }
    return $utH($url);
};
?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
  #user-tracking .ut-filters { display: block; margin: 0 0 12px; }
  #user-tracking .ut-filters .form-group { margin: 0 14px 8px 0; vertical-align: top; }
  #user-tracking .ut-filters .ut-group { display: block; font-weight: bold; margin-bottom: 2px; }
  #user-tracking .ut-filters .radio-inline { padding-top: 0; }
  #user-tracking .ut-days { margin: 0 0 12px; }
  #user-tracking .ut-days .btn { margin: 0 6px 6px 0; }
  #user-tracking .ut-meta { color: #333; font-size: 12px; line-height: 1.5; }
  #user-tracking .ut-meta b { color: #000; }
  #user-tracking .ut-name, #user-tracking .ut-name a { font-size: 14px; font-weight: bold; line-height: 1.4; }
  #user-tracking .ut-badge { display: inline-block; padding: 1px 6px; margin-left: 4px; border-radius: 3px; font-size: 11px; font-weight: bold; color: #fff; background: #31556b; vertical-align: middle; }
  #user-tracking .ut-badge.ut-filter { background: #8a1c1c; }
  #user-tracking .ut-agent { color: #444; font-size: 11px; word-break: break-word; }
  #user-tracking .ut-clicks { min-width: 9em; }
  #user-tracking .ut-clicks summary { cursor: pointer; color: #1a4f7a; font-weight: bold; white-space: nowrap; }
  #user-tracking .ut-clicks table { margin: 6px 0 0; font-size: 12px; }
  #user-tracking .ut-clicks td { padding: 2px 8px 2px 0; vertical-align: top; }
  #user-tracking .ut-clicks td.ut-url { word-break: break-all; min-width: 16em; }
  #user-tracking .ut-clicks details[open] { min-width: 34em; }
  #user-tracking .ut-cart ul { margin: 0; padding-left: 16px; }
  #user-tracking form.ut-inline { display: inline-block; margin: 0; }
  #user-tracking .ut-maint { display: block; margin: 18px 0; padding: 10px 12px; border: 1px solid #ccc; background: #f7f7f7; }
  #user-tracking .ut-maint form { display: block; margin: 0 0 8px; }
  #user-tracking .ut-credit { color: #444; font-size: 11px; }
  #user-tracking td.ut-flag { font-size: 16px; }
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid" id="user-tracking">
  <h1><?= $utH(USER_TRACKING_HEADING) ?></h1>
  <p><?= $utH(USER_TRACKING_INTRO) ?></p>
<?php if (!UserTrackingCore::isOn('ZEN_CONFIG_USER_TRACKING')) { ?>
  <div class="alert alert-warning"><?= $utH(USER_TRACKING_OFF) ?></div>
<?php } ?>
<?php if (!$utGeo->ok() && $utGeoPath !== '') { ?>
  <div class="alert alert-info"><?= sprintf($utGeo->error() === 'missing' ? $utH(USER_TRACKING_GEO_MISSING) : $utH(USER_TRACKING_GEO_INVALID), '<code>' . $utH($utGeoPath) . '</code>') ?></div>
<?php } ?>

  <div class="ut-days">
    <a class="btn btn-default" href="<?= $utLink(['utdate' => $utPrevDay, 'sid' => null]) ?>">&laquo; <?= $utH(USER_TRACKING_PREVIOUS_DAY) ?></a>
<?php if (!$utIsToday) { ?>
    <a class="btn btn-default" href="<?= $utLink(['utdate' => date('Y-m-d', $utNow), 'sid' => null]) ?>"><?= $utH(USER_TRACKING_TODAY) ?></a>
<?php } ?>
<?php if ($utDayEnd <= $utNow) { ?>
    <a class="btn btn-default" href="<?= $utLink(['utdate' => $utNextDay, 'sid' => null]) ?>"><?= $utH(USER_TRACKING_NEXT_DAY) ?> &raquo;</a>
<?php } ?>
  </div>

  <?= zen_draw_form('user_tracking_view', FILENAME_USER_TRACKING, '', 'get', 'class="form-inline ut-filters"') ?>
    <div class="form-group">
      <label class="ut-group" for="ut-date"><?= $utH(USER_TRACKING_DAY) ?></label>
      <input type="date" class="form-control" id="ut-date" name="utdate" value="<?= htmlspecialchars((string)$utView['utdate'], ENT_QUOTES, CHARSET) ?>" max="<?= $utH(date('Y-m-d', $utNow)) ?>">
    </div>
    <div class="form-group">
      <span class="ut-group"><?= $utH(USER_TRACKING_SPIDERS) ?></span>
      <label class="radio-inline"><input type="radio" name="spiders" value="0"<?= $utView['spiders'] === '0' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_HIDE) ?></label>
      <label class="radio-inline"><input type="radio" name="spiders" value="1"<?= $utView['spiders'] === '1' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_SHOW) ?></label>
    </div>
    <div class="form-group">
      <span class="ut-group"><?= $utH(USER_TRACKING_ADMINS) ?></span>
      <label class="radio-inline"><input type="radio" name="admins" value="0"<?= $utView['admins'] === '0' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_HIDE) ?></label>
      <label class="radio-inline"><input type="radio" name="admins" value="1"<?= $utView['admins'] === '1' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_SHOW) ?></label>
    </div>
<?php if ($utWords !== []) { ?>
    <div class="form-group">
      <span class="ut-group" title="<?= $utH(implode(', ', $utWords)) ?>"><?= $utH(USER_TRACKING_FILTER_WORDS) ?></span>
      <label class="radio-inline"><input type="radio" name="filter" value="all"<?= $utView['filter'] === 'all' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_FILTER_ALL) ?></label>
      <label class="radio-inline"><input type="radio" name="filter" value="hide"<?= $utView['filter'] === 'hide' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_FILTER_HIDE) ?></label>
      <label class="radio-inline"><input type="radio" name="filter" value="only"<?= $utView['filter'] === 'only' ? ' checked' : '' ?>> <?= $utH(USER_TRACKING_FILTER_ONLY) ?></label>
    </div>
<?php } ?>
    <div class="form-group">
      <label class="ut-group" for="ut-min"><?= $utH(USER_TRACKING_MIN_CLICKS) ?></label>
      <input type="number" class="form-control" id="ut-min" name="min" min="1" max="999" value="<?= (int)$utView['min'] ?>" style="width:6em">
    </div>
    <div class="form-group">
      <label class="ut-group" for="ut-q"><?= $utH(USER_TRACKING_SEARCH) ?></label>
      <input type="text" class="form-control" id="ut-q" name="utq" value="<?= htmlspecialchars((string)$utView['utq'], ENT_QUOTES, CHARSET) ?>" maxlength="100">
    </div>
<?php
    $utFilterHtml = '';
    $zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_FILTERS', $utView, $utFilterHtml);
    echo $utFilterHtml;
?>
    <div class="form-group">
      <span class="ut-group">&nbsp;</span>
      <button type="submit" class="btn btn-primary"><?= $utH(USER_TRACKING_BUTTON_SHOW) ?></button>
      <a class="btn btn-default" href="<?= zen_href_link(FILENAME_USER_TRACKING, '', 'SSL') ?>"><?= $utH(USER_TRACKING_BUTTON_RESET) ?></a>
    </div>
  </form>

  <p><?= $utH(sprintf(USER_TRACKING_TOTALS, $utViews, $utVisitorCount, $utSpiderCount, date('Y-m-d', $utDay))) ?>
<?php if ($utMatching > 0) { ?>
    <?= $utH(sprintf(USER_TRACKING_SHOWING, count($utSessions), $utMatching, $utLimit)) ?>
<?php } ?>
  </p>

  <?= $utTopHtml ?>

<?php if ($utSessions === []) { ?>
  <div class="alert alert-info"><?= $utH(USER_TRACKING_NONE) ?></div>
<?php } else { ?>
  <div class="table-responsive">
  <table class="table table-striped table-condensed">
    <thead>
      <tr class="dataTableHeadingRow">
        <th class="dataTableHeadingContent"><?= $utH(USER_TRACKING_COL_VISITOR) ?></th>
        <th class="dataTableHeadingContent"><?= $utH(USER_TRACKING_COL_TIME) ?></th>
        <th class="dataTableHeadingContent"><?= $utH(USER_TRACKING_COL_CLICKS) ?></th>
        <th class="dataTableHeadingContent"><?= $utH(USER_TRACKING_COL_CART) ?></th>
        <th class="dataTableHeadingContent"><?= $utH(USER_TRACKING_COL_ACTION) ?></th>
      </tr>
    </thead>
    <tbody>
<?php foreach ($utSessions as $utS) {
        $utIsSpider = $utS['session_id'] === '';
        $utName = $utS['name'] !== '' ? $utS['name'] : ($utIsSpider ? USER_TRACKING_SPIDER : USER_TRACKING_GUEST);
        $utBase = $utS['is_admin'] ? $utAdminBase : $utCatalogBase;
        $utClicks = $utS['clicks'];
        $utCount = count($utClicks);
        $utExtra = '';
        $zco_notifier->notify('NOTIFY_ADMIN_USER_TRACKING_SESSION_EXTRA', $utS, $utExtra);
?>
      <tr id="ut-<?= $utH(md5($utS['key'])) ?>">
        <td class="dataTableContent">
          <div class="ut-name">
<?php if ($utS['customer_id'] > 0 && !$utS['is_admin']) { ?>
            <a href="<?= zen_href_link(FILENAME_CUSTOMERS, 'cID=' . (int)$utS['customer_id'] . '&action=edit', 'SSL') ?>"><?= $utH($utName) ?></a>
<?php } else { ?>
            <?= $utH($utName) ?>
<?php } ?>
<?php if ($utS['is_admin']) { ?><span class="ut-badge"><?= $utH(USER_TRACKING_ADMIN_BADGE) ?></span><?php } ?>
<?php if ($utS['filter_hit']) { ?><span class="ut-badge ut-filter"><?= $utH(USER_TRACKING_FILTER_BADGE) ?></span><?php } ?>
<?= isset($utS['badges']) && is_string($utS['badges']) ? $utS['badges'] : '' ?>
          </div>
          <div class="ut-meta">
            <b><?= $utH(USER_TRACKING_IP) ?>:</b>
<?php if ($utWhois !== '' && $utS['ip'] !== '') { ?>
            <a href="<?= $utH($utWhois . rawurlencode($utS['ip'])) ?>" target="_blank" rel="noopener noreferrer"><?= $utH($utS['ip']) ?></a>
<?php } else { ?>
            <?= $utH($utS['ip']) ?>
<?php } ?>
<?php if ($utS['country'] !== null) { ?>
            &nbsp;<span title="<?= $utH(USER_TRACKING_COUNTRY) ?>"><?= UserTrackingCore::flag($utS['country']['iso']) ?> <?= $utH($utS['country']['name']) ?></span>
<?php } elseif ($utGeo->ok()) { ?>
            &nbsp;<span><?= $utH(USER_TRACKING_UNKNOWN_COUNTRY) ?></span>
<?php } ?>
            <br>
<?php if ($utS['host'] !== '') { ?>
            <b><?= $utH(USER_TRACKING_HOST) ?>:</b> <?= $utH($utS['host']) ?><br>
<?php } ?>
<?php if (!$utIsSpider) { ?>
            <b><?= $utH(USER_TRACKING_SESSION) ?>:</b> <?= $utH($utS['session_id']) ?><br>
<?php } ?>
            <b><?= $utH(USER_TRACKING_REFERRER) ?>:</b> <?= $utReferrer($utS['referrer']) ?>
          </div>
<?php if ($utS['agent'] !== '') { ?>
          <div class="ut-agent" title="<?= $utH(USER_TRACKING_AGENT) ?>"><?= $utH($utS['agent']) ?></div>
<?php } ?>
        </td>
        <td class="dataTableContent ut-meta" style="white-space:nowrap">
          <b><?= $utH(USER_TRACKING_START) ?>:</b> <?= $utH(date('H:i:s', $utS['start'])) ?><br>
          <b><?= $utH(USER_TRACKING_END) ?>:</b> <?= $utH(date('H:i:s', $utS['end'])) ?><br>
          <b><?= $utH(USER_TRACKING_TOTAL_TIME) ?>:</b> <?= $utH(UserTrackingCore::duration($utS['end'] - $utS['start'])) ?><br>
          <b><?= $utH(USER_TRACKING_IDLE) ?>:</b> <?= $utH(UserTrackingCore::duration($utNow - $utS['end'])) ?>
        </td>
        <td class="dataTableContent ut-clicks">
          <details<?= $utOpen === $utS['key'] ? ' open' : '' ?>>
            <summary><?= $utH(sprintf(USER_TRACKING_VIEW_CLICKS, $utCount)) ?></summary>
            <table>
<?php foreach ($utClicks as $utC) { ?>
              <tr>
                <td style="white-space:nowrap"><?= $utH(date('H:i:s', $utC['time'])) ?></td>
                <td><?= $utH($utC['desc']) ?><?= isset($utC['extra']) && is_string($utC['extra']) ? ' ' . $utC['extra'] : '' ?></td>
                <td class="ut-url"><?= $utUrlLink($utC['url'], $utBase, $utC['url']) ?></td>
              </tr>
<?php } ?>
            </table>
          </details>
        </td>
        <td class="dataTableContent ut-cart ut-meta">
<?php if ($utS['is_admin'] || $utIsSpider) { ?>
          &nbsp;
<?php } elseif ($utS['cart'] === null) { ?>
          <?= $utH(USER_TRACKING_CART_GONE) ?>
<?php } elseif (empty($utS['cart']['products'])) { ?>
          <?= $utH(USER_TRACKING_CART_EMPTY) ?>
<?php } else { ?>
          <ul>
<?php foreach ($utS['cart']['products'] as $utP) { ?>
            <li><?= $utH((string)($utP['quantity'] ?? '')) ?> x <?= $utH(strip_tags((string)($utP['name'] ?? ''))) ?></li>
<?php } ?>
          </ul>
          <?= $utH(sprintf(USER_TRACKING_CART_TOTAL, html_entity_decode(strip_tags($utS['cart']['total']), ENT_QUOTES, CHARSET))) ?>
<?php } ?>
        </td>
        <td class="dataTableContent">
<?php if ($utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_SESSIONS')) { ?>
          <?= zen_draw_form('ut_delete_' . md5($utS['key']), FILENAME_USER_TRACKING, $utQuery(), 'post', 'class="ut-inline" onsubmit="return confirm(' . $utH(json_encode(USER_TRACKING_CONFIRM_DELETE_SESSION)) . ');"') ?>
            <?= zen_draw_hidden_field('action', 'delete_session') ?>
            <?= zen_draw_hidden_field('sid', $utS['key']) ?>
            <button type="submit" class="btn btn-danger btn-sm"><?= $utH(USER_TRACKING_BUTTON_DELETE_SESSION) ?></button>
          </form>
<?php } ?>
          <?= $utExtra ?>
        </td>
      </tr>
<?php } ?>
    </tbody>
  </table>
  </div>
<?php } ?>

<?php
$utCanPurge = $utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_RECORDS');
$utExcluded = UserTrackingCore::excludedIps((string)UserTrackingCore::setting('CONFIG_USER_TRACKING_EXCLUDED', ''));
$utCanIps = $utCan('CONFIG_USER_TRACKING_ADMIN_CAN_DELETE_IP') && $utExcluded !== [];
if ($utCanPurge || $utCanIps) { ?>
  <div class="ut-maint">
    <h2 style="font-size:16px;line-height:1.4;margin:0 0 8px"><?= $utH(USER_TRACKING_MAINTENANCE) ?></h2>
<?php if ($utCanPurge) { ?>
    <?= zen_draw_form('ut_purge', FILENAME_USER_TRACKING, $utQuery(), 'post', 'onsubmit="return confirm(' . $utH(json_encode(USER_TRACKING_CONFIRM_PURGE)) . ');"') ?>
      <?= zen_draw_hidden_field('action', 'purge') ?>
      <button type="submit" class="btn btn-warning btn-sm"><?= $utH(USER_TRACKING_BUTTON_PURGE) ?></button>
      <span class="ut-meta"><?= $utH(sprintf(USER_TRACKING_PURGE_HELP, $utPeriod())) ?></span>
    </form>
<?php } ?>
<?php if ($utCanIps) { ?>
    <?= zen_draw_form('ut_delete_ips', FILENAME_USER_TRACKING, $utQuery(), 'post', 'onsubmit="return confirm(' . $utH(json_encode(USER_TRACKING_CONFIRM_DELETE_IPS)) . ');"') ?>
      <?= zen_draw_hidden_field('action', 'delete_ips') ?>
      <button type="submit" class="btn btn-warning btn-sm"><?= $utH(USER_TRACKING_BUTTON_DELETE_IPS) ?></button>
      <span class="ut-meta"><?= $utH(sprintf(USER_TRACKING_DELETE_IPS_HELP, implode(', ', $utExcluded))) ?></span>
    </form>
<?php } ?>
  </div>
<?php } ?>

<?php if ($utGeo->ok()) {
    $utMeta = $utGeo->metadata();
    $utDbType = isset($utMeta['database_type']) && is_string($utMeta['database_type']) ? $utMeta['database_type'] : '';
    $utDbDesc = isset($utMeta['description']['en']) && is_string($utMeta['description']['en']) ? $utMeta['description']['en'] : $utDbType;
?>
  <p class="ut-credit"><?= $utH(sprintf(USER_TRACKING_GEO_CREDIT, $utDbDesc)) ?></p>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php
require DIR_WS_INCLUDES . 'application_bottom.php';
