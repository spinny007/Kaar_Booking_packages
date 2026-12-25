<?php

declare(strict_types=1);

namespace KaarBooking\Plugin\ApiAuthentication\KaarBooking\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;

/**
 * Retired in 0.10.0 and kept only so an update replaces the old code.
 *
 * The old version signed Kaar tokens in to every Joomla API route, including for Super Users.
 * Kaar routes now check their own tokens; see Application\Security\ApiSessionAuthenticator.
 */
final class KaarBooking extends CMSPlugin
{
}
