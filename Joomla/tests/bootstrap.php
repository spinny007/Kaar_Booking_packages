<?php

declare(strict_types=1);

defined('_JEXEC') || define('_JEXEC', 1);
$loader = require dirname(__DIR__) . '/vendor/autoload.php';
$loader->addPsr4('KaarBooking\\Component\\KaarBooking\\Administrator\\', dirname(__DIR__) . '/src/component/administrator/src');

$loader->addPsr4('KaarBooking\\Component\\KaarBooking\\Api\\', dirname(__DIR__) . '/src/component/api/src');
