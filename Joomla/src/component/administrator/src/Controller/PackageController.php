<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

final class PackageController extends EntityController
{
    protected $view_list = 'packages';

    protected const IMAGE = ['package', 'gallery', 2, 4];
}
