<?php
namespace KaarBooking\Component\KaarBooking\Administrator\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory; use Joomla\CMS\MVC\Controller\BaseController; use Joomla\CMS\Router\Route; use Joomla\CMS\Session\Session; use Joomla\Database\DatabaseInterface; use KaarBooking\Component\KaarBooking\Administrator\Application\Compliance\ComplianceRecalculationService; use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\AllocationPolicy; use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus; use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingReference; use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;
final class BookingController extends BaseController
{
    public function createPhone():void
    {
        Session::checkToken('post') or jexit('Invalid token');$user=$this->app->getIdentity();if(!$user->authorise('core.create','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);$name=trim($this->input->post->getString('customer_name',''));$phone=trim($this->input->post->getString('customer_phone',''));$departureRaw=$this->input->post->getString('departure_at','');$product=$this->input->post->getCmd('product_type');if($name===''||$phone===''||!in_array($product,['vehicle','package'],true))throw new \DomainException('Customer, phone and booking product are required.');try{$departure=new \DateTimeImmutable($departureRaw,new \DateTimeZone('UTC'));}catch(\Throwable){throw new \DomainException('Valid departure date and time are required.');}if($departure<=new \DateTimeImmutable('now',new \DateTimeZone('UTC')))throw new \DomainException('Departure must be in the future.');$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$serviceType=$this->input->post->getCmd('service_type',$product==='package'?'tour_package':'outstation_one_way');$allowedServices=['outstation_one_way','outstation_round_trip','airport','hourly','half_day','full_day','tour_package','wedding_event'];if(!in_array($serviceType,$allowedServices,true))throw new \DomainException('A valid service type is required.');$row=(object)['reference'=>BookingReference::generate($now),'source'=>'phone','product_type'=>$product==='package'?'tour_package':'scheduled_vehicle','service_type'=>$serviceType,'customer_id'=>null,'customer_name'=>mb_substr($name,0,190),'customer_email'=>mb_substr(trim($this->input->post->getString('customer_email','')),0,190),'customer_phone'=>mb_substr($phone,0,40),'package_id'=>$product==='package'?($this->input->post->getInt('package_id')?:null):null,'departure_id'=>null,'vehicle_type_id'=>$product==='vehicle'?($this->input->post->getInt('vehicle_type_id')?:null):null,'origin_text'=>mb_substr(trim($this->input->post->getString('origin_text','')),0,500),'destination_text'=>mb_substr(trim($this->input->post->getString('destination_text','')),0,500),'stops_json'=>'[]','departure_at'=>$departure->format('Y-m-d H:i:s'),'return_at'=>null,'passengers'=>max(1,$this->input->post->getInt('passengers',1)),'driver_mode'=>$this->input->post->getCmd('driver_mode','with_driver'),'status'=>'pending_admin_review','payment_status'=>'unpaid','pricing_snapshot'=>null,'total_amount'=>max(0,$this->input->post->getFloat('total_amount')),'currency'=>'INR','admin_notes'=>trim($this->input->post->getString('admin_notes','')),'created_by'=>(int)$user->id,'created'=>$now->format('Y-m-d H:i:s'),'modified_by'=>0,'modified'=>null,'version'=>1];$db->insertObject('#__kaar_bookings',$row,'id');$history=(object)['booking_id'=>$row->id,'from_status'=>null,'to_status'=>'pending_admin_review','actor_id'=>(int)$user->id,'reason'=>'Created from customer phone call','correlation_id'=>bin2hex(random_bytes(12)),'created'=>$now->format('Y-m-d H:i:s')];$db->insertObject('#__kaar_booking_history',$history);$this->app->enqueueMessage('Phone booking '.$row->reference.' created for manual review.','success');$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=bookings',false));
    }
    public function transition(): void
    {
        Session::checkToken('post') or jexit('Invalid token');$user=$this->app->getIdentity();if(!$user->authorise('kaarbooking.booking.confirm','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $id=$this->input->post->getInt('id');$nextRaw=$this->input->post->getCmd('status');$reason=trim($this->input->post->getString('reason',''));
        try{$next=BookingStatus::from($nextRaw);if($next===BookingStatus::Allocated)throw new \DomainException('Use the vehicle and driver allocation action.');if(in_array($next,[BookingStatus::Rejected,BookingStatus::Cancelled],true)&&$reason==='')throw new \DomainException('A reason is required for rejection or cancellation.');$db=Factory::getContainer()->get(DatabaseInterface::class);$q=$db->getQuery(true)->select(['status','version'])->from($db->quoteName('#__kaar_bookings'))->where($db->quoteName('id').'='.(int)$id);$currentRow=$db->setQuery($q)->loadAssoc();if(!$currentRow)throw new \DomainException('Booking not found');$current=BookingStatus::from($currentRow['status']);if(!$current->canTransitionTo($next,false))throw new \DomainException('Invalid scheduled booking transition');$now=Factory::getDate()->toSql();$update=$db->getQuery(true)->update($db->quoteName('#__kaar_bookings'))->set($db->quoteName('status').'='.$db->quote($next->value))->set($db->quoteName('modified').'='.$db->quote($now))->set($db->quoteName('modified_by').'='.(int)$user->id)->set($db->quoteName('version').'='.$db->quoteName('version').'+1')->where($db->quoteName('id').'='.(int)$id)->where($db->quoteName('version').'='.(int)$currentRow['version']);$db->setQuery($update)->execute();if($db->getAffectedRows()!==1)throw new \RuntimeException('Booking changed by another user; refresh and try again.');$history=(object)['booking_id'=>$id,'from_status'=>$current->value,'to_status'=>$next->value,'actor_id'=>(int)$user->id,'reason'=>$reason,'correlation_id'=>bin2hex(random_bytes(12)),'created'=>$now];$db->insertObject('#__kaar_booking_history',$history);$this->app->enqueueMessage('Booking updated.','success');}catch(\Throwable $error){$this->app->enqueueMessage($error->getMessage(),'error');}
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=bookings',false));
    }
    public function verifyManualPayment():void
    {
        Session::checkToken('post') or jexit('Invalid token');$user=$this->app->getIdentity();if(!$user->authorise('kaarbooking.booking.confirm','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $id=$this->input->post->getInt('id');$reference=mb_substr(trim((string)$this->input->post->getString('payment_reference','')),0,190);if($id<1||$reference==='')throw new \DomainException('Payment reference is required.');$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$booking=$db->setQuery($db->getQuery(true)->select(['id','status','total_amount','currency'])->from('#__kaar_bookings')->where('id='.(int)$id),0,1)->loadObject();if(!$booking||$booking->status!=='pending_payment'||(float)$booking->total_amount<=0)throw new \DomainException('Booking is not awaiting a quoted payment.');$now=Factory::getDate()->toSql();$idem='manual:'.$id.':'.hash('sha256',$reference);$db->transactionStart();
        try{$payment=(object)['booking_id'=>$id,'provider'=>'manual','provider_order_id'=>'','provider_payment_id'=>$reference,'idempotency_key'=>$idem,'amount'=>$booking->total_amount,'currency'=>$booking->currency,'status'=>'verified','verified_at'=>$now,'created'=>$now,'modified'=>null];$db->insertObject('#__kaar_payments',$payment,'id');$q=$db->getQuery(true)->update('#__kaar_bookings')->set("payment_status='paid'")->set("status='paid_pending_confirmation'")->set('modified='.$db->quote($now))->set('modified_by='.(int)$user->id)->set('version=version+1')->where('id='.(int)$id)->where("status='pending_payment'");$db->setQuery($q)->execute();if($db->getAffectedRows()!==1)throw new \RuntimeException('Booking changed; refresh and try again.');$history=(object)['booking_id'=>$id,'from_status'=>'pending_payment','to_status'=>'paid_pending_confirmation','actor_id'=>(int)$user->id,'reason'=>'Manual payment verified: '.$reference,'correlation_id'=>bin2hex(random_bytes(12)),'created'=>$now];$db->insertObject('#__kaar_booking_history',$history);$db->transactionCommit();$this->app->enqueueMessage('Manual payment verified; booking still requires confirmation.','success');}catch(\Throwable $e){$db->transactionRollback();throw $e;}$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=bookings',false));
    }

    public function allocate(): void
    {
        Session::checkToken('post') or jexit('Invalid token');
        $user = $this->app->getIdentity();

        if (!$user->authorise('kaarbooking.booking.allocate', 'com_kaarbooking')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $bookingId = $this->input->post->getInt('id');
        $vehicleId = $this->input->post->getInt('vehicle_id');
        $driverId = $this->input->post->getInt('driver_id') ?: null;
        $reason = mb_substr(trim($this->input->post->getString('reason', '')), 0, 500);

        if ($bookingId < 1 || $vehicleId < 1) {
            throw new \DomainException('A booking and vehicle are required.');
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->transactionStart();

        try {
            $bookingQuery = $db->getQuery(true)
                ->select(['id', 'status', 'version', 'departure_at', 'return_at', 'passengers', 'vehicle_type_id', 'driver_mode'])
                ->from($db->quoteName('#__kaar_bookings'))
                ->where($db->quoteName('id') . ' = ' . $bookingId);
            $booking = $db->setQuery((string) $bookingQuery . ' FOR UPDATE')->loadAssoc();

            if (!$booking) {
                throw new \DomainException('Booking not found.');
            }

            $vehicleQuery = $db->getQuery(true)
                ->select([
                    'v.id', 'v.vehicle_type_id', 'v.operational_status', 'v.compliance_status', 'v.state',
                    'vt.passenger_capacity', 'vt.with_driver', 'vt.self_drive',
                ])
                ->from($db->quoteName('#__kaar_vehicles', 'v'))
                ->join('INNER', $db->quoteName('#__kaar_vehicle_types', 'vt') . ' ON vt.id = v.vehicle_type_id')
                ->where('v.id = ' . $vehicleId);
            $vehicle = $db->setQuery((string) $vehicleQuery . ' FOR UPDATE')->loadAssoc();

            if (!$vehicle) {
                throw new \DomainException('Vehicle not found.');
            }

            $driver = null;

            if ($driverId !== null) {
                $driverQuery = $db->getQuery(true)
                    ->select(['id', 'status', 'compliance_status'])
                    ->from($db->quoteName('#__kaar_drivers'))
                    ->where($db->quoteName('id') . ' = ' . (int) $driverId);
                $driver = $db->setQuery((string) $driverQuery . ' FOR UPDATE')->loadAssoc();

                if (!$driver) {
                    throw new \DomainException('Driver not found.');
                }
            }

            $startsAt = (string) $booking['departure_at'];
            $endsAt = (string) ($booking['return_at'] ?: (new \DateTimeImmutable($startsAt, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d H:i:s'));
            $vehicleConflict = $this->hasResourceConflict($db, 'vehicle', $vehicleId, $startsAt, $endsAt, $bookingId);
            $driverConflict = $driverId !== null && $this->hasResourceConflict($db, 'driver', $driverId, $startsAt, $endsAt, $bookingId);

            $coverageEnd = new \DateTimeImmutable($endsAt, new \DateTimeZone('UTC'));
            $compliance = new ComplianceRecalculationService($db, new ComplianceEvaluator());

            if (!$compliance->isCoveredThrough('vehicle', $vehicleId, $coverageEnd)) {
                throw new \DomainException('The selected vehicle documents do not remain valid through the booking end time.');
            }

            if ($driverId !== null && !$compliance->isCoveredThrough('driver', $driverId, $coverageEnd)) {
                throw new \DomainException('The selected driver documents do not remain valid through the booking end time.');
            }

            (new AllocationPolicy())->assertEligible($booking, $vehicle, $driver, $vehicleConflict, $driverConflict);

            $now = Factory::getDate()->toSql();
            $correlationId = bin2hex(random_bytes(12));
            $vehicleResource = (object) [
                'booking_id' => $bookingId,
                'resource_type' => 'vehicle',
                'resource_id' => $vehicleId,
                'status' => 'allocated',
                'hold_expires_at' => null,
                'created' => $now,
            ];
            $db->insertObject('#__kaar_booking_resources', $vehicleResource, 'id');

            if ($driverId !== null) {
                $driverResource = (object) [
                    'booking_id' => $bookingId,
                    'resource_type' => 'driver',
                    'resource_id' => $driverId,
                    'status' => 'allocated',
                    'hold_expires_at' => null,
                    'created' => $now,
                ];
                $db->insertObject('#__kaar_booking_resources', $driverResource, 'id');
            }

            $update = $db->getQuery(true)
                ->update($db->quoteName('#__kaar_bookings'))
                ->set($db->quoteName('status') . ' = ' . $db->quote(BookingStatus::Allocated->value))
                ->set($db->quoteName('modified') . ' = ' . $db->quote($now))
                ->set($db->quoteName('modified_by') . ' = ' . (int) $user->id)
                ->set($db->quoteName('version') . ' = ' . $db->quoteName('version') . ' + 1')
                ->where($db->quoteName('id') . ' = ' . $bookingId)
                ->where($db->quoteName('version') . ' = ' . (int) $booking['version'])
                ->where($db->quoteName('status') . ' = ' . $db->quote(BookingStatus::Confirmed->value));
            $db->setQuery($update)->execute();

            if ($db->getAffectedRows() !== 1) {
                throw new \RuntimeException('Booking changed by another operator; refresh and try again.');
            }

            $history = (object) [
                'booking_id' => $bookingId,
                'from_status' => BookingStatus::Confirmed->value,
                'to_status' => BookingStatus::Allocated->value,
                'actor_id' => (int) $user->id,
                'reason' => $reason !== '' ? $reason : 'Vehicle and driver allocated by administrator',
                'correlation_id' => $correlationId,
                'created' => $now,
            ];
            $db->insertObject('#__kaar_booking_history', $history);
            $audit = (object) [
                'actor_id' => (int) $user->id,
                'action' => 'booking.resources_allocated',
                'subject_type' => 'booking',
                'subject_id' => $bookingId,
                'correlation_id' => $correlationId,
                'ip_hash' => null,
                'metadata_json' => json_encode(['vehicleId' => $vehicleId, 'driverId' => $driverId], JSON_THROW_ON_ERROR),
                'created' => $now,
            ];
            $db->insertObject('#__kaar_audit_log', $audit);

            $db->transactionCommit();
            $this->app->enqueueMessage('Vehicle and driver allocation recorded.', 'success');
        } catch (\Throwable $error) {
            $db->transactionRollback();
            $this->app->enqueueMessage($error->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=bookings', false));
    }

    private function hasResourceConflict(
        DatabaseInterface $db,
        string $resourceType,
        int $resourceId,
        string $startsAt,
        string $endsAt,
        int $excludedBookingId
    ): bool {
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kaar_booking_resources', 'br'))
            ->join('INNER', $db->quoteName('#__kaar_bookings', 'b') . ' ON b.id = br.booking_id')
            ->where('br.resource_type = ' . $db->quote($resourceType))
            ->where('br.resource_id = ' . $resourceId)
            ->where('br.status = ' . $db->quote('allocated'))
            ->where('br.booking_id <> ' . $excludedBookingId)
            ->where('b.status IN (' . implode(',', array_map([$db, 'quote'], ['confirmed', 'allocated', 'in_progress'])) . ')')
            ->where('b.departure_at < ' . $db->quote($endsAt))
            ->where('COALESCE(b.return_at, DATE_ADD(b.departure_at, INTERVAL 1 DAY)) > ' . $db->quote($startsAt));

        return (int) $db->setQuery($query)->loadResult() > 0;
    }
}


