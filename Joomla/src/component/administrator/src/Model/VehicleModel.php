<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

final class VehicleModel extends EntityModel
{
    public function validate($form, $data, $group = null)
    {
        $data = parent::validate($form, $data, $group);

        if ($data === false) {
            return false;
        }

        $id = (int) $data['id'];
        $data['registration_number'] = strtoupper(preg_replace('/\s+/', ' ', trim((string) $data['registration_number'])));

        if ($this->exists('#__kaar_vehicles', 'registration_number', $data['registration_number'], $id)) {
            return $this->reject('Another vehicle already has this registration number.');
        }

        // A failed inspection blocks the vehicle. Only a passed inspection may clear that.
        if ($id > 0 && $data['operational_status'] === 'active' && $this->getItem($id)->operational_status === 'blocked') {
            return $this->reject('This vehicle failed its inspection. Record a passed inspection to make it active.');
        }

        return $data;
    }
}
