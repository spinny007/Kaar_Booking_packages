<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

final class CompanyController extends EntityController
{
    protected $view_list = 'companies';

    protected const IMAGE = ['company', 'logo', 1, 1];

    protected function afterImages(int $id, array $paths): void
    {
        $row = (object) ['id' => $id, 'logo_path' => $paths[0]];
        $this->app->bootComponent('com_kaarbooking')->services()->db()->updateObject('#__kaar_companies', $row, 'id');
    }
}
