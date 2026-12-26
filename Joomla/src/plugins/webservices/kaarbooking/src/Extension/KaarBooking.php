<?php
namespace KaarBooking\Plugin\Webservices\KaarBooking\Extension;defined('_JEXEC') or die;
use Joomla\CMS\Component\ComponentHelper;use Joomla\CMS\Event\Application\BeforeApiRouteEvent;use Joomla\CMS\Plugin\CMSPlugin;use Joomla\Router\Route;use Joomla\Event\SubscriberInterface;
final class KaarBooking extends CMSPlugin implements SubscriberInterface
{
 public static function getSubscribedEvents():array{return ['onBeforeApiRoute'=>'onBeforeApiRoute'];}
 public function onBeforeApiRoute(BeforeApiRouteEvent $event):void
 {
  $router=$event->getRouter();$p=ComponentHelper::getParams('com_kaarbooking');if(!(int)$p->get('api_enabled',1))return;
  // The mobile app and WordPress plugin ask for application/json, which Joomla refuses unless the route lists it.
  // "public" means Joomla's own API login is skipped. Routes using $d check the Kaar access token in the controller,
  // so customers need no Joomla API permission and Kaar tokens open no other Joomla route.
  $public=['component'=>'com_kaarbooking','public'=>true,'format'=>['application/vnd.api+json','application/json']];$d=$public;$routes=[];$ref=['reference'=>'([A-Za-z0-9-]+)'];
  if((int)$p->get('api_otp_login_enabled',1))$routes=array_merge($routes,[new Route(['POST'],'v1/kaar/auth/challenge','auth.challenge',[],$public),new Route(['POST'],'v1/kaar/auth/verify','auth.verify',[],$public),new Route(['POST'],'v1/kaar/auth/refresh','auth.refresh',[],$public),new Route(['POST'],'v1/kaar/auth/logout','auth.logout',[],$d)]);
  // Public catalogue/configuration reads expose no secrets and are consumed by the website and WordPress connector.
  $routes=array_merge($routes,[new Route(['GET'],'v1/kaar/system','system.display',[],$public),new Route(['GET'],'v1/kaar/config','config.display',[],$public),new Route(['GET'],'v1/kaar/vehicle-types','vehicletypes.display',[],$public),new Route(['GET'],'v1/kaar/packages','packages.display',[],$public),new Route(['GET'],'v1/kaar/app-layout','applayout.display',[],$public)]);
  $routes=array_merge($routes,[new Route(['GET'],'v1/kaar/customer/profile','customer.display',[],$d),new Route(['PATCH'],'v1/kaar/customer/profile','customer.update',[],$d)]);
  if((int)$p->get('api_booking_enabled',1))$routes=array_merge($routes,[new Route(['POST'],'v1/kaar/bookings','bookings.create',[],$d),new Route(['GET'],'v1/kaar/bookings','bookings.index',[],$d),new Route(['GET'],'v1/kaar/bookings/:reference','bookings.display',$ref,$d),new Route(['GET'],'v1/kaar/bookings/:reference/quote','bookings.quote',$ref,$d),new Route(['GET'],'v1/kaar/bookings/:reference/invoice','bookings.invoice',$ref,$d),new Route(['POST'],'v1/kaar/bookings/:reference/cancel','bookings.cancel',$ref,$d),new Route(['POST'],'v1/kaar/estimates','estimates.create',[],$public),new Route(['GET'],'v1/kaar/driver/trips','drivertrips.display',[],$d),new Route(['POST'],'v1/kaar/driver/trips/:reference/start','drivertrips.start',$ref,$d),new Route(['POST'],'v1/kaar/driver/trips/:reference/complete','drivertrips.complete',$ref,$d)]);
  if($p->get('payment_provider','razorpay')==='razorpay')$routes=array_merge($routes,[new Route(['POST'],'v1/kaar/payments/razorpay/order','payments.create',[],$d),new Route(['POST'],'v1/kaar/payments/razorpay/verify','payments.verify',[],$d),new Route(['POST'],'v1/kaar/payments/razorpay/webhook','payments.webhook',[],$public)]);
  if((int)$p->get('api_kyc_enabled',1))$routes=array_merge($routes,[new Route(['GET'],'v1/kaar/kyc','kyc.display',[],$d),new Route(['POST'],'v1/kaar/kyc/address-proof','kyc.upload',[],$d),new Route(['DELETE'],'v1/kaar/kyc/address-proof','kyc.delete',[],$d)]);
  if((int)$p->get('api_realtime_enabled',0))$routes=array_merge($routes,[new Route(['POST'],'v1/kaar/rides','rides.create',[],$d),new Route(['GET'],'v1/kaar/rides/:id','rides.display',['id'=>'(\d+)'],$d),new Route(['PATCH'],'v1/kaar/rides/:id','rides.update',['id'=>'(\d+)'],$d),new Route(['GET'],'v1/kaar/driver/offers','rides.offers',[],$d),new Route(['POST'],'v1/kaar/rides/:id/accept','rides.accept',['id'=>'(\d+)'],$d),new Route(['POST'],'v1/kaar/rides/:id/arrive','rides.arrive',['id'=>'(\d+)'],$d),new Route(['POST'],'v1/kaar/rides/:id/start','rides.start',['id'=>'(\d+)'],$d),new Route(['POST'],'v1/kaar/rides/:id/complete','rides.complete',['id'=>'(\d+)'],$d),new Route(['POST'],'v1/kaar/rides/:id/cancel','rides.cancel',['id'=>'(\d+)'],$d),new Route(['PATCH'],'v1/kaar/driver/availability','rides.availability',[],$d),new Route(['POST'],'v1/kaar/driver/location','rides.location',[],$d)]);
  $router->addRoutes($routes);
 }
}
