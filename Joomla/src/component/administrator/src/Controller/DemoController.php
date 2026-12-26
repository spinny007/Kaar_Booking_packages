<?php
declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;

final class DemoController extends BaseController
{
    private const GUARDED_TABLES = [
        '#__kaar_companies',
        '#__kaar_vehicles',
        '#__kaar_drivers',
        '#__kaar_customers',
        '#__kaar_packages',
        '#__kaar_bookings',
    ];

    public function install(): void
    {
        Session::checkToken('post') or jexit('Invalid token');
        $user = $this->app->getIdentity();

        if (!$user->authorise('core.admin', 'com_kaarbooking')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        if ($this->input->post->getInt('confirm_demo', 0) !== 1) {
            throw new \DomainException('Demo-data confirmation is required.');
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->assertOperationalTablesAreEmpty($db);

        $now = Factory::getDate();
        $today = $now->format('Y-m-d');
        $created = $now->toSql();
        $departureOne = (clone $now)->modify('+7 days')->setTime(9, 0)->toSql();
        $returnOne = (clone $now)->modify('+7 days')->setTime(18, 0)->toSql();
        $departureTwo = (clone $now)->modify('+14 days')->setTime(6, 30)->toSql();
        $returnTwo = (clone $now)->modify('+16 days')->setTime(20, 0)->toSql();
        $documentExpiry = (clone $now)->modify('+1 year')->format('Y-m-d');
        $inspectionDue = (clone $now)->modify('+6 months')->format('Y-m-d');
        $actorId = (int) $user->id;

        $db->transactionStart();

        try {
            $typeIds = [];
            foreach ([
                ['Sedan', 'demo-sedan', 4, 2, 1],
                ['SUV', 'demo-suv', 6, 4, 2],
                ['Mini Bus', 'demo-mini-bus', 18, 12, 3],
            ] as [$title, $alias, $passengers, $luggage, $ordering]) {
                $row = (object) [
                    'title' => $title,
                    'alias' => $alias,
                    'passenger_capacity' => $passengers,
                    'luggage_capacity' => $luggage,
                    'with_driver' => 1,
                    'self_drive' => $alias === 'demo-sedan' ? 1 : 0,
                    'state' => 1,
                    'ordering' => $ordering,
                ];
                $db->insertObject('#__kaar_vehicle_types', $row, 'id');
                $typeIds[$alias] = (int) $row->id;
            }

            $company = (object) [
                'name' => 'DEMO Sunrise Travel Cooperative',
                'organisation_type' => 'travel_agency',
                'legal_type' => 'Cooperative',
                'registration_number' => 'DEMO-ORG-001',
                'owner_name' => 'Demo Operations Manager',
                'email' => 'operations@example.invalid',
                'phone' => '+91 00000 00000',
                'address' => 'Demo Road, Pune, Maharashtra, India',
                'logo_path' => null,
                'status' => 'active',
                'created_by' => $actorId,
                'created' => $created,
                'modified' => null,
            ];
            $db->insertObject('#__kaar_companies', $company, 'id');

            $driver = (object) [
                'user_id' => null,
                'company_id' => (int) $company->id,
                'licence_number_masked' => '******MO01',
                'licence_number_hash' => hash('sha256', 'KAAR-DEMO-LICENCE-01'),
                'display_name' => 'DEMO Driver Ravi',
                'date_of_birth' => '1990-01-15',
                'phone_masked' => '******0010',
                'status' => 'pending',
                'compliance_status' => 'pending',
                'online_state' => 'offline',
                'created' => $created,
                'modified' => null,
            ];
            $db->insertObject('#__kaar_drivers', $driver, 'id');

            $vehicles = [];
            foreach ([
                ['DEMO-MH12-0001', 'demo-sedan', 'Maruti Suzuki', 'Dzire', 2024, 'verified'],
                ['DEMO-MH12-0002', 'demo-suv', 'Toyota', 'Innova', 2023, 'pending'],
                ['DEMO-MH12-0018', 'demo-mini-bus', 'Force', 'Traveller', 2022, 'pending'],
            ] as [$registration, $typeAlias, $make, $model, $year, $compliance]) {
                $vehicle = (object) [
                    'company_id' => (int) $company->id,
                    'vehicle_type_id' => $typeIds[$typeAlias],
                    'registration_number' => $registration,
                    'make' => $make,
                    'model' => $model,
                    'model_year' => $year,
                    'condition_status' => 'good',
                    'operational_status' => 'active',
                    'compliance_status' => $compliance,
                    'odometer_km' => 24500,
                    'state' => 1,
                    'created' => $created,
                    'modified' => null,
                ];
                $db->insertObject('#__kaar_vehicles', $vehicle, 'id');
                $vehicles[] = $vehicle;
            }

            foreach ([
                ['driver', (int) $driver->id, 'driving_licence', '******MO01', 'needs_review'],
                ['driver', (int) $driver->id, 'police_verification', 'DEMO-PV-01', 'uploaded'],
                ['vehicle', (int) $vehicles[0]->id, 'registration_certificate', 'DEMO-RC-01', 'verified'],
                ['vehicle', (int) $vehicles[0]->id, 'commercial_insurance', 'DEMO-INS-01', 'verified'],
                ['vehicle', (int) $vehicles[1]->id, 'puc', 'DEMO-PUC-02', 'needs_review'],
            ] as [$subjectType, $subjectId, $documentType, $reference, $status]) {
                $verified = $status === 'verified';
                $document = (object) [
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'document_type' => $documentType,
                    'masked_reference' => $reference,
                    'file_key' => null,
                    'file_hash' => null,
                    'mime_type' => null,
                    'issue_date' => $today,
                    'expiry_date' => $documentExpiry,
                    'status' => $status,
                    'scan_status' => 'not_applicable',
                    'verified_by' => $verified ? $actorId : null,
                    'verified_at' => $verified ? $created : null,
                    'deleted_at' => null,
                    'created_by' => $actorId,
                    'created' => $created,
                    'modified' => null,
                ];
                $db->insertObject('#__kaar_documents', $document, 'id');
            }

            $inspection = (object) [
                'vehicle_id' => (int) $vehicles[0]->id,
                'driver_id' => (int) $driver->id,
                'inspector_id' => $actorId,
                'inspection_date' => $today,
                'result' => 'passed',
                'odometer_km' => 24500,
                'checklist_json' => json_encode(['identity' => true, 'roadworthy' => true, 'safety' => true, 'cleanliness' => true], JSON_THROW_ON_ERROR),
                'notes' => 'DEMO inspection record; no real vehicle was inspected.',
                'next_due_date' => $inspectionDue,
                'created' => $created,
                'modified' => null,
            ];
            $db->insertObject('#__kaar_vehicle_inspections', $inspection, 'id');

            $package = (object) [
                'title' => 'DEMO Pune Heritage Weekend',
                'alias' => 'demo-pune-heritage-weekend',
                'summary' => 'A fictional two-day sample package for testing the package grid and booking flow.',
                'description' => 'Demo itinerary covering sample sightseeing stops. Replace this record before launch.',
                'duration_days' => 2,
                'duration_nights' => 1,
                'booking_mode' => 'whole_vehicle',
                'vehicle_type_id' => $typeIds['demo-mini-bus'],
                'capacity' => 18,
                'base_price' => 18000,
                'currency' => 'INR',
                'sale_start' => null,
                'sale_end' => null,
                'state' => 1,
                'ordering' => 1,
                'created' => $created,
                'modified' => null,
            ];
            $db->insertObject('#__kaar_packages', $package, 'id');

            foreach (['Vehicle with driver', 'One-night accommodation', 'Breakfast', 'Local sightseeing'] as $ordering => $title) {
                $packageItem = (object) [
                    'package_id' => (int) $package->id,
                    'item_type' => 'included',
                    'title' => $title,
                    'description' => null,
                    'ordering' => $ordering + 1,
                    'state' => 1,
                ];
                $db->insertObject('#__kaar_package_items', $packageItem);
            }

            $departure = (object) [
                'package_id' => (int) $package->id,
                'departure_at' => $departureTwo,
                'return_at' => $returnTwo,
                'capacity' => 18,
                'held' => 2,
                'sold' => 4,
                'state' => 1,
            ];
            $db->insertObject('#__kaar_departures', $departure, 'id');

            $bookings = [
                ['DEMO-KB-1001', 'website', 'vehicle', 'outstation_round_trip', null, null, $typeIds['demo-sedan'], 'DEMO Asha Customer', 'asha@example.invalid', 'Mumbai', 'Pune', $departureOne, $returnOne, 3, 'pending_admin_review', 'unpaid', 6500],
                ['DEMO-KB-1002', 'administrator', 'package', 'tour_package', (int) $package->id, (int) $departure->id, $typeIds['demo-mini-bus'], 'DEMO Vikram Customer', 'vikram@example.invalid', 'Pune', 'Pune Heritage Circuit', $departureTwo, $returnTwo, 4, 'paid_pending_confirmation', 'paid', 18000],
                ['DEMO-KB-1003', 'website', 'vehicle', 'airport_transfer', null, null, $typeIds['demo-suv'], 'DEMO Neha Customer', 'neha@example.invalid', 'Pune Airport', 'Koregaon Park', $departureOne, null, 5, 'confirmed', 'paid', 2200],
            ];

            foreach ($bookings as [$reference, $source, $productType, $serviceType, $packageId, $departureId, $vehicleTypeId, $customerName, $customerEmail, $origin, $destination, $departureAt, $returnAt, $passengers, $status, $paymentStatus, $amount]) {
                $booking = (object) [
                    'reference' => $reference,
                    'source' => $source,
                    'product_type' => $productType,
                    'service_type' => $serviceType,
                    'customer_id' => null,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'customer_phone' => '+91 00000 00000',
                    'package_id' => $packageId,
                    'departure_id' => $departureId,
                    'vehicle_type_id' => $vehicleTypeId,
                    'origin_text' => $origin,
                    'destination_text' => $destination,
                    'stops_json' => '[]',
                    'departure_at' => $departureAt,
                    'return_at' => $returnAt,
                    'passengers' => $passengers,
                    'driver_mode' => 'with_driver',
                    'status' => $status,
                    'payment_status' => $paymentStatus,
                    'pricing_snapshot' => json_encode(['demo' => true, 'baseAmount' => $amount, 'currency' => 'INR'], JSON_THROW_ON_ERROR),
                    'total_amount' => $amount,
                    'currency' => 'INR',
                    'admin_notes' => 'DEMO record. Do not treat as a real customer request.',
                    'created_by' => $actorId,
                    'created' => $created,
                    'modified_by' => $actorId,
                    'modified' => null,
                    'version' => 1,
                ];
                $booking->amount_paid = $paymentStatus === 'paid' ? $amount : 0;
                $db->insertObject('#__kaar_bookings', $booking, 'id');

                if ($paymentStatus === 'paid') {
                    $payment = (object) [
                        'booking_id' => (int) $booking->id, 'provider' => 'manual', 'provider_payment_id' => 'DEMO-PAY-' . $reference, 'idempotency_key' => 'demo:' . $reference,
                        'amount' => $amount, 'currency' => 'INR', 'status' => 'verified', 'verified_at' => $created, 'created' => $created,
                    ];
                    $db->insertObject('#__kaar_payments', $payment, 'id');
                }

                $history = (object) [
                    'booking_id' => (int) $booking->id,
                    'from_status' => null,
                    'to_status' => $status,
                    'actor_id' => $actorId,
                    'reason' => 'Fictional demonstration record installed by an administrator.',
                    'correlation_id' => 'demo-' . bin2hex(random_bytes(8)),
                    'created' => $created,
                ];
                $db->insertObject('#__kaar_booking_history', $history);
            }

            $audit = (object) [
                'actor_id' => $actorId,
                'action' => 'demo_data.installed',
                'subject_type' => 'system',
                'subject_id' => null,
                'correlation_id' => bin2hex(random_bytes(12)),
                'ip_hash' => null,
                'metadata_json' => json_encode(['dataset' => 'starter', 'fictional' => true], JSON_THROW_ON_ERROR),
                'created' => $created,
            ];
            $db->insertObject('#__kaar_audit_log', $audit);

            $db->transactionCommit();
        } catch (\Throwable $error) {
            $db->transactionRollback();
            throw $error;
        }

        $this->app->enqueueMessage('Fictional demo records were installed. They are labelled DEMO and must be removed or replaced before production.', 'success');
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=bookings', false));
    }

    private function assertOperationalTablesAreEmpty(DatabaseInterface $db): void
    {
        foreach (self::GUARDED_TABLES as $table) {
            $count = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table))->loadResult();

            if ($count > 0) {
                throw new \DomainException('Demo data can only be installed when all operational tables are empty.');
            }
        }
    }
}
