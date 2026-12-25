<?php
defined('_JEXEC') or die;
use Joomla\CMS\Extension\PluginInterface; use Joomla\CMS\Plugin\PluginHelper; use Joomla\Database\DatabaseInterface; use Joomla\DI\Container; use Joomla\DI\ServiceProviderInterface; use KaarBooking\Plugin\ApiAuthentication\KaarBooking\Extension\KaarBooking;
return new class implements ServiceProviderInterface { public function register(Container $container): void { $container->set(PluginInterface::class,static function(Container $container):PluginInterface{$plugin=new KaarBooking((array)PluginHelper::getPlugin('api-authentication','kaarbooking'));$plugin->setApplication(\Joomla\CMS\Factory::getApplication());$plugin->setDatabase($container->get(DatabaseInterface::class));return $plugin;}); } };
