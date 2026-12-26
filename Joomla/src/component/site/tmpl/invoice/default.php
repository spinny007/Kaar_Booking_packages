<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Layout\LayoutHelper;

echo LayoutHelper::render('invoice', $this->invoice, JPATH_ADMINISTRATOR . '/components/com_kaarbooking/layouts');
