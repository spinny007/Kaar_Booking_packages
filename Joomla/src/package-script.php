<?php
declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class Pkg_KaarbookingInstallerScript
{
    public function postflight(string $type, object $parent): void
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return;
        }

        $db=Factory::getContainer()->get(DatabaseInterface::class);
        foreach ([
            ['webservices','kaarbooking'],
            ['task','kaarbooking'],
        ] as [$folder,$element]) {
            $query=$db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled').' = 1')
                ->where($db->quoteName('type').' = '.$db->quote('plugin'))
                ->where($db->quoteName('folder').' = '.$db->quote($folder))
                ->where($db->quoteName('element').' = '.$db->quote($element));
            $db->setQuery($query)->execute();
        }

        // Before 0.10.0 the api-authentication plugin let a Kaar token sign in to every Joomla API route.
        // Kaar routes now check the token themselves, so the plugin must stay off.
        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled').' = 0')
            ->where($db->quoteName('type').' = '.$db->quote('plugin'))
            ->where($db->quoteName('folder').' = '.$db->quote('api-authentication'))
            ->where($db->quoteName('element').' = '.$db->quote('kaarbooking')))->execute();
    }
}
