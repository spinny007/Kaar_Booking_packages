<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Payment;
defined('_JEXEC') or die;
use Joomla\CMS\Http\HttpFactory;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\PaymentGatewayInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\RazorpaySignature;
final class RazorpayGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly string $keyId,private readonly string $keySecret,private readonly string $webhookSecret){}
    public static function fromEnvironment(string $keyId):self{return new self($keyId,(string)getenv('KAAR_RAZORPAY_KEY_SECRET'),(string)getenv('KAAR_RAZORPAY_WEBHOOK_SECRET'));}
    public function publicKey():string{return $this->keyId;}
    public function createOrder(string $bookingReference,string $idempotencyKey,int $minorAmount,string $currency):array
    {
        if($minorAmount<100||strtoupper($currency)!=='INR')throw new \DomainException('Razorpay orders require a valid INR amount.');
        return $this->request('POST','orders',['amount'=>$minorAmount,'currency'=>'INR','receipt'=>mb_substr($bookingReference,0,40),'notes'=>['booking_reference'=>$bookingReference,'idempotency_key'=>$idempotencyKey]]);
    }
    public function verifyWebhook(string $rawBody,array $headers):array
    {
        $signature=(string)($headers['X-Razorpay-Signature']??$headers['x-razorpay-signature']??'');if(!RazorpaySignature::webhook($rawBody,$this->webhookSecret,$signature))throw new \RuntimeException('Invalid Razorpay webhook signature.',401);$payload=json_decode($rawBody,true,64,JSON_THROW_ON_ERROR);if(!is_array($payload)||empty($payload['event']))throw new \UnexpectedValueException('Invalid Razorpay webhook payload.');return $payload;
    }
    public function verifyCheckout(string $storedOrderId,string $paymentId,string $signature):bool{return RazorpaySignature::checkout($storedOrderId,$paymentId,$this->keySecret,$signature);}
    public function fetchPayment(string $paymentId):array{return $this->request('GET','payments/'.rawurlencode($paymentId));}
    public function refund(string $paymentReference,int $minorAmount,string $idempotencyKey):array
    {
        if($minorAmount<1)throw new \DomainException('Refund amount must be positive.');return $this->request('POST','payments/'.rawurlencode($paymentReference).'/refund',['amount'=>$minorAmount,'notes'=>['idempotency_key'=>$idempotencyKey]]);
    }
    private function request(string $method,string $path,?array $body=null):array
    {
        if($this->keyId===''||$this->keySecret==='')throw new \RuntimeException('Razorpay server credentials are not configured.');$headers=['Authorization'=>'Basic '.base64_encode($this->keyId.':'.$this->keySecret),'Accept'=>'application/json'];$data=null;if($body!==null){$headers['Content-Type']='application/json';$data=json_encode($body,JSON_THROW_ON_ERROR);}$http=HttpFactory::getHttp(['timeout'=>20]);$response=$http->request($method,'https://api.razorpay.com/v1/'.$path,$data,$headers,20);$decoded=json_decode((string)$response->body,true);if($response->code<200||$response->code>=300||!is_array($decoded))throw new \RuntimeException('Razorpay request failed with HTTP '.$response->code.'.');return $decoded;
    }
}
