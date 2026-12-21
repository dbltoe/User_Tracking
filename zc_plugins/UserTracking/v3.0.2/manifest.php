<?php
/**
 * User Tracking -- plugin manifest.
 *
 * pluginDescription is echoed unescaped into Plugin Manager's info box on every
 * release from v1.5.8 to v3.0.0, so the ReadMe link lives here. On v1.5.8,
 * v2.0 and v2.1 the description and pluginId are written only when Plugin
 * Manager first sees the plugin; after that only this plugin's installer
 * refreshes the description (at Install, Upgrade and Uninstall), which keeps
 * the Settings button right.
 *
 * ReadMe opens README.md through the plugin's own admin page
 * (index.php?cmd=user_tracking_readme): behind the admin login, superusers
 * only, in its own window. It is shown only to superusers; the page enforces
 * that too, because Zen Cart 1.5.8-2.1 keep the description they first saw.
 * Forum Thread and GitHub go off-site, so they open in a new window with
 * rel="noopener noreferrer" (zencart/zencart#8031).
 *
 * The GitHub and forum links render nothing while empty: a link that 404s is
 * worse than none.
 *
 * @package  UserTracking
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

$utReadmeUrl = 'index.php?cmd=user_tracking_readme';
// Zen Cart 3.0.0 reads every manifest on every admin page, early (template resolver),
// before admin access is set up: zen_is_superuser() there is a fatal "Undefined constant
// SUPERUSER_PROFILE" that takes down the whole admin. Ask only once that exists.
$utShowReadme = true;
if (function_exists('zen_is_superuser') && defined('SUPERUSER_PROFILE')) {
    $utShowReadme = zen_is_superuser();
}
$utGithubUrl = 'https://github.com/dbltoe/User_Tracking';
$utForumUrl = 'https://www.zen-cart.com/threads/207579?page=1#post-1348475';

/*
 * The Settings button: Configuration > User Tracking, shown only once the
 * plugin is installed. Its gID is assigned at install, so it's read from the
 * admin page the installer registers (page key UserTrackingConfig, the key
 * v1.5.x used). Relative, so it survives a domain or admin-folder rename.
 * Guarded so a read anywhere but Plugin Manager just leaves the button out.
 */
$utSettingsUrl = '';
if (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true && defined('TABLE_ADMIN_PAGES')
    && isset($GLOBALS['db']) && is_object($GLOBALS['db'])) {
    $utPage = $GLOBALS['db']->Execute(
        "SELECT main_page, page_params FROM " . TABLE_ADMIN_PAGES
        . " WHERE page_key = 'UserTrackingConfig' LIMIT 1"
    );
    if (!$utPage->EOF && defined($utPage->fields['main_page'])) {
        $utSettingsUrl = 'index.php?cmd=' . constant($utPage->fields['main_page'])
            . '&' . $utPage->fields['page_params'];
    }
}

/*
 * One row: ReadMe | Settings | Forum Thread | GitHub, styled like Plugin
 * Manager's own buttons, 4px gaps and 8px side padding so the row fits on one
 * line from a 1366px-wide window. Settings opens in the same tab.
 */
$utGap = '4px';
$utButtonStyle = ' style="margin:0 ' . $utGap . ' 0 0;padding-left:8px;padding-right:8px"';
$utButton = static function ($url, $label, $newTab = true) use ($utButtonStyle) {
    return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
        . ($newTab ? ' target="_blank" rel="noopener noreferrer"' : '')
        . ' class="btn btn-primary" role="button"' . $utButtonStyle . '>' . $label . '</a>';
};
$utLinks = '<div style="margin:10px 0 0;padding:0 0 0 ' . $utGap . '">'
    . ($utShowReadme ? $utButton($utReadmeUrl, 'ReadMe') : '')
    . ($utSettingsUrl !== '' ? $utButton($utSettingsUrl, 'Settings', false) : '')
    . ($utForumUrl !== '' ? $utButton($utForumUrl, 'Forum Thread') : '')
    . ($utGithubUrl !== '' ? $utButton($utGithubUrl, 'GitHub') : '')
    . '</div>';

return [
    'pluginVersion' => 'v3.0.2',
    'pluginName' => 'User Tracking',
    'pluginDescription' =>
        'Records every visit to your store, click by click, and shows it under Tools > User Tracking: '
        . 'who came, where from, what they looked at, how long they stayed and what is in their cart now. '
        . 'Upgrades v1.5.x in place, keeping your settings and visit history.'
        . $utLinks,
    'pluginAuthor' => 'myZenCartZone.com (dbltoe)',
    // The Plugins Library listing (Plugin ID) of User Tracking.
    'pluginId' => 159,
    'zcVersions' => ['v1.5.8', 'v2.0.0', 'v2.0.1', 'v2.0.2', 'v2.1.0', 'v2.1.1', 'v2.2.0', 'v2.2.1', 'v2.2.2', 'v2.2.3', 'v2.3.0', 'v3.0.0'],
    'changelog' => 'changelog.txt',
    'github_repo' => $utGithubUrl,
    'pluginGroups' => [],
];
