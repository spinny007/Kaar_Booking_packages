<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

final class VehicleController extends EntityController
{
    protected $view_list = 'vehicles';

    protected const IMAGE = ['vehicle', 'profile', 1, 1];
}
