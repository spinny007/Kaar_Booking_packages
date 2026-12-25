<?php
namespace KaarBooking\Component\KaarBooking\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingReference;
use Joomla\CMS\Component\ComponentHelper;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Payment\RazorpayGateway;

final class BookingController extends BaseController
{
    public function startRazorpay():void
    {
        Session::checkToken('post')or jexit(Text::_('JINVALID_TOKEN'));$id=(int)$this->app->getSession()->get('kaar.checkout.booking_id',0);$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$b=$db->setQuery($db->getQuery(true)->select('*')->from('#__kaar_bookings')->where('id='.$id)->where("status='pending_payment'"),0,1)->loadObject();if(!$b)throw new \DomainException('Checkout session expired.');$p=ComponentHelper::getParams('com_kaarbooking');$g=RazorpayGateway::fromEnvironment(trim((string)$p->get('razorpay_key_id','')));$idem='rzp-order:'.$b->id.':'.$b->reference;$orderId=(string)$db->setQuery($db->getQuery(true)->select('provider_order_id')->from('#__kaar_payments')->where('idempotency_key='.$db->quote($idem)),0,1)->loadResult();if($orderId===''){$order=$g->createOrder($b->reference,$idem,(int)round((float)$b->total_amount*100),'INR');$orderId=(string)($order['id']??'');$payment=(object)['booking_id'=>$b->id,'provider'=>'razorpay','provider_order_id'=>$orderId,'provider_payment_id'=>'','idempotency_key'=>$idem,'amount'=>$b->total_amount,'currency'=>'INR','status'=>'created','verified_at'=>null,'created'=>Factory::getDate()->toSql(),'modified'=>null];$db->insertObject('#__kaar_payments',$payment,'id');}$this->app->getSession()->set('kaar.checkout.razorpay',['keyId'=>$g->publicKey(),'orderId'=>$orderId,'amount'=>(int)round((float)$b->total_amount*100),'currency'=>'INR','reference'=>$b->reference,'name'=>$b->customer_name,'email'=>$b->customer_email,'phone'=>$b->customer_phone]);$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=booking&reference='.rawurlencode($b->reference).'&pay=1',false));
    }
    public function verifyRazorpay():void
    {
        Session::checkToken('post')or jexit(Text::_('JINVALID_TOKEN'));$id=(int)$this->app->getSession()->get('kaar.checkout.booking_id',0);$orderId=$this->input->post->getString('razorpay_order_id','');$paymentId=$this->input->post->getString('razorpay_payment_id','');$signature=$this->input->post->getString('razorpay_signature','');$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$q=$db->getQuery(true)->select(['p.id AS payment_id','p.provider_order_id','p.amount','p.currency','b.reference'])->from('#__kaar_payments p')->join('INNER','#__kaar_bookings b ON b.id=p.booking_id')->where('p.booking_id='.$id)->where('p.provider_order_id='.$db->quote($orderId));$row=$db->setQuery($q,0,1)->loadObject();if(!$row)throw new \DomainException('Payment order not found.');$p=ComponentHelper::getParams('com_kaarbooking');$g=RazorpayGateway::fromEnvironment(trim((string)$p->get('razorpay_key_id','')));if(!$g->verifyCheckout($row->provider_order_id,$paymentId,$signature))throw new \RuntimeException('Invalid payment signature.',401);$remote=$g->fetchPayment($paymentId);if(($remote['status']??'')!=='captured'||($remote['order_id']??'')!==$row->provider_order_id||(int)($remote['amount']??0)!==(int)round((float)$row->amount*100)||strtoupper((string)($remote['currency']??''))!==strtoupper($row->currency))throw new \RuntimeException('Captured payment does not match the booking.',409);$now=Factory::getDate()->toSql();$db->transactionStart();try{$db->setQuery($db->getQuery(true)->update('#__kaar_payments')->set('provider_payment_id='.$db->quote($paymentId))->set("status='captured'")->set('verified_at='.$db->quote($now))->where('id='.(int)$row->payment_id))->execute();$db->setQuery($db->getQuery(true)->update('#__kaar_bookings')->set("payment_status='paid'")->set("status='paid_pending_confirmation'")->set('modified='.$db->quote($now))->set('version=version+1')->where('id='.$id)->where("status='pending_payment'"))->execute();$db->transactionCommit();}catch(\Throwable $e){$db->transactionRollback();throw $e;}$this->app->getSession()->clear('kaar.checkout.razorpay');$this->app->enqueueMessage('Payment verified. Your booking is awaiting operator confirmation.','success');$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=paymentresult&result=success',false));
    }
    public function submit(): void
    {
        Session::checkToken('post') or jexit(Text::_('JINVALID_TOKEN'));
        $app = $this->app;
        $input = $app->getInput();

        try {
            $departure = new \DateTimeImmutable($input->post->getString('departure_at',''), new \DateTimeZone('UTC'));
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            if ($departure <= $now) {
                throw new \DomainException('Departure must be in the future.');
            }
            $returnRaw = trim($input->post->getString('return_at',''));
            $return = $returnRaw === '' ? null : new \DateTimeImmutable($returnRaw, new \DateTimeZone('UTC'));
            if ($return && $return <= $departure) {
                throw new \DomainException('Return must be after departure.');
            }

            $serviceTypes = ['outstation_one_way', 'outstation_round_trip', 'airport', 'hourly', 'half_day', 'full_day', 'tour_package'];
            $serviceType = $input->post->getCmd('service_type');
            if (!in_array($serviceType, $serviceTypes, true)) {
                throw new \DomainException('Invalid service type.');
            }

            $name = trim($input->post->getString('customer_name',''));
            $email = trim($input->post->getString('customer_email',''));
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new \DomainException('A valid customer name and email are required.');
            }

            $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
            $reference = BookingReference::generate($now);
            $row = (object) [
                'reference' => $reference, 'source' => 'website', 'product_type' => $serviceType === 'tour_package' ? 'tour_package' : 'vehicle',
                'service_type' => $serviceType, 'customer_id' => null, 'customer_name' => $name, 'customer_email' => $email,
                'customer_phone' => trim($input->post->getString('customer_phone','')), 'package_id' => $input->post->getInt('package_id') ?: null,
                'vehicle_type_id' => $input->post->getInt('vehicle_type_id') ?: null,
                'origin_text' => trim($input->post->getString('origin_text','')), 'destination_text' => trim($input->post->getString('destination_text','')),
                'stops_json' => json_encode(array_values(array_filter($input->post->get('stops', [], 'array'))), JSON_THROW_ON_ERROR),
                'departure_at' => $departure->format('Y-m-d H:i:s'), 'return_at' => $return?->format('Y-m-d H:i:s'),
                'passengers' => max(1, $input->post->getInt('passengers', 1)),
                'driver_mode' => $input->post->getCmd('driver_mode', 'with_driver') === 'self_drive' ? 'self_drive' : 'with_driver',
                'status' => 'pending_admin_review', 'payment_status' => 'unpaid', 'pricing_snapshot' => null,
                'total_amount' => 0, 'currency' => 'INR', 'created_by' => (int) $app->getIdentity()->id,
                'created' => $now->format('Y-m-d H:i:s'), 'modified_by' => 0, 'version' => 1,
            ];
            $db->insertObject('#__kaar_bookings', $row);
            $app->enqueueMessage(Text::sprintf('COM_KAARBOOKING_REQUEST_RECEIVED', $reference), 'success');
        } catch (\Throwable $error) {
            $app->enqueueMessage($error->getMessage(), 'error');
        }

        $target='index.php?option=com_kaarbooking&view=booking'.(isset($reference)?'&reference='.rawurlencode($reference):'');
        $this->setRedirect(Route::_($target, false));
    }
}


