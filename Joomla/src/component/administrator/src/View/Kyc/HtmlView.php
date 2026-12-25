<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Kyc;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/**
 * Papers of drivers and vehicles, and identity checks of customers.
 * Layouts: the list, review (one paper and its decision), upload and types.
 */
final class HtmlView extends RecordListView
{
    private const TABLES = [
        'customer' => 'SELECT id, display_name AS label FROM #__kaar_customers ORDER BY display_name',
        'driver' => 'SELECT id, display_name AS label FROM #__kaar_drivers ORDER BY display_name',
        'vehicle' => 'SELECT id, registration_number AS label FROM #__kaar_vehicles ORDER BY registration_number',
    ];

    public array $columns = [
        'type_title' => 'COM_KAARBOOKING_PAPER',
        'owner' => 'COM_KAARBOOKING_PAPER_OWNER',
        'expiry_date' => 'COM_KAARBOOKING_EXPIRES',
        'created' => 'COM_KAARBOOKING_ADDED',
        'status' => 'JSTATUS',
        'next' => 'COM_KAARBOOKING_NEXT_ACTION',
    ];
    public string $subject = '';
    /** @var array<string, mixed> */
    public array $paper = [];
    /** @var list<array<string, mixed>> */
    public array $reviews = [];
    /** @var list<array<string, mixed>> */
    public array $owners = [];
    /** @var list<array<string, mixed>> */
    public array $types = [];
    public bool $canPreview = false;
    public int $ownerId = 0;
    public string $type = '';

    public function address(): string
    {
        return 'view=kyc' . ($this->subject === 'customer' ? '&subject=customer' : '');
    }

    public function cell(string $column, array $item): string
    {
        $review = 'view=kyc&layout=review&id=' . (int) $item['id'];
        $waiting = in_array($item['status'], ['uploaded', 'under_review', 'needs_review'], true);

        return match ($column) {
            'type_title' => Ui::link($review, (string) ($item[$column] ?? Ui::label('', $item['document_type']))),
            'owner' => Ui::text($item[$column] ?? '–') . ($item['subject_type'] !== 'customer' ? '<small>' . Ui::text(Ui::label('OWNER_', $item['subject_type'])) . '</small>' : ''),
            'expiry_date' => Ui::text($item[$column] ?? '–'),
            'created' => Ui::text(Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time()->display((string) $item[$column], 'j M Y')),
            'status' => self::status((string) $item[$column]),
            'next' => '<a class="btn btn-sm ' . ($waiting ? 'btn-primary' : 'btn-secondary') . '" href="' . Route::_('index.php?option=com_kaarbooking&' . $review) . '">'
                . Text::_($waiting ? 'COM_KAARBOOKING_CHECK_PAPER' : 'COM_KAARBOOKING_VIEW') . '<span class="visually-hidden">, ' . Ui::text(($item['type_title'] ?? $item['document_type']) . ', ' . $item['owner']) . '</span></a>',
            default => parent::cell($column, $item),
        };
    }

    public static function status(string $status): string
    {
        return Ui::badge(Ui::label('DOCUMENT_STATUS_', $status), match ($status) {
            'verified' => 'good',
            'expiring', 'uploaded', 'under_review', 'needs_review' => 'warning',
            'expired', 'rejected' => 'bad',
            default => '',
        });
    }

    protected function allowed(): bool
    {
        return $this->user->authorise('kaarbooking.kyc.verify', 'com_kaarbooking');
    }

    protected function title(): string
    {
        return match ($this->getLayout()) {
            'review' => $this->paper['type_title'] ?? Ui::label('', (string) $this->paper['document_type']),
            'upload' => Text::_('COM_KAARBOOKING_ADD_PAPER'),
            'types' => Text::_('COM_KAARBOOKING_PAPER_TYPES'),
            default => Text::_($this->subject === 'customer' ? 'COM_KAARBOOKING_TAB_IDENTITY' : 'COM_KAARBOOKING_KYC'),
        };
    }

