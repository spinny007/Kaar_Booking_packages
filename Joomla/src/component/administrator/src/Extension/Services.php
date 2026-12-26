<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\AssignBooking;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\CancelByCustomer;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\ChangeBookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\DriverTrips;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\EstimatePrice;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\QuoteBooking;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\RequestBooking;
use KaarBooking\Component\KaarBooking\Administrator\Application\Compliance\ComplianceRecalculationService;
use KaarBooking\Component\KaarBooking\Administrator\Application\Fleet\FleetCalendar;
use KaarBooking\Component\KaarBooking\Administrator\Application\Fleet\FleetReadiness;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\TripLink;
use KaarBooking\Component\KaarBooking\Administrator\Application\Payment\IssueInvoice;
use KaarBooking\Component\KaarBooking\Administrator\Application\Payment\PaymentService;
use KaarBooking\Component\KaarBooking\Administrator\Application\Payment\ReceiveWebhook;
use KaarBooking\Component\KaarBooking\Administrator\Application\Payment\RefundPayment;
use KaarBooking\Component\KaarBooking\Administrator\Application\Security\ApiSessionAuthenticator;
use KaarBooking\Component\KaarBooking\Administrator\Application\Security\RateLimiter;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\AllocationPolicy;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\Schedule;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Payment\RazorpayGateway;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingMoney;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\CustomerBookings;

/** The one place where the component's services are put together. Admin, site, API and tasks all use it. */
final class Services
{
    /** @var array<string, object> */
    private array $shared = [];

    public function __construct(private readonly Container $container)
    {
    }

    public function db(): DatabaseInterface
    {
        return $this->container->get(DatabaseInterface::class);
    }

    public function params(): Registry
    {
        return ComponentHelper::getParams('com_kaarbooking');
    }

    public function time(): TripTime
    {
        return $this->share(TripTime::class, function (): TripTime {
            $name = (string) $this->params()->get('business_timezone', '') ?: (string) $this->app()->get('offset', 'UTC');

            return new TripTime(new \DateTimeZone($name ?: 'UTC'));
        });
    }

    public function bookings(): BookingRepository
    {
        return $this->share(BookingRepository::class, fn () => new BookingRepository($this->db()));
    }

    public function money(): BookingMoney
    {
        return new BookingMoney($this->db());
    }

    public function refunds(): RefundPayment
    {
        return new RefundPayment($this->db(), $this->bookings(), $this->money(), $this->notifier(), $this->gateway());
    }

    public function invoices(): IssueInvoice
    {
        return new IssueInvoice($this->db(), $this->bookings(), $this->money(), $this->notifier(), $this->time(), $this->params());
    }

    public function links(): TripLink
    {
        return $this->share(TripLink::class, fn () => new TripLink(new BookingAccess((string) $this->app()->get('secret')), $this->bookings()));
    }

    public function notifier(): BookingNotifier
    {
        return $this->share(BookingNotifier::class, fn () => new BookingNotifier(
            $this->db(),
            $this->bookings(),
            $this->links(),
            $this->time(),
            $this->params(),
            $this->container->get(LanguageFactoryInterface::class)->createLanguage((string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB')),
            fn (): MailerFactoryInterface => $this->container->get(MailerFactoryInterface::class),
            (string) $this->app()->get('mailfrom', '')
        ));
    }

    public function request(): RequestBooking
    {
        return new RequestBooking($this->db(), $this->bookings(), $this->notifier(), $this->time(), $this->params());
    }

    public function quote(): QuoteBooking
    {
        return new QuoteBooking($this->db(), $this->bookings(), $this->money(), $this->notifier(), new PriceCalculator(), $this->time(), $this->params());
    }

    public function compliance(): ComplianceRecalculationService
    {
        return new ComplianceRecalculationService($this->db(), new ComplianceEvaluator());
    }

    public function cancelByCustomer(): CancelByCustomer
    {
        return new CancelByCustomer($this->bookings(), $this->notifier(), $this->status());
    }

    public function customerBookings(): CustomerBookings
    {
        return new CustomerBookings($this->db());
    }

    public function estimate(): EstimatePrice
    {
        return new EstimatePrice($this->db(), new PriceCalculator(), $this->time(), $this->params());
    }

    public function readiness(): FleetReadiness
    {
        return new FleetReadiness($this->db(), new ComplianceEvaluator());
    }

    public function calendar(): FleetCalendar
    {
        return new FleetCalendar($this->db(), new Schedule($this->time()));
    }

    public function assign(): AssignBooking
    {
        return new AssignBooking($this->db(), $this->bookings(), $this->notifier(), new AllocationPolicy(), $this->compliance());
    }

    public function status(): ChangeBookingStatus
    {
        return new ChangeBookingStatus($this->bookings(), $this->notifier());
    }

    public function gateway(): RazorpayGateway
    {
        return RazorpayGateway::fromEnvironment(trim((string) $this->params()->get('razorpay_key_id', '')));
    }

    public function payments(): PaymentService
    {
        return new PaymentService($this->db(), $this->bookings(), $this->money(), $this->notifier(), $this->gateway(), $this->params());
    }

    public function apiSessions(): ApiSessionAuthenticator
    {
        return new ApiSessionAuthenticator($this->db(), $this->container->get(UserFactoryInterface::class));
    }

    public function webhook(): ReceiveWebhook
    {
        return new ReceiveWebhook($this->db(), $this->payments(), $this->refunds());
    }

    public function driverTrips(): DriverTrips
    {
        return new DriverTrips($this->db(), $this->status());
    }

    public function rateLimiter(): RateLimiter
    {
        return new RateLimiter($this->db(), (string) $this->app()->get('secret'));
    }

    private function app(): CMSApplicationInterface
    {
        return Factory::getApplication();
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @param callable(): T $create
     * @return T
     */
    private function share(string $id, callable $create): object
    {
        return $this->shared[$id] ??= $create();
    }
}
