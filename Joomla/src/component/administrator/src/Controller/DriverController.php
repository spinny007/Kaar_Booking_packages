<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

final class DriverController extends EntityController
{
    protected $view_list = 'drivers';

    protected const IMAGE = ['driver', 'profile', 1, 1];
}
