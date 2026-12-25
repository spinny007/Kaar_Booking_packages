<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

final class VehicletypeModel extends EntityModel
{
    public function validate($form, $data, $group = null)
    {
        $data = parent::validate($form, $data, $group);

        if ($data !== false && !(int) $data['with_driver'] && !(int) $data['self_drive']) {
            return $this->reject('Allow with-driver bookings, self-drive bookings or both.');
        }

        return $data;
    }

    public function save($data): bool
    {
        if (!(int) ($data['id'] ?? 0)) {
            $data['alias'] = $this->alias((string) $data['title']);
        }

        return parent::save($data);
    }
}
