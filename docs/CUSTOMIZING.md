# Customizing

## Templates

Visits are recorded when your template's `common/tpl_main_page.php` fires Zen Cart's `NOTIFY_FOOTER_END`, as template_default and responsive_classic do on every release from 1.5.8 to 3.0.0. If Tools > User Tracking stays empty while Record Storefront Visits? is true, your template's copy may have lost the line. Put it back near the end, after the footer:

```php
<?php $zco_notifier->notify('NOTIFY_FOOTER_END', $current_page); ?>
```

## Translations

The admin text is one array file: `zc_plugins/UserTracking/v3.0.0/admin/includes/languages/english/extra_definitions/lang.user_tracking.php`. Copy it to the same path under your language's folder name (for example `spanish`) and translate the values. Keep the final `return $define;` line. Any key you leave out falls back to English on every Zen Cart release, including 1.5.8 and 2.0, which have no fallback of their own.

## Hooks for add-ons

| Notifier | Where | Parameters |
|---|---|---|
| `NOTIFY_USER_TRACKING_RECORD` | storefront and admin | p2 = &$record (customer_id, full_name, session_id, ip_address, time, last_page_url, referer_url, page_desc, host, user_agent, is_admin); p3 = &$skip (true records nothing) |
| `NOTIFY_USER_TRACKING_RECORDED` | storefront and admin | p1 = ['record' => ..., 'id' => tracking_id] |
| `NOTIFY_ADMIN_USER_TRACKING_ACTION` | Tools > User Tracking | p1 = ['action' => POSTed action]; p2 = &$handled |
| `NOTIFY_ADMIN_USER_TRACKING_SESSIONS` | Tools > User Tracking | p1 = ['day' => timestamp]; p2 = &$sessions (grouped, filtered, sorted, before the limit) |
| `NOTIFY_ADMIN_USER_TRACKING_COUNTRY` | Tools > User Tracking | p1 = ['ip' => address]; p2 = &$country (null or ['iso' => 'US', 'name' => ...]) |
| `NOTIFY_ADMIN_USER_TRACKING_PAGE_TOP` | Tools > User Tracking | p1 = ['day' => timestamp]; p2 = &$html, printed above the list |
| `NOTIFY_ADMIN_USER_TRACKING_SESSION_EXTRA` | Tools > User Tracking | p1 = the session; p2 = &$html, printed in its Action cell |
| `NOTIFY_ADMIN_USER_TRACKING_FILTERS` | Tools > User Tracking | p1 = the page's GET view; p2 = &$html, printed inside the filter form |

Through `NOTIFY_ADMIN_USER_TRACKING_SESSIONS` an add-on may also set a session's `'badges'` (HTML after the visitor's name) and a click's `'extra'` (HTML after that page's title). Both are printed as given, so escape what you put in them. An add-on's own GET fields need registering with `AdminRequestSanitizer`, scoped to page `user_tracking`.

The table is `TABLE_USER_TRACKING` (`user_tracking` plus your prefix); its key is `tracking_id`.
