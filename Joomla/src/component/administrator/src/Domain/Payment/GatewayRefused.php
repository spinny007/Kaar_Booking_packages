<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Payment;

defined('_JEXEC') or die;

/** The provider answered no, so nothing happened there. Any other failure leaves the result unknown. */
final class GatewayRefused extends \RuntimeException
{
}
