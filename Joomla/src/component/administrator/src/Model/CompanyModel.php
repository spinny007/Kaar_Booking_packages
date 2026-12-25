<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

final class CompanyModel extends EntityModel
{
    public function validate($form, $data, $group = null)
    {
        $data = parent::validate($form, $data, $group);

        if ($data !== false && (string) ($data['registration_number'] ?? '') !== '' && $this->exists('#__kaar_companies', 'registration_number', (string) $data['registration_number'], (int) $data['id'])) {
            return $this->reject('Another organisation already has this registration number.');
        }

        return $data;
    }

    public function save($data): bool
    {
        if (!(int) ($data['id'] ?? 0)) {
            $data['created_by'] = (int) Factory::getApplication()->getIdentity()->id;
        }

        return parent::save($data);
    }
}