    protected function prepare(): void
    {
        $input = Factory::getApplication()->getInput();
        $db = Factory::getApplication()->bootComponent('com_kaarbooking')->services()->db();
        $this->subject = $input->getCmd('subject', '');

        switch ($this->getLayout()) {
            case 'review':
                $id = $input->getInt('id', 0);
                $this->paper = $db->setQuery(
                    'SELECT a.*, dt.title AS type_title, COALESCE(c.display_name, d.display_name, v.registration_number) AS owner FROM #__kaar_documents AS a'
                    . " LEFT JOIN #__kaar_customers AS c ON a.subject_type = 'customer' AND c.id = a.subject_id"
                    . " LEFT JOIN #__kaar_drivers AS d ON a.subject_type = 'driver' AND d.id = a.subject_id"
                    . " LEFT JOIN #__kaar_vehicles AS v ON a.subject_type = 'vehicle' AND v.id = a.subject_id"
                    . ' LEFT JOIN #__kaar_document_types AS dt ON dt.subject_type = a.subject_type AND dt.code = a.document_type WHERE a.deleted_at IS NULL AND a.id = ' . $id
                )->loadAssoc() ?: throw new \RuntimeException(Text::_('COM_KAARBOOKING_RECORD_NOT_FOUND'), 404);
                $this->reviews = $db->setQuery('SELECT r.decision, r.reason, r.created, u.name AS reviewer FROM #__kaar_document_reviews AS r LEFT JOIN #__users AS u ON u.id = r.reviewer_id WHERE r.document_id = ' . $id . ' ORDER BY r.id DESC')->loadAssocList() ?: [];
                $this->canPreview = !empty($this->paper['file_key']) && $this->user->authorise('kaarbooking.kyc.preview', 'com_kaarbooking');
                $this->subject = (string) $this->paper['subject_type'];

                break;
            case 'upload':
                $this->subject = isset(self::TABLES[$this->subject]) ? $this->subject : 'vehicle';
                $this->owners = $db->setQuery(self::TABLES[$this->subject])->loadAssocList() ?: [];
                $this->types = $db->setQuery('SELECT code, title, expiry_required FROM #__kaar_document_types WHERE state = 1 AND subject_type = ' . $db->quote($this->subject) . ' ORDER BY ordering, title')->loadAssocList() ?: [];
                $this->ownerId = $input->getInt('subject_id', 0);
                $this->type = $input->getCmd('document_type', '');

                break;
            case 'types':
                $this->types = $db->setQuery('SELECT * FROM #__kaar_document_types ORDER BY subject_type, ordering, title')->loadAssocList() ?: [];

                break;
        }

        $this->tab = $this->subject === 'customer' ? 'identity' : 'kyc';
    }

    protected function toolbar(): void
    {
        if ($this->getLayout() !== 'default') {
            ToolbarHelper::back($this->subject === 'customer' ? 'COM_KAARBOOKING_TAB_IDENTITY' : 'COM_KAARBOOKING_KYC', 'index.php?option=com_kaarbooking&' . $this->address());

            return;
        }

        $toolbar = $this->getDocument()->getToolbar();

        if ($this->user->authorise('kaarbooking.document.submit', 'com_kaarbooking') || $this->user->authorise('core.manage', 'com_kaarbooking')) {
            $toolbar->linkButton('new', 'COM_KAARBOOKING_ADD_PAPER')->icon('icon-new')->buttonClass('btn btn-success')
                ->url(Route::_('index.php?option=com_kaarbooking&view=kyc&layout=upload&subject=' . ($this->subject === 'customer' ? 'customer' : 'vehicle')));
        }

        if ($this->user->authorise('kaarbooking.compliance.run', 'com_kaarbooking') || $this->user->authorise('core.admin', 'com_kaarbooking')) {
            ToolbarHelper::custom('compliance.recalculate', 'refresh', '', 'COM_KAARBOOKING_RECALCULATE_COMPLIANCE', false);
        }

        if ($this->user->authorise('kaarbooking.document.manage_types', 'com_kaarbooking') || $this->user->authorise('core.admin', 'com_kaarbooking')) {
            $toolbar->linkButton('types', 'COM_KAARBOOKING_PAPER_TYPES')->icon('icon-list')->url(Route::_('index.php?option=com_kaarbooking&view=kyc&layout=types'));
        }
    }
}