<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

final class DriverModel extends EntityModel
{
    public function validate($form, $data, $group = null)
    {
        $data = parent::validate($form, $data, $group);

        if ($data === false) {
            return false;
        }

        $id = (int) $data['id'];
        $licence = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $data['licence_number']));

        if ($licence !== '' ? strlen($licence) < 5 : $id === 0) {
            return $this->reject('Enter a valid driving licence number.');
        }

        if ($licence !== '' && $this->exists('#__kaar_drivers', 'licence_number_hash', $this->licenceHash($licence), $id)) {
            return $this->reject('Another driver already has this driving licence number.');
        }

        $born = \DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $data['date_of_birth'], 0, 10));

        if (!$born || $born > (new \DateTimeImmutable('today'))->modify('-18 years')) {
            return $this->reject('A driver must be at least 18 years old.');
        }

        if ((int) ($data['user_id'] ?? 0) > 0 && $this->exists('#__kaar_drivers', 'user_id', (string) (int) $data['user_id'], $id)) {
            return $this->reject('Another driver already uses this Joomla account.');
        }

        $data['date_of_birth'] = $born->format('Y-m-d');
        $data['licence_number'] = $licence;

        return $data;
    }

    public function save($data): bool
    {
        $licence = (string) ($data['licence_number'] ?? '');
        unset($data['licence_number']);

        // The full licence number is never stored.
        if ($licence !== '') {
            $data['licence_number_masked'] = '••••' . substr($licence, -4);
            $data['licence_number_hash'] = $this->licenceHash($licence);
        }

        $data['phone_masked'] = '••••' . substr(preg_replace('/\D/', '', (string) $data['phone']), -4);

        return parent::save($data);
    }

    private function licenceHash(string $licence): string
    {
        return hash_hmac('sha256', $licence, (string) Factory::getApplication()->get('secret'));
    }
}
