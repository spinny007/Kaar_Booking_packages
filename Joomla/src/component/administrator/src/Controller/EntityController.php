<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use KaarBooking\Component\KaarBooking\Administrator\Service\MediaUploadService;

/** Shared base for the edit screens. Joomla's FormController supplies the token, permission and redirect handling. */
abstract class EntityController extends FormController
{
    protected $option = 'com_kaarbooking';

    /** Image settings: subject, purpose, fewest and most images per upload. */
    protected const IMAGE = null;

    protected function postSaveHook(BaseDatabaseModel $model, $validData = []): void
    {
        if (static::IMAGE === null) {
            return;
        }

        [$subject, $purpose, $minimum, $maximum] = static::IMAGE;
        $files = (array) $this->input->files->get('jform', [], 'array');

        try {
            $id = (int) $model->getState($model->getName() . '.id');
            $paths = MediaUploadService::replace((array) ($files['image'] ?? []), $subject, $id, (int) $this->app->getIdentity()->id, $minimum, $maximum, $purpose);

            if ($paths) {
                $this->afterImages($id, $paths);
            }
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'warning');
        }
    }

    /** @param list<string> $paths */
    protected function afterImages(int $id, array $paths): void
    {
    }
}
