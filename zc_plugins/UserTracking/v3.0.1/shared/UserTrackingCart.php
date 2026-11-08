<?php
/**
 * User Tracking -- what is in a visitor's cart right now.
 *
 * Core's Who's Online class already knows how to read a cart out of another
 * session's stored data without disturbing the admin's own session (and, on
 * v3.0.0, how to survive a corrupt one). Its inspectSessionCart() is
 * protected, the same on every release 1.5.8 -> 3.0.0, so this subclass only
 * opens a door to it. v1.5.x of this plugin did the session swap by hand.
 *
 * Admin only. Require it only when class_exists('WhosOnline') is true.
 *
 * @package  UserTracking
 * @license  GNU General Public License v2.0 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 */

class UserTrackingCart extends WhosOnline
{
    public function __construct()
    {
        // No garbage collection of whos_online and no full retrieve: just a reader.
        parent::__construct(false, true);
    }

    /**
     * The cart of a live storefront session: ['products' => [...], 'total' =>
     * formatted subtotal], [] for a session with no cart, or null when the
     * session has ended (or can't be read).
     *
     * @param queryFactory $db
     */
    public function forSession($db, string $sessionId, int $now): ?array
    {
        if ($sessionId === '') {
            return null;
        }
        $s = $db->Execute(
            "SELECT value FROM " . TABLE_SESSIONS
            . " WHERE sesskey = '" . $db->prepare_input($sessionId) . "' AND expiry > " . (int)$now . " LIMIT 1"
        );
        if ($s->EOF) {
            return null;
        }
        $data = (string)$s->fields['value'];
        if (trim($data) === '') {
            return [];
        }
        try {
            $cart = $this->inspectSessionCart($sessionId, $data);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($cart) || !isset($cart['products'])) {
            return [];
        }
        return ['products' => (array)$cart['products'], 'total' => (string)($cart['total'] ?? '')];
    }
}
