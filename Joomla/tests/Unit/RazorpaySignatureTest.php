<?php
declare(strict_types=1);
namespace KaarBooking\Tests\Unit;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\RazorpaySignature;
use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__,2).'/src/component/administrator/src/Domain/Payment/RazorpaySignature.php';
final class RazorpaySignatureTest extends TestCase
{
    public function testCheckoutUsesStoredOrderAndConstantTimeComparison():void{$secret='server-secret';$signature=hash_hmac('sha256','order_trusted|pay_123',$secret);self::assertTrue(RazorpaySignature::checkout('order_trusted','pay_123',$secret,$signature));self::assertFalse(RazorpaySignature::checkout('order_from_browser','pay_123',$secret,$signature));}
    public function testWebhookSignsUnmodifiedRawBody():void{$body='{"event":"payment.captured","contains":["payment"]}';$secret='webhook-secret';self::assertTrue(RazorpaySignature::webhook($body,$secret,hash_hmac('sha256',$body,$secret)));self::assertFalse(RazorpaySignature::webhook($body."\n",$secret,hash_hmac('sha256',$body,$secret)));}
    public function testRejectsEmptySecretAndMalformedSignature():void{self::assertFalse(RazorpaySignature::checkout('o','p','',''));self::assertFalse(RazorpaySignature::webhook('{}','secret','not-hex'));}
}
