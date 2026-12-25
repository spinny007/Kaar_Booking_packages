<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Api\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Component\ComponentHelper;use Joomla\CMS\Factory;use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Payment\RazorpayGateway;
final class PaymentsController extends BaseJsonController
{
    private function db(){return Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);}
    private function body():array{$raw=file_get_contents('php://input');$data=json_decode($raw?:'{}',true,64);return is_array($data)?$data:[];}
    private function gateway():RazorpayGateway{$p=ComponentHelper::getParams('com_kaarbooking');if($p->get('payment_provider','razorpay')!=='razorpay')$this->respond(['code'=>'payments_disabled','message'=>'Online payments are disabled.'],503);return RazorpayGateway::fromEnvironment(trim((string)$p->get('razorpay_key_id','')));}
    public function create():never
    {
        $this->requireAuthenticated();$body=$this->body();$reference=trim((string)($body['bookingReference']??''));$db=$this->db();$user=$this->app->getIdentity();$q=$db->getQuery(true)->select(['id','reference','status','total_amount','currency'])->from('#__kaar_bookings')->where('reference='.$db->quote($reference))->where('created_by='.(int)$user->id);$booking=$db->setQuery($q,0,1)->loadObject();if(!$booking)$this->respond(['code'=>'not_found','message'=>'Booking not found.'],404);if($booking->status!=='pending_payment'||(float)$booking->total_amount<=0)$this->respond(['code'=>'not_payable','message'=>'Booking is not ready for payment.'],409);$existing=$db->setQuery($db->getQuery(true)->select(['provider_order_id','status'])->from('#__kaar_payments')->where('booking_id='.(int)$booking->id)->where("provider='razorpay'")->order('id DESC'),0,1)->loadAssoc();if($existing&&$existing['provider_order_id']!=='')$this->respond(['data'=>['keyId'=>$this->gateway()->publicKey(),'orderId'=>$existing['provider_order_id'],'amount'=>(int)round((float)$booking->total_amount*100),'currency'=>$booking->currency,'bookingReference'=>$booking->reference]]);
        $idem='rzp-order:'.$booking->id.':'.$booking->reference;$order=$this->gateway()->createOrder($booking->reference,$idem,(int)round((float)$booking->total_amount*100),$booking->currency);if(empty($order['id']))$this->respond(['code'=>'provider_error','message'=>'Payment order was not created.'],502);$now=Factory::getDate()->toSql();$row=(object)['booking_id'=>(int)$booking->id,'provider'=>'razorpay','provider_order_id'=>(string)$order['id'],'provider_payment_id'=>'','idempotency_key'=>$idem,'amount'=>$booking->total_amount,'currency'=>$booking->currency,'status'=>'created','verified_at'=>null,'created'=>$now,'modified'=>null];try{$db->insertObject('#__kaar_payments',$row,'id');}catch(\Throwable $error){$saved=$db->setQuery($db->getQuery(true)->select('provider_order_id')->from('#__kaar_payments')->where('idempotency_key='.$db->quote($idem)),0,1)->loadResult();if(!$saved)throw $error;$order['id']=$saved;}$this->respond(['data'=>['keyId'=>$this->gateway()->publicKey(),'orderId'=>$order['id'],'amount'=>(int)round((float)$booking->total_amount*100),'currency'=>$booking->currency,'bookingReference'=>$booking->reference]],201);
    }
    public function verify():never
    {
        $this->requireAuthenticated();$body=$this->body();$orderId=(string)($body['razorpay_order_id']??'');$paymentId=(string)($body['razorpay_payment_id']??'');$signature=(string)($body['razorpay_signature']??'');$db=$this->db();$user=$this->app->getIdentity();$q=$db->getQuery(true)->select(['p.id AS payment_row_id','p.booking_id','p.provider_order_id','p.amount','p.currency','b.created_by','b.status'])->from('#__kaar_payments p')->join('INNER','#__kaar_bookings b ON b.id=p.booking_id')->where('p.provider_order_id='.$db->quote($orderId))->where('b.created_by='.(int)$user->id);$row=$db->setQuery($q,0,1)->loadObject();if(!$row)$this->respond(['code'=>'not_found','message'=>'Payment order not found.'],404);$gateway=$this->gateway();if(!$gateway->verifyCheckout($row->provider_order_id,$paymentId,$signature))$this->respond(['code'=>'invalid_signature','message'=>'Payment verification failed.'],401);$remote=$gateway->fetchPayment($paymentId);if(($remote['order_id']??'')!==$row->provider_order_id||($remote['status']??'')!=='captured'||(int)($remote['amount']??0)!==(int)round((float)$row->amount*100)||strtoupper((string)($remote['currency']??''))!==strtoupper($row->currency))$this->respond(['code'=>'payment_mismatch','message'=>'Captured payment details do not match the booking.'],409);$this->complete((int)$row->payment_row_id,(int)$row->booking_id,$paymentId);$this->respond(['data'=>['verified'=>true,'bookingStatus'=>'paid_pending_confirmation']]);
    }
    public function webhook():never
    {
        $raw=file_get_contents('php://input')?:'';
        $headers=$this->requestHeaders();
        $payload=$this->gateway()->verifyWebhook($raw,$headers);
        $eventId=mb_substr((string)($headers['x-razorpay-event-id']??hash('sha256',$raw)),0,190);
        $db=$this->db();
        $now=Factory::getDate()->toSql();
        try {
            $webhook=(object)['provider'=>'razorpay','event_id'=>$eventId,'event_type'=>mb_substr((string)($payload['event']??''),0,100),'payload_hash'=>hash('sha256',$raw),'status'=>'received','processed_at'=>null,'created'=>$now];$db->insertObject('#__kaar_webhook_events',$webhook,'id');
        } catch (\Throwable $error) {
            $existing=$db->setQuery($db->getQuery(true)->select(['status','payload_hash'])->from('#__kaar_webhook_events')->where('provider='.$db->quote('razorpay'))->where('event_id='.$db->quote($eventId)),0,1)->loadObject();
            if(!$existing)throw $error;
            if(!hash_equals((string)$existing->payload_hash,hash('sha256',$raw)))throw new \RuntimeException('Webhook event identifier was reused with a different payload.');
            if($existing->status==='processed')$this->respond(['accepted'=>true,'duplicate'=>true]);
        }
        $claim=$db->getQuery(true)->update('#__kaar_webhook_events')->set("status='processing'")->where('provider='.$db->quote('razorpay'))->where('event_id='.$db->quote($eventId))->where("status IN ('received','failed')");
        $db->setQuery($claim)->execute();
        if($db->getAffectedRows()!==1)$this->respond(['accepted'=>false,'retry'=>true],409);
        try {
            if(($payload['event']??'')==='payment.captured')$this->processCapturedWebhook($payload);
            $db->setQuery($db->getQuery(true)->update('#__kaar_webhook_events')->set("status='processed'")->set('processed_at='.$db->quote(Factory::getDate()->toSql()))->where('provider='.$db->quote('razorpay'))->where('event_id='.$db->quote($eventId))->where("status='processing'"))->execute();
        } catch (\Throwable $error) {
            $db->setQuery($db->getQuery(true)->update('#__kaar_webhook_events')->set("status='failed'")->where('provider='.$db->quote('razorpay'))->where('event_id='.$db->quote($eventId))->where("status='processing'"))->execute();
            throw $error;
        }
        $this->respond(['accepted'=>true]);
    }
    private function requestHeaders():array
    {
        $headers=[];
        foreach((function_exists('getallheaders')?getallheaders():[]) as $name=>$value)$headers[strtolower((string)$name)]=(string)$value;
        foreach(['x-razorpay-signature'=>'HTTP_X_RAZORPAY_SIGNATURE','x-razorpay-event-id'=>'HTTP_X_RAZORPAY_EVENT_ID'] as $name=>$serverKey){$value=(string)$this->app->getInput()->server->getString($serverKey,'');if($value!==''&&!isset($headers[$name]))$headers[$name]=$value;}
        return $headers;
    }
    private function processCapturedWebhook(array $payload):void
    {
        $entity=$payload['payload']['payment']['entity']??[];
        $orderId=(string)($entity['order_id']??'');
        $paymentId=(string)($entity['id']??'');
        if($orderId===''||$paymentId==='')throw new \RuntimeException('Captured payment webhook is missing identifiers.');
        $db=$this->db();
        $q=$db->getQuery(true)->select(['id','booking_id','amount','currency'])->from('#__kaar_payments')->where('provider='.$db->quote('razorpay'))->where('provider_order_id='.$db->quote($orderId));
        $row=$db->setQuery($q,0,1)->loadObject();
        if(!$row)throw new \RuntimeException('Captured payment does not match a known order.');
        if((int)($entity['amount']??-1)!==(int)round((float)$row->amount*100)||strtoupper((string)($entity['currency']??''))!==strtoupper((string)$row->currency))throw new \RuntimeException('Captured payment amount or currency does not match.');
        $this->complete((int)$row->id,(int)$row->booking_id,$paymentId);
    }
    private function complete(int $paymentRowId,int $bookingId,string $paymentId):void
    {
        $db=$this->db();$now=Factory::getDate()->toSql();$db->transactionStart();try{$db->setQuery($db->getQuery(true)->update('#__kaar_payments')->set('provider_payment_id='.$db->quote($paymentId))->set("status='captured'")->set('verified_at='.$db->quote($now))->set('modified='.$db->quote($now))->where('id='.$paymentRowId)->where("status <> 'captured'"))->execute();$db->setQuery($db->getQuery(true)->update('#__kaar_bookings')->set("payment_status='paid'")->set("status='paid_pending_confirmation'")->set('modified='.$db->quote($now))->set('version=version+1')->where('id='.$bookingId)->where("status='pending_payment'"))->execute();$db->transactionCommit();}catch(\Throwable $e){$db->transactionRollback();throw $e;}
    }
}
