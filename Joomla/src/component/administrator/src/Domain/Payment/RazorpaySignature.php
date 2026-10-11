<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Payment;
defined('_JEXEC') or die;
final class RazorpaySignature
{
    public static function checkout(string $storedOrderId,string $paymentId,string $secret,string $signature):bool
    {
        return self::valid($storedOrderId.'|'.$paymentId,$secret,$signature);
    }
    public static function webhook(string $rawBody,string $secret,string $signature):bool
    {
        return self::valid($rawBody,$secret,$signature);
    }
    private static function valid(string $message,string $secret,string $signature):bool
    {
        return $secret!==''&&preg_match('/^[a-f0-9]{64}$/i',$signature)===1&&hash_equals(hash_hmac('sha256',$message,$secret),strtolower($signature));
    }
}
