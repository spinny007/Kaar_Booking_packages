<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Security;

defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;

/**
 * Turns a Kaar access token into a user for Kaar API routes only.
 * Joomla's own API login never sees these tokens, so they open no other Joomla route.
 */
final class ApiSessionAuthenticator
{
    public function __construct(private readonly DatabaseInterface $db, private readonly UserFactoryInterface $users)
    {
    }

    public function user(string $authorization): ?User
    {
        if (preg_match('/^Bearer\s+(kba_[A-Za-z0-9_-]{40,})$/i', trim($authorization), $match) !== 1) {
            return null;
        }

        $now = $this->db->quote(gmdate('Y-m-d H:i:s'));
        $session = $this->db->setQuery(
            'SELECT id, user_id FROM #__kaar_api_sessions WHERE access_hash = ' . $this->db->quote(hash('sha256', $match[1]))
            . ' AND revoked_at IS NULL AND access_expires >= ' . $now
        )->loadAssoc();

        if (!$session) {
            return null;
        }

        $user = $this->users->loadUserById((int) $session['user_id']);

        if (!$this->mayUseCodeLogin($user)) {
            return null;
        }

        $this->db->setQuery('UPDATE #__kaar_api_sessions SET last_used = ' . $now . ' WHERE id = ' . (int) $session['id'])->execute();

        return $user;
    }

    /** An emailed code is weaker than a password with MFA, so staff accounts cannot use it. */
    public function mayUseCodeLogin(User $user): bool
    {
        return (int) $user->id > 0
            && !(int) $user->block
            && !(int) $user->requireReset
            && !$user->authorise('core.admin')
            && !$user->authorise('core.login.admin')
            && !$user->authorise('core.manage', 'com_kaarbooking');
    }
}
