<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Api\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
final class PaymentsController extends BaseJsonController
{
    private function db(): \Joomla\Database\DatabaseInterface
    {
        return $this->services()->db();
    }

    public function create(): never
    {
        $this->requireAuthenticated();
        $booking = $this->ownBooking((string) ($this->jsonBody()['bookingReference'] ?? ''));

        try {
            $this->respond(['data' => $this->services()->payments()->startOnline($booking)], 201);
        } catch (\DomainException $error) {
            $this->respond(['code' => 'not_payable', 'message' => $error->getMessage()], 409);
        } catch (\RuntimeException) {
            $this->respond(['code' => 'provider_error', 'message' => 'Payment order was not created.'], 502);
        }
    }

    public function verify(): never
    {
        $this->requireAuthenticated();
        $body = $this->jsonBody();
        $orderId = (string) ($body['razorpay_order_id'] ?? '');
        $db = $this->db();
        $reference = (string) $db->setQuery(
            'SELECT b.reference FROM #__kaar_payments p INNER JOIN #__kaar_bookings b ON b.id = p.booking_id WHERE p.provider_order_id <> ' . $db->quote('') . ' AND p.provider_order_id = ' . $db->quote($orderId)
        )->loadResult();
        $booking = $this->ownBooking($reference);

        try {
            $this->services()->payments()->completeCheckout((int) $booking['id'], $orderId, (string) ($body['razorpay_payment_id'] ?? ''), (string) ($body['razorpay_signature'] ?? ''), (int) $this->app->getIdentity()->id);
        } catch (\DomainException $error) {
            $this->respond(['code' => 'payment_not_verified', 'message' => $error->getMessage()], 409);
        } catch (\RuntimeException) {
            $this->respond(['code' => 'payment_mismatch', 'message' => 'The payment could not be checked. Do not pay again; contact us.'], 502);
        }

        $this->respond(['data' => ['verified' => true, 'bookingStatus' => $this->services()->bookings()->find((int) $booking['id'])['status']]]);
    }

    /** @return array<string, mixed> */
    private function ownBooking(string $reference): array
    {
        $booking = $this->services()->bookings()->findByReference($reference);

        if (!$booking || (int) $booking['created_by'] !== (int) $this->app->getIdentity()->id) {
            $this->respond(['code' => 'not_found', 'message' => 'Booking not found.'], 404);
        }

        return $booking;
    }

    public function webhook():never
    {
        $raw=file_get_contents('php://input')?:'';
        $headers=$this->requestHeaders();
        try {
            $payload=$this->services()->gateway()->verifyWebhook($raw,$headers);
        } catch (\Throwable) {
            $this->respond(['code'=>'invalid_signature','message'=>'The webhook could not be verified.'],401);
        }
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
        $this->services()->payments()->recordCapture($orderId,$paymentId,(int)($entity['amount']??-1),(string)($entity['currency']??''));
    }
}
