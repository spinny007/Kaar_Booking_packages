<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Log\Log;
use Psr\Container\ContainerInterface;

final class KaarBookingComponent extends MVCComponent implements BootableExtensionInterface
{
    private Services $services;

    /** Joomla drops log entries that no logger has asked for. */
    public function boot(ContainerInterface $container): void
    {
        Log::addLogger(['text_file' => 'com_kaarbooking.php'], Log::ALL & ~Log::DEBUG, ['kaarbooking']);
    }

    public function setServices(Services $services): void
    {
        $this->services = $services;
    }

    public function services(): Services
    {
        return $this->services;
    }
}
