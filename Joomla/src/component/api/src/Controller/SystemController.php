<?php
declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;

final class SystemController extends BaseJsonController
{
    public function display($cachable=false,$urlparams=[]): never
    {
        $params=ComponentHelper::getParams('com_kaarbooking');
        $this->respond([
            'data'=>[
                'service'=>'kaar-booking',
                'status'=>'ok',
                'contractVersion'=>'1.0',
                'manualScheduledConfirmation'=>true,
                'capabilities'=>[
                    'scheduledBookings'=>(bool)$params->get('api_booking_enabled',1),
                    'customerKyc'=>(bool)$params->get('api_kyc_enabled',1),
                    'realtimeDispatch'=>(bool)$params->get('api_realtime_enabled',0),
                    'payments'=>(string)$params->get('payment_provider','razorpay'),
                ],
            ],
        ]);
    }
}
