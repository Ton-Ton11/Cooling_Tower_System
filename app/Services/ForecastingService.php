<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceForecast;
use App\Models\TechnicianCertification;
use App\Models\User;
use App\Notifications\ForecastReminderNotification;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ForecastingService
{
    /**
     * Ensure forecasting tables exist even if migrations haven't been run manually yet.
     */
    public function ensureTablesExist(): void
    {
        if (! Schema::hasTable('service_forecasts')) {
            Schema::create('service_forecasts', function (Blueprint $table) {
                $table->id('forecast_id');
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('source_booking_id')->nullable()->index();
                $table->string('source_service_name', 150);
                $table->unsignedBigInteger('recommended_service_id')->nullable();
                $table->string('recommended_service_name', 150);
                $table->string('unit_summary', 255)->nullable();
                $table->date('last_service_date');
                $table->date('predicted_due_date')->index();
                $table->integer('base_interval_days')->default(120);
                $table->integer('adjusted_interval_days')->default(120);
                $table->decimal('wear_factor', 4, 2)->default(1.00);
                $table->string('urgency_level', 40)->default('Upcoming');
                $table->unsignedInteger('cycle_count')->default(0);
                $table->date('last_reminded_due_date')->nullable();
                $table->text('recommendation_reason')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamp('alert_acknowledged_at')->nullable();
                $table->timestamps();
            });
        } elseif (
            ! Schema::hasColumn('service_forecasts', 'cycle_count')
            || ! Schema::hasColumn('service_forecasts', 'last_reminded_due_date')
            || ! Schema::hasColumn('service_forecasts', 'alert_acknowledged_at')
        ) {
            Schema::table('service_forecasts', function (Blueprint $table) {
                if (! Schema::hasColumn('service_forecasts', 'cycle_count')) {
                    $table->unsignedInteger('cycle_count')->default(0)->after('urgency_level');
                }
                if (! Schema::hasColumn('service_forecasts', 'last_reminded_due_date')) {
                    $table->date('last_reminded_due_date')->nullable()->after('cycle_count');
                }
                if (! Schema::hasColumn('service_forecasts', 'alert_acknowledged_at')) {
                    $table->timestamp('alert_acknowledged_at')->nullable()->after('reminder_sent_at');
                }
            });
        }

        if (! Schema::hasTable('technician_certifications')) {
            Schema::create('technician_certifications', function (Blueprint $table) {
                $table->id('certification_id');
                $table->unsignedBigInteger('user_id')->index();
                $table->string('certification_name', 180);
                $table->string('issuing_body', 120)->default('TESDA');
                $table->string('certificate_number', 100)->nullable();
                $table->date('issued_date');
                $table->date('expiry_date')->index();
                $table->integer('renewal_lead_days')->default(45);
                $table->string('status', 40)->default('Active');
                $table->timestamp('last_reminded_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ac_units_inventory')) {
            Schema::table('ac_units_inventory', function (Blueprint $table) {
                if (! Schema::hasColumn('ac_units_inventory', 'warranty_start_date')) {
                    $table->date('warranty_start_date')->nullable()->after('warranty_period');
                }
                if (! Schema::hasColumn('ac_units_inventory', 'warranty_expiry_date')) {
                    $table->date('warranty_expiry_date')->nullable()->after('warranty_start_date');
                }
                if (! Schema::hasColumn('ac_units_inventory', 'warranty_status')) {
                    $table->string('warranty_status', 40)->default('Not Activated')->after('warranty_expiry_date');
                }
                if (! Schema::hasColumn('ac_units_inventory', 'customer_name')) {
                    $table->string('customer_name', 150)->nullable()->after('warranty_status');
                }
                if (! Schema::hasColumn('ac_units_inventory', 'customer_contact')) {
                    $table->string('customer_contact', 80)->nullable()->after('customer_name');
                }
                if (! Schema::hasColumn('ac_units_inventory', 'sold_at')) {
                    $table->timestamp('sold_at')->nullable()->after('customer_contact');
                }
            });
        }

        if (Schema::hasTable('inventory_items')) {
            Schema::table('inventory_items', function (Blueprint $table) {
                if (! Schema::hasColumn('inventory_items', 'reservation_source')) {
                    $table->string('reservation_source', 40)->nullable()->after('status');
                }
                if (! Schema::hasColumn('inventory_items', 'is_warranty_reserved')) {
                    $table->boolean('is_warranty_reserved')->default(false)->after('reservation_source');
                }
                if (! Schema::hasColumn('inventory_items', 'reserved_for_ac_unit_id')) {
                    $table->unsignedBigInteger('reserved_for_ac_unit_id')->nullable()->index()->after('is_warranty_reserved');
                }
                if (! Schema::hasColumn('inventory_items', 'reserved_for_serial')) {
                    $table->string('reserved_for_serial', 120)->nullable()->index()->after('reserved_for_ac_unit_id');
                }
                if (! Schema::hasColumn('inventory_items', 'reserved_for_unit_label')) {
                    $table->string('reserved_for_unit_label', 180)->nullable()->after('reserved_for_serial');
                }
                if (! Schema::hasColumn('inventory_items', 'source_item_id')) {
                    $table->unsignedBigInteger('source_item_id')->nullable()->after('reserved_for_unit_label');
                }
                if (! Schema::hasColumn('inventory_items', 'warranty_start_date')) {
                    $table->date('warranty_start_date')->nullable()->after('source_item_id');
                }
                if (! Schema::hasColumn('inventory_items', 'warranty_expiry_date')) {
                    $table->date('warranty_expiry_date')->nullable()->after('warranty_start_date');
                }
            });
        }

        if (Schema::hasTable('inventory_sales')) {
            Schema::table('inventory_sales', function (Blueprint $table) {
                if (! Schema::hasColumn('inventory_sales', 'warranty_start_date')) {
                    $table->date('warranty_start_date')->nullable()->after('warranty_period');
                }
                if (! Schema::hasColumn('inventory_sales', 'warranty_expiry_date')) {
                    $table->date('warranty_expiry_date')->nullable()->after('warranty_start_date');
                }
                if (! Schema::hasColumn('inventory_sales', 'warranty_status')) {
                    $table->string('warranty_status', 40)->nullable()->after('warranty_expiry_date');
                }
            });
        }
    }

    /**
     * Determine whether a booking's service is eligible for Repair/Check-up & Cleaning/Preventive Maintenance reminders
     * (Installation, Repair / Check-up, and Cleaning / Preventive Maintenance only).
     */
    public function isServiceEligibleForMaintenance(object $booking, ?string $serviceName = null): bool
    {
        $serviceId = (int) ($booking->service_id ?? 0);
        $resolvedName = trim((string) ($serviceName ?? ($booking->service_name ?? ($booking->service->service_name ?? ''))));
        $details = is_array($booking->service_details ?? null)
            ? $booking->service_details
            : (is_string($booking->service_details ?? null) ? (json_decode($booking->service_details, true) ?: []) : []);

        if ($serviceId === 4 || ! empty($details['is_ocular_inspection']) || stripos($resolvedName, 'ocular') !== false) {
            return false;
        }

        if (
            str_starts_with($resolvedName, 'AC Unit Sale')
            || str_starts_with($resolvedName, 'Retail Sale:')
            || str_starts_with($resolvedName, 'Spare Part Sale:')
        ) {
            return false;
        }

        if (in_array($serviceId, [1, 2, 3], true)) {
            return true;
        }

        $lower = strtolower($resolvedName);

        return str_contains($lower, 'install')
            || str_contains($lower, 'repair')
            || str_contains($lower, 'check')
            || str_contains($lower, 'clean')
            || str_contains($lower, 'preventive')
            || str_contains($lower, 'maintenance');
    }

    /**
     * Generate or update a predictive maintenance forecast when a booking is marked Completed.
     */
    public function generateCustomerForecastForBooking(int $bookingId): ?ServiceForecast
    {
        $this->ensureTablesExist();

        $booking = Booking::with('service')->find($bookingId);
        if (! $booking || ! $booking->client_id) {
            return null;
        }

        $sourceServiceName = $booking->service?->service_name ?? 'Cleaning / Preventive Maintenance';
        if (! $this->isServiceEligibleForMaintenance($booking, $sourceServiceName)) {
            ServiceForecast::where('source_booking_id', $bookingId)->delete();

            return null;
        }

        $units = is_array($booking->units_data) ? $booking->units_data : [];

        // 1. Service Chaining Matrix: determine next recommended service & base interval
        $chain = $this->resolveNextServiceChain($sourceServiceName, (int) $booking->client_id);

        // 2. Calculate Adaptive Wear Factor based on unit type, unit count, and complaint history
        $wearFactor = 1.00;
        $wearReasons = [];

        $unitSummaryParts = [];
        $hasHeavyCommercialUnit = false;
        $totalUnitsCount = 0;

        foreach ($units as $u) {
            $type = $u['ac_type'] ?? $u['type'] ?? 'Split Type';
            $brand = $u['brand'] ?? 'Standard';
            $qty = max(1, (int) ($u['quantity'] ?? 1));
            $totalUnitsCount += $qty;
            $unitSummaryParts[] = "{$qty}x {$brand} {$type}";

            if (stripos($type, 'Cooling Tower') !== false
                || stripos($type, 'Central') !== false
                || stripos($type, 'Cassette') !== false
                || stripos($type, 'Floor') !== false
            ) {
                $hasHeavyCommercialUnit = true;
            }
        }

        if ($hasHeavyCommercialUnit) {
            $wearFactor *= 0.78;
            $wearReasons[] = 'heavy commercial/cooling tower load profile';
        } elseif ($totalUnitsCount >= 3) {
            $wearFactor *= 0.88;
            $wearReasons[] = "multi-unit deployment ({$totalUnitsCount} units)";
        }

        $recentComplaints = Schema::hasTable('customer_complaints')
            ? DB::table('customer_complaints')
                ->where('customer_id', $booking->client_id)
                ->count()
            : 0;

        if ($recentComplaints > 0) {
            $wearFactor *= 0.85;
            $wearReasons[] = 'prior unit performance complaint history';
        }

        $wearFactor = max(0.60, round($wearFactor, 2));
        $baseDays = $chain['base_days'];
        // Standard count months: 3 months (90 days) for all core services
        $adjustedDays = 90;

        $lastServiceDate = $booking->scheduled_date
            ? Carbon::parse($booking->scheduled_date)->startOfDay()
            : now()->startOfDay();

        // Forecast exactly 3 months (90 days) from completed service date
        $predictedDueDate = (clone $lastServiceDate)->addDays($adjustedDays);

        $unitSummary = ! empty($unitSummaryParts)
            ? implode(', ', array_slice($unitSummaryParts, 0, 2))
            : 'Registered Aircon / Cooling Unit';

        $reason = $chain['reason'];
        if (! empty($wearReasons)) {
            $reason .= ' Interval shortened by ' . round((1 - $wearFactor) * 100) . '% due to ' . implode(' and ', $wearReasons) . '.';
        }

        // Installation Post-Service Forecasting & Warranty Rule:
        // - If AC unit was NOT bought in the company -> ONLY Preventive Maintenance forecasting activates.
        // - If AC unit WAS bought in the company -> BOTH Cleaning/Preventive Maintenance reminder AND Warranty Tracking activate.
        $isInstallation = str_contains(strtolower($sourceServiceName), 'install') || (int) $booking->service_id === 1;
        $serviceDetails = is_array($booking->service_details) ? $booking->service_details : [];
        $companySuppliedUnit = ! empty($serviceDetails['company_supplied_unit'])
            || strtolower((string) ($serviceDetails['unit_available'] ?? '')) === 'no';

        if ($isInstallation) {
            if ($companySuppliedUnit) {
                $reason .= ' (AC Unit bought in company: Cleaning/Preventive Maintenance reminder AND 12-Month Warranty Tracking activated.)';
                $this->activateCompanySuppliedInstallationWarranty($booking, $units, $lastServiceDate);
            } else {
                $reason .= ' (AC Unit provided by customer / not bought in company: Preventive Maintenance forecasting activated only.)';
            }
        }

        $urgency = $this->computeUrgencyLevel($predictedDueDate);

        $forecast = ServiceForecast::updateOrCreate(
            [
                'user_id' => (int) $booking->client_id,
                'source_booking_id' => (int) $booking->booking_id,
            ],
            [
                'source_service_name'      => $sourceServiceName,
                'recommended_service_id'   => $chain['recommended_service_id'],
                'recommended_service_name' => $chain['recommended_service_name'],
                'unit_summary'             => $unitSummary,
                'last_service_date'        => $lastServiceDate->toDateString(),
                'predicted_due_date'       => $predictedDueDate->toDateString(),
                'base_interval_days'       => $baseDays,
                'adjusted_interval_days'   => $adjustedDays,
                'wear_factor'              => $wearFactor,
                'urgency_level'            => $urgency,
                'recommendation_reason'    => $reason,
            ]
        );

        return $forecast;
    }

    /**
     * Activate 12-month Warranty Tracking when an Installation booking uses an AC unit bought in the company.
     */
    protected function activateCompanySuppliedInstallationWarranty(Booking $booking, array $units, Carbon $startDate): void
    {
        if (! Schema::hasTable('ac_units_inventory')) {
            return;
        }

        $client = User::find($booking->client_id);
        $customerName = $client ? trim(($client->given_name ?? '') . ' ' . ($client->last_name ?? '')) : 'Valued Customer';
        $customerContact = $client?->contact_number ?? null;
        $firstUnit = $units[0] ?? [];
        $unitType = $firstUnit['ac_type'] ?? $firstUnit['unit_type'] ?? $firstUnit['type'] ?? 'Split';
        $brand = $firstUnit['brand'] ?? 'Carrier';
        $model = $firstUnit['model_number'] ?? $firstUnit['model'] ?? "{$brand} {$unitType}";
        $rawHp = (float) preg_replace('/[^0-9.]/', '', (string) ($firstUnit['horsepower'] ?? $firstUnit['capacity'] ?? '2.0'));
        if ($rawHp <= 0) {
            $rawHp = 2.0;
        }

        // First check if this booking is linked to an ac_unit_orders record
        $linkedOrder = null;
        if (Schema::hasTable('ac_unit_orders')) {
            $serviceDetails = is_array($booking->service_details) ? $booking->service_details : [];
            $orderId = (int) ($serviceDetails['ac_unit_order_id'] ?? 0);
            $linkedOrder = DB::table('ac_unit_orders')
                ->where(function ($q) use ($booking, $orderId) {
                    $q->where('installation_booking_id', $booking->booking_id);
                    if ($orderId > 0) {
                        $q->orWhere('order_id', $orderId);
                    }
                })
                ->first();
        }

        $existingUnit = null;
        if ($linkedOrder && $linkedOrder->ac_unit_id) {
            $existingUnit = DB::table('ac_units_inventory')
                ->where('ac_unit_id', $linkedOrder->ac_unit_id)
                ->first();
        }

        $serialNumber = $existingUnit?->serial_number ?: sprintf('CT-INST-%04d-%d', $booking->booking_id, $booking->client_id);
        if (! $existingUnit) {
            $existingUnit = DB::table('ac_units_inventory')
                ->where('serial_number', $serialNumber)
                ->first();
        }

        $warrantyService = app(WarrantyTierService::class);
        $snapshotRaw = $linkedOrder?->warranty_tiers_snapshot ?? ($existingUnit?->warranty_tiers ?? null);
        $legacyMonths = $snapshotRaw === null
            ? ($existingUnit ? (int) ($existingUnit->warranty_period ?? 0) : 12)
            : null;
        $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);
        $hasUnitWarranty = ! empty($resolvedTiers);
        $maxMonths = $hasUnitWarranty ? max(1, $warrantyService->computeMaxDurationMonths($resolvedTiers)) : 0;
        $evaluated = $hasUnitWarranty ? $warrantyService->evaluateTiers($resolvedTiers, $startDate->toDateString()) : null;
        $expiryDate = ($evaluated && ! empty($evaluated['overall_expiry_date']))
            ? Carbon::parse($evaluated['overall_expiry_date'])->startOfDay()
            : ($hasUnitWarranty ? (clone $startDate)->addMonths($maxMonths)->startOfDay() : null);
        $sellingPrice = (float) ($linkedOrder?->unit_price ?: ($booking->total_price ?: 28500));

        if (! $existingUnit) {
            $insertPayload = [
                'brand'                => $brand,
                'model'                => $model,
                'serial_number'        => $serialNumber,
                'horsepower'           => $rawHp,
                'ac_type'              => $unitType,
                'purchase_price'       => round($sellingPrice * 0.78, 2),
                'selling_price'        => $sellingPrice,
                'purchase_date'        => $startDate->toDateString(),
                'warranty_period'      => $hasUnitWarranty ? $maxMonths : 0,
                'warranty_start_date'  => $hasUnitWarranty ? $startDate->toDateString() : null,
                'warranty_expiry_date' => $hasUnitWarranty ? $expiryDate?->toDateString() : null,
                'warranty_status'      => $hasUnitWarranty ? 'Active' : 'Not Applicable',
                'status'               => 'Sold',
                'customer_name'        => $customerName,
                'customer_contact'     => $customerContact,
                'sold_at'              => now(),
                'created_at'           => now(),
                'updated_at'           => now(),
            ];
            if (Schema::hasColumn('ac_units_inventory', 'motor_type')) {
                $rawMotor = $firstUnit['motor_type'] ?? 'Inverter';
                $insertPayload['motor_type'] = in_array($rawMotor, ['Inverter', 'Non-Inverter'], true) ? $rawMotor : 'Inverter';
            }
            if (Schema::hasColumn('ac_units_inventory', 'warranty_tiers')) {
                $insertPayload['warranty_tiers'] = json_encode($resolvedTiers);
            }
            $acUnitId = DB::table('ac_units_inventory')->insertGetId($insertPayload);
        } else {
            $acUnitId = (int) $existingUnit->ac_unit_id;
            DB::table('ac_units_inventory')
                ->where('ac_unit_id', $acUnitId)
                ->update([
                    'status'          => 'Sold',
                    'customer_name'   => $customerName,
                    'customer_contact'=> $customerContact,
                    'sold_at'         => $existingUnit->sold_at ?: now(),
                    'updated_at'      => now(),
                ]);
        }

        if (Schema::hasTable('inventory_sales')) {
            $saleExists = DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->where('ac_unit_id', $acUnitId)
                ->exists();

            if (! $saleExists) {
                $saleRow = [
                    'booking_id'           => $booking->booking_id,
                    'sale_type'            => 'ac_unit',
                    'ac_unit_id'           => $acUnitId,
                    'item_name'            => trim("{$brand} {$model}"),
                    'brand'                => $brand,
                    'model'                => $model,
                    'serial_number'        => $serialNumber,
                    'sub_category'         => $unitType,
                    'item_type'            => 'AC Unit',
                    'horsepower'           => "{$rawHp} HP",
                    'quantity'             => 1,
                    'unit'                 => 'unit',
                    'cost_price'           => round($sellingPrice * 0.78, 2),
                    'unit_price'           => $sellingPrice,
                    'total_amount'         => $sellingPrice,
                    'profit'               => round($sellingPrice * 0.22, 2),
                    'payment_method'       => $booking->service_payment_method ?: 'Cash',
                    'payment_status'       => 'Paid',
                    'client_id'            => $booking->client_id,
                    'customer_name'        => $customerName,
                    'customer_contact'     => $customerContact,
                    'warranty_period'      => $hasUnitWarranty ? $maxMonths : 0,
                    'warranty_start_date'  => $hasUnitWarranty ? $startDate->toDateString() : null,
                    'warranty_expiry_date' => $hasUnitWarranty ? $expiryDate?->toDateString() : null,
                    'warranty_status'      => $hasUnitWarranty ? 'Active' : 'Not Applicable',
                    'sold_at'              => now(),
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ];
                if (Schema::hasColumn('inventory_sales', 'warranty_tiers_snapshot')) {
                    $saleRow['warranty_tiers_snapshot'] = json_encode($resolvedTiers);
                }
                DB::table('inventory_sales')->insert($saleRow);
            }
        }

        $this->activateAcUnitWarrantyForecast($acUnitId, [
            'warranty_tiers_snapshot' => $resolvedTiers,
            'warranty_period'         => $hasUnitWarranty ? $maxMonths : 0,
            'warranty_start_date'     => $hasUnitWarranty ? $startDate->toDateString() : null,
            'warranty_expiry_date'    => $hasUnitWarranty ? $expiryDate?->toDateString() : null,
            'not_applicable'          => ! $hasUnitWarranty,
            'customer_name'           => $customerName,
            'customer_contact'        => $customerContact,
        ]);
    }

    /**
     * Determine what service to suggest next based on the service the customer availed.
     */
    protected function resolveNextServiceChain(string $sourceServiceName, int $clientId): array
    {
        $cleaningService = Service::where('service_name', 'like', '%Cleaning%')->first();
        $repairService = Service::where('service_name', 'like', '%Repair%')->orWhere('service_name', 'like', '%Check-up%')->first();

        $lower = strtolower($sourceServiceName);

        if (str_contains($lower, 'install')) {
            return [
                'recommended_service_id'   => $cleaningService?->service_id,
                'recommended_service_name' => $cleaningService?->service_name ?? 'Cleaning / Preventive Maintenance',
                'base_days'                => 90,
                'reason'                   => 'Post-installation 3-month maintenance check, refrigerant pressure check, and initial coil sanitation.',
            ];
        }

        if (str_contains($lower, 'repair') || str_contains($lower, 'check')) {
            return [
                'recommended_service_id'   => $cleaningService?->service_id,
                'recommended_service_name' => $cleaningService?->service_name ?? 'Cleaning / Preventive Maintenance',
                'base_days'                => 90,
                'reason'                   => 'Post-repair 3-month follow-up and preventive chemical cleaning to protect newly serviced components.',
            ];
        }

        // Default: Customer availed Cleaning / Preventive Maintenance
        // Check if they have had 3+ cleanings; if so, suggest a comprehensive Check-up & Maintenance
        $completedCleanings = Booking::where('client_id', $clientId)
            ->where('booking_status', 'Completed')
            ->count();

        if ($completedCleanings >= 3 && $repairService) {
            return [
                'recommended_service_id'   => $repairService->service_id,
                'recommended_service_name' => $repairService->service_name,
                'base_days'                => 90,
                'reason'                   => 'Unit has completed multiple cleaning cycles; a comprehensive mechanical & electrical diagnostic check-up is forecasted next (3-month cycle).',
            ];
        }

        return [
            'recommended_service_id'   => $cleaningService?->service_id,
            'recommended_service_name' => $cleaningService?->service_name ?? 'Cleaning / Preventive Maintenance',
            'base_days'                => 90,
            'reason'                   => 'Routine quarterly 3-month cooling tower & coil sanitation to prevent scale buildup and high power draw.',
        ];
    }

    /**
     * Compute urgency status based on days remaining until predicted due date.
     */
    public function computeUrgencyLevel(Carbon $predictedDueDate, bool $hasActiveBooking = false): string
    {
        if ($hasActiveBooking) {
            return 'Scheduled';
        }

        $daysRemaining = (int) now()->startOfDay()->diffInDays($predictedDueDate->copy()->startOfDay(), false);

        if ($daysRemaining < -7) {
            return 'Upcoming';
        }

        if ($daysRemaining <= 0) {
            return 'Due This Week';
        }

        if ($daysRemaining <= 7) {
            return 'Due Soon';
        }

        return 'Upcoming';
    }

    /**
     * Check whether a completed-booking forecast currently has an unacknowledged due alert.
     */
    public function isForecastAlertActive(ServiceForecast $forecast, bool $hasActiveBooking = false): bool
    {
        return ! $hasActiveBooking
            && $forecast->urgency_level !== 'Dismissed'
            && $forecast->reminder_sent_at !== null
            && $forecast->last_reminded_due_date !== null
            && $forecast->alert_acknowledged_at === null;
    }

    /**
     * Dispatch a notification to the customer when their completed-booking countdown ends
     * and the next 3-month maintenance cycle starts.
     */
    protected function notifyCustomerForecastCycleReached(
        ServiceForecast $forecast,
        Carbon $reachedDueDate,
        Carbon $nextDueDate,
        int $newCycleNumber
    ): bool {
        $forecast->loadMissing('customer');
        if (! $forecast->customer) {
            return false;
        }

        $unitLabel = $forecast->unit_summary ?: 'your serviced AC unit';
        $title = "Maintenance Due: {$forecast->recommended_service_name}";
        $msg = "3-month countdown ended ({$reachedDueDate->format('M d, Y')}) for {$unitLabel}. Next 3-month countdown started (due {$nextDueDate->format('M d, Y')}).";

        try {
            if (Schema::hasTable('notifications')) {
                $forecast->customer->notify(new ForecastReminderNotification(
                    'customer_maintenance',
                    $title,
                    $msg,
                    [
                        'forecast_id'            => (int) $forecast->forecast_id,
                        'source_booking_id'      => $forecast->source_booking_id ? (int) $forecast->source_booking_id : null,
                        'recommended_service_id' => $forecast->recommended_service_id ? (int) $forecast->recommended_service_id : null,
                        'cycle_number'           => $newCycleNumber,
                        'reached_due_date'       => $reachedDueDate->toDateString(),
                        'next_due_date'          => $nextDueDate->toDateString(),
                        'cycle'                  => '3_months',
                    ]
                ));

                return true;
            }
        } catch (\Throwable $e) {
            // Continue gracefully if notifications table isn't migrated
        }

        return false;
    }

    /**
     * Check if a completed booking's 3-month countdown has reached the end,
     * notify & flag a visible customer alert, and immediately loop to start the next 3-month countdown.
     */
    public function syncAndRolloverForecast(ServiceForecast $forecast, bool $allowTodayEndGrace = false): bool
    {
        if ($forecast->urgency_level === 'Dismissed') {
            return false;
        }

        // Strict scope guard: looped countdown only applies to eligible completed bookings.
        if ($forecast->source_booking_id) {
            $sourceBooking = Booking::with('service')->find($forecast->source_booking_id);
            if (! $sourceBooking || $sourceBooking->booking_status !== 'Completed' || ! $this->isServiceEligibleForMaintenance($sourceBooking)) {
                return false;
            }
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $now = Carbon::now($tz);

        $hasActiveBooking = Booking::where('client_id', $forecast->user_id)
            ->whereIn('service_id', [2, 3])
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
            ->exists();

        if ($hasActiveBooking) {
            $updates = [];
            if ($forecast->urgency_level !== 'Scheduled') {
                $updates['urgency_level'] = 'Scheduled';
            }
            if ($forecast->alert_acknowledged_at === null && $forecast->reminder_sent_at !== null) {
                $updates['alert_acknowledged_at'] = $now;
            }
            if (! empty($updates)) {
                $forecast->update($updates);
            }
            return false;
        }

        $cycleDays = max(1, (int) ($forecast->adjusted_interval_days ?: 90));
        $lastDate = $forecast->last_service_date
            ? Carbon::parse($forecast->last_service_date, $tz)->startOfDay()
            : $now->copy()->startOfDay();
        $dueDate = $forecast->predicted_due_date
            ? Carbon::parse($forecast->predicted_due_date, $tz)->startOfDay()
            : $lastDate->copy()->addDays($cycleDays);

        $cutoff = $allowTodayEndGrace ? $now->copy()->addMinutes(5) : $now;

        // If staff manually adjusted the forecasted date to an already-past date (e.g. overdue tracking),
        // preserve that manual date instead of auto-rolling it 90 days forward.
        $preserveManualPastDate = $forecast->manually_adjusted_at !== null
            && $dueDate->copy()->setTime(8, 0, 0)->lessThanOrEqualTo(
                Carbon::parse($forecast->manually_adjusted_at, $tz)
            );

        $rolled = false;
        $loopsAdded = 0;
        $lastReachedDueDate = null;
        $guard = 0;
        while (! $preserveManualPastDate && $dueDate->copy()->setTime(8, 0, 0)->lessThanOrEqualTo($cutoff) && $guard < 48) {
            $lastReachedDueDate = $dueDate->copy();
            $lastDate = $dueDate->copy();
            $dueDate = $lastDate->copy()->addDays($cycleDays);
            $rolled = true;
            $loopsAdded++;
            $guard++;
        }

        if ($preserveManualPastDate) {
            $daysRem = (int) $now->copy()->startOfDay()->diffInDays($dueDate->copy()->startOfDay(), false);
            $manualUrgency = $daysRem < 0 ? 'Overdue' : $this->computeUrgencyLevel($dueDate, false);
            if ($forecast->urgency_level !== $manualUrgency) {
                $forecast->update(['urgency_level' => $manualUrgency]);
            }
            return false;
        }

        if ($rolled && $lastReachedDueDate) {
            $reachedDateString = $lastReachedDueDate->toDateString();
            $prevRemindedDate = $forecast->last_reminded_due_date
                ? Carbon::parse($forecast->last_reminded_due_date, $tz)->toDateString()
                : null;
            $isNewCycleAlert = ($prevRemindedDate !== $reachedDateString);
            $newCycleCount = (int) ($forecast->cycle_count ?? 0) + $loopsAdded;
            $nextUrgency = $this->computeUrgencyLevel($dueDate, false);

            $forecast->update([
                'last_service_date'      => $lastDate->toDateString(),
                'predicted_due_date'     => $dueDate->toDateString(),
                'base_interval_days'     => 90,
                'adjusted_interval_days' => $cycleDays,
                'urgency_level'          => $nextUrgency,
                'cycle_count'            => $newCycleCount,
                'last_reminded_due_date' => $reachedDateString,
                'reminder_sent_at'       => $isNewCycleAlert ? $now : ($forecast->reminder_sent_at ?? $now),
                'alert_acknowledged_at'  => $isNewCycleAlert ? null : $forecast->alert_acknowledged_at,
                'recommendation_reason'  => "Maintenance due reached ({$lastReachedDueDate->format('M d, Y')}). Cycle #" . ($newCycleCount + 1) . " started.",
            ]);

            if ($isNewCycleAlert) {
                $this->notifyCustomerForecastCycleReached($forecast, $lastReachedDueDate, $dueDate, $newCycleCount + 1);
            }

            return true;
        }

        $urgency = $this->computeUrgencyLevel($dueDate, false);
        if ($forecast->urgency_level !== $urgency) {
            $forecast->update(['urgency_level' => $urgency]);
        }

        return false;
    }

    /**
     * Manually update a customer's forecasted next PMS service date from Calendar Summary.
     * Persists audit metadata, recalculates urgency, and resets reminder flags so
     * ForecastingService & EvaluateForecastsCommand stay in sync.
     */
    public function updateForecastDueDate(
        ServiceForecast $forecast,
        string $newDateStr,
        int $editorUserId,
        ?string $note = null
    ): ServiceForecast {
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();
        $newDueDate = Carbon::parse($newDateStr, $tz)->startOfDay();

        $hasActiveBooking = Booking::where('client_id', $forecast->user_id)
            ->whereIn('service_id', [2, 3])
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
            ->exists();

        $daysRemaining = (int) $today->diffInDays($newDueDate, false);
        if ($hasActiveBooking) {
            $urgency = 'Scheduled';
        } elseif ($daysRemaining < 0) {
            $urgency = 'Overdue';
        } elseif ($daysRemaining === 0) {
            $urgency = 'Due This Week';
        } elseif ($daysRemaining <= 7) {
            $urgency = 'Due Soon';
        } else {
            $urgency = 'Upcoming';
        }

        $adjustedInterval = (int) ($forecast->adjusted_interval_days ?: 90);
        if ($forecast->last_service_date) {
            $lastDate = Carbon::parse($forecast->last_service_date, $tz)->startOfDay();
            $diff = (int) $lastDate->diffInDays($newDueDate, false);
            if ($diff >= 1) {
                $adjustedInterval = $diff;
            }
        }

        $cleanNote = $note !== null ? trim($note) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
        }

        $updateData = [
            'predicted_due_date'     => $newDueDate->toDateString(),
            'adjusted_interval_days' => $adjustedInterval,
            'urgency_level'          => $urgency,
            'reminder_sent_at'       => null,
            'last_reminded_due_date' => null,
            'alert_acknowledged_at'  => null,
        ];

        if (Schema::hasColumn('service_forecasts', 'manually_adjusted_by')) {
            $updateData['manually_adjusted_by'] = $editorUserId;
        }
        if (Schema::hasColumn('service_forecasts', 'manually_adjusted_at')) {
            $updateData['manually_adjusted_at'] = now();
        }
        if (Schema::hasColumn('service_forecasts', 'adjustment_note')) {
            $updateData['adjustment_note'] = $cleanNote;
        }

        $forecast->update($updateData);

        return $forecast->fresh(['customer', 'sourceBooking', 'recommendedService', 'adjustedBy']);
    }

    /**
     * Serialize a completed-booking forecast into the frontend reminder payload.
     */
    protected function formatBookingReminderPayload(ServiceForecast $forecast, int $bookingId, bool $hasActiveFollowUp): array
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        $cycleDays = max(1, (int) ($forecast->adjusted_interval_days ?: 90));
        $lastDate = $forecast->last_service_date
            ? Carbon::parse($forecast->last_service_date, $tz)->startOfDay()
            : $today->copy();
        $dueDate = $forecast->predicted_due_date
            ? Carbon::parse($forecast->predicted_due_date, $tz)->startOfDay()
            : $lastDate->copy()->addDays($cycleDays);

        $daysRemaining = (int) $today->diffInDays($dueDate, false);
        $elapsedDays = max(0, min($cycleDays, (int) $lastDate->diffInDays($today, false)));
        $progressPercent = max(0, min(100, (int) round((($cycleDays - $elapsedDays) / $cycleDays) * 100)));

        if ($hasActiveFollowUp) {
            $status = 'Scheduled';
        } elseif ($daysRemaining <= 0) {
            $status = 'Due Now';
        } elseif ($daysRemaining <= 7) {
            $status = 'Due Soon';
        } else {
            $status = 'Upcoming';
        }

        $dueTimeStr = '08:00:00';
        $targetTimestamp = $dueDate->copy()->setTime(8, 0, 0);
        $cycleCount = (int) ($forecast->cycle_count ?? 0);
        $lastRemindedDate = $forecast->last_reminded_due_date
            ? Carbon::parse($forecast->last_reminded_due_date, $tz)
            : null;
        $isAlertActive = $this->isForecastAlertActive($forecast, $hasActiveFollowUp);

        return [
            'forecast_id'              => (int) $forecast->forecast_id,
            'booking_id'               => $bookingId,
            'source_service_name'      => $forecast->source_service_name,
            'recommended_service_id'   => (int) ($forecast->recommended_service_id ?: 3),
            'recommended_service_name' => $forecast->recommended_service_name ?: 'Cleaning / Preventive Maintenance',
            'cleaning_service_id'      => 3,
            'repair_service_id'        => 2,
            'unit_summary'             => $forecast->unit_summary,
            'cycle_days'               => $cycleDays,
            'cycle_label'              => '3 Months',
            'cycle_count'              => $cycleCount,
            'cycle_number'             => $cycleCount + 1,
            'last_service_date'        => $lastDate->toDateString(),
            'last_service_formatted'   => $lastDate->format('M d, Y'),
            'due_date'                 => $dueDate->toDateString(),
            'due_time'                 => $dueTimeStr,
            'due_date_formatted'       => $dueDate->format('M d, Y'),
            'due_datetime_formatted'   => $targetTimestamp->format('M d, Y • h:i A'),
            'target_iso'               => $targetTimestamp->toIso8601String(),
            'time_zone'                => $tz,
            'days_remaining'           => $daysRemaining,
            'progress_percent'         => $progressPercent,
            'status'                   => $status,
            'reminder_sent'            => (bool) $forecast->reminder_sent_at,
            'reminder_sent_at'         => $forecast->reminder_sent_at?->toIso8601String(),
            'last_reminded_due_date'   => $lastRemindedDate?->toDateString(),
            'last_reminded_formatted'  => $lastRemindedDate?->format('M d, Y'),
            'alert_acknowledged_at'    => $forecast->alert_acknowledged_at?->toIso8601String(),
            'is_alert_active'          => $isAlertActive,
        ];
    }

    /**
     * Trigger or synchronize a cycle rollover when a completed booking's countdown reaches 0 in real time.
     */
    public function completeCustomerForecastCycle(int $userId, int $forecastId): array
    {
        $this->ensureTablesExist();

        $forecast = ServiceForecast::where('user_id', $userId)
            ->where('forecast_id', $forecastId)
            ->firstOrFail();

        $rolledOver = $this->syncAndRolloverForecast($forecast, true);
        $forecast->refresh();

        $hasActiveBooking = Booking::where('client_id', $userId)
            ->whereIn('service_id', [2, 3])
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
            ->exists();

        $bookingId = (int) ($forecast->source_booking_id ?: 0);

        return [
            'rolled_over' => $rolledOver,
            'reminder'    => $this->formatBookingReminderPayload($forecast, $bookingId, $hasActiveBooking),
        ];
    }

    /**
     * Dismiss/acknowledge the visible due alert banner for a completed booking forecast
     * without stopping the newly restarted 3-month countdown loop.
     */
    public function acknowledgeCustomerForecastAlert(int $userId, int $forecastId): ServiceForecast
    {
        $this->ensureTablesExist();

        $forecast = ServiceForecast::where('user_id', $userId)
            ->where('forecast_id', $forecastId)
            ->firstOrFail();

        $forecast->update([
            'alert_acknowledged_at' => now(),
        ]);

        return $forecast->fresh();
    }

    /**
     * Build a map of automated Repair/Check-up & Cleaning/Preventive Maintenance reminder countdowns
     * keyed by booking_id for completed eligible bookings (Installation, Repair/Check-up, Cleaning/Preventive Maintenance).
     */
    public function getBookingMaintenanceRemindersMap(iterable $bookings): array
    {
        $eligibleRows = [];
        $clientIds = [];

        foreach ($bookings as $row) {
            if (($row->booking_status ?? '') !== 'Completed') {
                continue;
            }
            if (! $this->isServiceEligibleForMaintenance($row)) {
                continue;
            }
            $bid = (int) ($row->booking_id ?? 0);
            if ($bid <= 0) {
                continue;
            }
            $eligibleRows[$bid] = $row;
            if (! empty($row->client_id)) {
                $clientIds[] = (int) $row->client_id;
            }
        }

        if (empty($eligibleRows)) {
            return [];
        }

        $this->ensureTablesExist();

        $eligibleBookingIds = array_keys($eligibleRows);
        $forecastsByBooking = ServiceForecast::whereIn('source_booking_id', $eligibleBookingIds)
            ->get()
            ->keyBy(fn (ServiceForecast $f) => (int) $f->source_booking_id);

        foreach ($eligibleBookingIds as $bid) {
            if (! $forecastsByBooking->has($bid)) {
                $generated = $this->generateCustomerForecastForBooking($bid);
                if ($generated) {
                    $forecastsByBooking->put($bid, $generated);
                }
            }
        }

        $uniqueClientIds = array_values(array_unique(array_filter($clientIds)));
        $activeFollowUpClientLookup = [];
        if (! empty($uniqueClientIds)) {
            $activeClientIds = Booking::whereIn('client_id', $uniqueClientIds)
                ->whereIn('service_id', [2, 3])
                ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
                ->pluck('client_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();
            $activeFollowUpClientLookup = array_fill_keys($activeClientIds, true);
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();
        $now = Carbon::now($tz);
        $result = [];

        foreach ($eligibleRows as $bid => $row) {
            /** @var ServiceForecast|null $forecast */
            $forecast = $forecastsByBooking->get($bid);
            if (! $forecast) {
                continue;
            }

            $clientId = (int) ($row->client_id ?? $forecast->user_id ?? 0);
            $hasActiveFollowUp = isset($activeFollowUpClientLookup[$clientId]);

            $this->syncAndRolloverForecast($forecast);
            $forecast->refresh();

            $result[$bid] = $this->formatBookingReminderPayload($forecast, $bid, $hasActiveFollowUp);
        }

        return $result;
    }

    /**
     * Get and synchronize predictive maintenance forecasts for a specific customer.
     */
    public function getCustomerForecasts(int $userId): array
    {
        $this->ensureTablesExist();

        // Backfill forecasts for completed bookings that don't have one yet
        $completedBookings = Booking::with('service')
            ->where('client_id', $userId)
            ->where('booking_status', 'Completed')
            ->orderByDesc('scheduled_date')
            ->limit(10)
            ->get();

        foreach ($completedBookings as $cb) {
            if (! $this->isServiceEligibleForMaintenance($cb)) {
                continue;
            }
            $exists = ServiceForecast::where('user_id', $userId)
                ->where('source_booking_id', $cb->booking_id)
                ->exists();
            if (! $exists) {
                $this->generateCustomerForecastForBooking((int) $cb->booking_id);
            }
        }

        // If the customer has no completed bookings or real service history yet, return an empty list for a fresh start
        $forecasts = ServiceForecast::where('user_id', $userId)
            ->where('urgency_level', '!=', 'Dismissed')
            ->orderBy('predicted_due_date', 'asc')
            ->get();

        foreach ($forecasts as $f) {
            $this->syncAndRolloverForecast($f);
        }

        $forecasts = ServiceForecast::where('user_id', $userId)
            ->where('urgency_level', '!=', 'Dismissed')
            ->orderBy('predicted_due_date', 'asc')
            ->get();

        $hasActiveBooking = Booking::where('client_id', $userId)
            ->whereIn('service_id', [2, 3])
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
            ->exists();

        if ($forecasts->isEmpty()) {
            return [];
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        return $forecasts->map(function (ServiceForecast $f) use ($hasActiveBooking, $tz, $today) {
            $dueDate = Carbon::parse($f->predicted_due_date, $tz)->startOfDay();
            $lastDate = Carbon::parse($f->last_service_date, $tz)->startOfDay();
            $daysRemaining = (int) $today->diffInDays($dueDate, false);
            $urgency = $this->computeUrgencyLevel($dueDate, $hasActiveBooking);

            if ($f->urgency_level !== $urgency && $f->urgency_level !== 'Dismissed') {
                $f->update(['urgency_level' => $urgency]);
            }

            // Compute estimated unit health percentage (100% right after service -> decays toward due date)
            $totalSpan = max(1, $f->adjusted_interval_days);
            $elapsed = max(0, (int) $lastDate->diffInDays($today, false));
            $healthScore = max(35, min(100, (int) round(100 - (($elapsed / $totalSpan) * 55))));

            $targetTimestamp = $dueDate->copy()->setTime(8, 0, 0);
            $cycleCount = (int) ($f->cycle_count ?? 0);
            $lastRemindedDate = $f->last_reminded_due_date
                ? Carbon::parse($f->last_reminded_due_date, $tz)
                : null;
            $isAlertActive = $this->isForecastAlertActive($f, $hasActiveBooking);

            return [
                'forecast_id'              => $f->forecast_id,
                'source_booking_id'        => $f->source_booking_id,
                'source_service_name'      => $f->source_service_name,
                'recommended_service_id'   => $f->recommended_service_id,
                'recommended_service_name' => $f->recommended_service_name,
                'unit_summary'             => $f->unit_summary,
                'last_service_date'        => $lastDate->format('M d, Y'),
                'last_service_raw'         => $lastDate->toDateString(),
                'predicted_due_date'       => $dueDate->format('M d, Y'),
                'predicted_due_date_raw'   => $dueDate->toDateString(),
                'target_iso'               => $targetTimestamp->toIso8601String(),
                'due_datetime_formatted'   => $targetTimestamp->format('M d, Y • h:i A'),
                'time_zone'                => $tz,
                'days_remaining'           => $daysRemaining,
                'base_interval_days'       => $f->base_interval_days,
                'adjusted_interval_days'   => $f->adjusted_interval_days,
                'wear_factor'              => $f->wear_factor,
                'health_score'             => $healthScore,
                'urgency_level'            => $urgency,
                'recommendation_reason'    => $f->recommendation_reason,
                'cycle_label'              => '3 Months',
                'cycle_count'              => $cycleCount,
                'cycle_number'             => $cycleCount + 1,
                'is_due_this_week'         => ($urgency === 'Due This Week'),
                'is_alert_active'          => $isAlertActive,
                'reminder_sent_at'         => $f->reminder_sent_at?->toIso8601String(),
                'last_reminded_due_date'   => $lastRemindedDate?->toDateString(),
                'last_reminded_formatted'  => $lastRemindedDate?->format('M d, Y'),
                'alert_acknowledged_at'    => $f->alert_acknowledged_at?->toIso8601String(),
            ];
        })->sortByDesc(fn ($item) => ! empty($item['is_alert_active']) ? 1 : 0)->values()->all();
    }

    /**
     * Seed default realistic certifications for technicians if they have none recorded yet,
     * and return their live certification compliance forecast.
     */
    public function getTechnicianCertifications(int $userId): array
    {
        $this->ensureTablesExist();

        $existing = TechnicianCertification::where('user_id', $userId)->get();

        if ($existing->isEmpty()) {
            $defaults = [
                [
                    'user_id'            => $userId,
                    'certification_name' => 'TESDA RAC Servicing (DOMRAC / Commercial) NC II',
                    'issuing_body'       => 'TESDA Philippines',
                    'certificate_number' => sprintf('TESDA-RAC-%04d-%d', $userId, rand(1000, 9999)),
                    'issued_date'        => now()->subMonths(12)->addDays(5)->toDateString(),
                    'expiry_date'        => now()->addDays(5)->toDateString(), // Expiring within 1 week (5 days left) to trigger reminder
                    'renewal_lead_days'  => 7,
                    'status'             => 'Expiring Soon',
                    'notes'              => 'Mandatory national competency certification for commercial air conditioning and split/window servicing.',
                ],
                [
                    'user_id'            => $userId,
                    'certification_name' => 'DENR-EMB Ozone Depleting Substances (ODS) & HFC Refrigerant Handler',
                    'issuing_body'       => 'DENR Environmental Management Bureau',
                    'certificate_number' => sprintf('DENR-REF-%04d', $userId * 17),
                    'issued_date'        => now()->subMonths(10)->toDateString(),
                    'expiry_date'        => now()->addMonths(14)->toDateString(),
                    'renewal_lead_days'  => 7,
                    'status'             => 'Active',
                    'notes'              => 'Required for legal recovery, charging, and handling of R410A, R32, and industrial chiller refrigerants.',
                ],
                [
                    'user_id'            => $userId,
                    'certification_name' => 'DOLE-OSHC Working at Heights & Industrial Cooling Tower Safety',
                    'issuing_body'       => 'DOLE Occupational Safety & Health Center',
                    'certificate_number' => sprintf('OSHC-CT-%04d', $userId * 23),
                    'issued_date'        => now()->subMonths(6)->toDateString(),
                    'expiry_date'        => now()->addMonths(6)->toDateString(),
                    'renewal_lead_days'  => 7,
                    'status'             => 'Active',
                    'notes'              => 'Required before dispatching to centralized rooftop cooling towers and confined water basin overhauls.',
                ],
            ];

            foreach ($defaults as $row) {
                TechnicianCertification::create($row);
            }

            $existing = TechnicianCertification::where('user_id', $userId)->get();
        } else {
            // Migrate legacy 45/60-day seeded lead days to the 7-day (1 week) forecasting rule
            foreach ($existing as $certRow) {
                if ((int) $certRow->renewal_lead_days > 7) {
                    $expDays = (int) now()->startOfDay()->diffInDays(Carbon::parse($certRow->expiry_date)->startOfDay(), false);
                    $updateData = ['renewal_lead_days' => 7];
                    // If this was the demo expiring TESDA cert seeded at ~18 days, bring it inside the 1-week (5 days) window so the reminder triggers immediately
                    if ($expDays > 7 && $expDays <= 25 && str_contains((string) $certRow->certification_name, 'TESDA') && $certRow->status !== 'Renewal Submitted') {
                        $updateData['expiry_date'] = now()->addDays(5)->toDateString();
                    }
                    $certRow->update($updateData);
                }
            }
            $existing = TechnicianCertification::where('user_id', $userId)->get();
        }

        return $existing->map(function (TechnicianCertification $cert) {
            $expiry = Carbon::parse($cert->expiry_date)->startOfDay();
            $daysLeft = (int) now()->startOfDay()->diffInDays($expiry, false);
            $leadDays = 7; // 1 week forecasting reminder threshold

            if ($cert->status === 'Renewal Submitted') {
                $computedStatus = 'Renewal Submitted';
            } elseif ($cert->status === 'Renewal Declined') {
                $computedStatus = 'Renewal Declined';
            } elseif ($daysLeft < 0) {
                $computedStatus = 'Expired';
            } elseif ($daysLeft <= 3) {
                $computedStatus = 'Critical';
            } elseif ($daysLeft <= $leadDays) {
                $computedStatus = 'Expiring Soon';
            } else {
                $computedStatus = 'Active';
            }

            if ($cert->status !== $computedStatus && ! in_array($cert->status, ['Renewal Submitted', 'Renewal Declined'], true)) {
                $cert->update(['status' => $computedStatus]);
            }

            $isReminderTriggered = ($daysLeft <= $leadDays) || in_array($computedStatus, ['Renewal Submitted', 'Renewal Declined'], true);
            $hasSubmittedOnce = $computedStatus === 'Renewal Submitted';
            $canTechnicianSubmit = ($daysLeft <= $leadDays) && ! $hasSubmittedOnce;

            return [
                'certification_id'      => $cert->certification_id,
                'user_id'               => $cert->user_id,
                'certification_name'    => $cert->certification_name,
                'issuing_body'          => $cert->issuing_body,
                'certificate_number'    => $cert->certificate_number,
                'issued_date'           => Carbon::parse($cert->issued_date)->format('M d, Y'),
                'issued_date_raw'       => Carbon::parse($cert->issued_date)->toDateString(),
                'expiry_date'           => $expiry->format('M d, Y'),
                'expiry_date_raw'       => $expiry->toDateString(),
                'days_until_expiry'     => $daysLeft,
                'renewal_lead_days'     => $leadDays,
                'status'                => $computedStatus,
                'is_reminder_triggered' => $isReminderTriggered,
                'has_submitted_once'    => $hasSubmittedOnce,
                'can_technician_submit' => $canTechnicianSubmit,
                'last_reminded_at'      => $cert->last_reminded_at ? Carbon::parse($cert->last_reminded_at)->format('M d, Y h:i A') : null,
                'notes'                 => $cert->notes,
                'action_notice'         => $this->buildCertificationNotice($cert->certification_name, $cert->issuing_body, $daysLeft, $computedStatus),
            ];
        })->sortBy('days_until_expiry')->values()->all();
    }

    protected function buildCertificationNotice(string $name, string $issuer, int $daysLeft, string $status): string
    {
        if ($status === 'Renewal Submitted') {
            return "Renewal submitted. Awaiting manager review and updated expiration date.";
        }
        if ($status === 'Renewal Declined') {
            return "Renewal submission was declined by manager. Please review feedback and resubmit valid certificate details.";
        }
        if ($daysLeft < 0) {
            $ago = abs($daysLeft);
            return "Certificate expired {$ago} days ago. You can upload your renewed certificate or request manager update.";
        }
        if ($daysLeft <= 7) {
            return "Expires in {$daysLeft} " . ($daysLeft === 1 ? 'day' : 'days') . ". You can now submit your renewal details for manager verification.";
        }

        return "Certificate is active and valid ({$daysLeft} days remaining). Renewal submission opens 7 days before expiration.";
    }

    /**
     * Build comprehensive Forecasting & Compliance Analytics for Manager & Super Admin dashboards.
     */
    public function getManagerForecastAnalytics(): array
    {
        $this->ensureTablesExist();

        // Ensure all completed bookings have forecasts generated
        $recentCompletedIds = Booking::where('booking_status', 'Completed')
            ->orderByDesc('booking_id')
            ->limit(25)
            ->pluck('booking_id');

        foreach ($recentCompletedIds as $bId) {
            $exists = ServiceForecast::where('source_booking_id', $bId)->exists();
            if (! $exists) {
                $this->generateCustomerForecastForBooking((int) $bId);
            }
        }

        // Ensure active technicians have certification records initialized
        $techUsers = User::whereIn('role_id', [5, 7])->limit(15)->get();
        foreach ($techUsers as $tech) {
            $this->getTechnicianCertifications((int) $tech->user_id);
        }

        // 1. Customer Maintenance Forecast Pipeline (Synchronize 3-Month Rollovers & Active Bookings)
        $rawForecasts = ServiceForecast::with(['customer', 'recommendedService'])
            ->where('urgency_level', '!=', 'Dismissed')
            ->orderBy('predicted_due_date', 'asc')
            ->limit(30)
            ->get();

        foreach ($rawForecasts as $rf) {
            $this->syncAndRolloverForecast($rf);
        }

        $customerForecasts = ServiceForecast::with(['customer', 'recommendedService'])
            ->where('urgency_level', '!=', 'Dismissed')
            ->orderBy('predicted_due_date', 'asc')
            ->limit(15)
            ->get()
            ->map(function (ServiceForecast $f) {
                $due = Carbon::parse($f->predicted_due_date)->startOfDay();
                $daysLeft = (int) now()->startOfDay()->diffInDays($due, false);
                $urgency = $this->computeUrgencyLevel($due);

                return [
                    'forecast_id'              => $f->forecast_id,
                    'customer_id'              => $f->user_id,
                    'customer_name'            => $f->customer?->name ?? 'Valued Customer',
                    'customer_contact'         => $f->customer?->contact_number ?? 'N/A',
                    'source_service_name'      => $f->source_service_name,
                    'recommended_service_name' => $f->recommended_service_name,
                    'estimated_revenue'        => (float) ($f->recommendedService?->base_price ?? 1500),
                    'unit_summary'             => $f->unit_summary,
                    'predicted_due_date'       => $due->format('M d, Y'),
                    'days_remaining'           => $daysLeft,
                    'urgency_level'            => $urgency,
                    'recommendation_reason'    => $f->recommendation_reason,
                    'reminder_sent'            => (bool) $f->reminder_sent_at,
                    'cycle_label'              => '3 Months',
                ];
            });

        // 2. Technician Certifications Compliance Overview (1-Week / 7-Day Forecasting Rule)
        $techAlerts = TechnicianCertification::with('technician')
            ->orderBy('expiry_date', 'asc')
            ->get()
            ->map(function (TechnicianCertification $c) {
                $expiry = Carbon::parse($c->expiry_date)->startOfDay();
                $daysLeft = (int) now()->startOfDay()->diffInDays($expiry, false);
                $leadDays = 7;
                $status = $c->status === 'Renewal Submitted'
                    ? 'Renewal Submitted'
                    : ($c->status === 'Renewal Declined'
                        ? 'Renewal Declined'
                        : ($daysLeft < 0 ? 'Expired' : ($daysLeft <= 3 ? 'Critical' : ($daysLeft <= $leadDays ? 'Expiring Soon' : 'Active'))));

                $tech = $c->technician;
                $techRole = ($tech && (int) $tech->role_id === 7) ? 'Head Technician' : 'Technician';

                return [
                    'certification_id'      => $c->certification_id,
                    'technician_id'         => $c->user_id,
                    'user_id'               => $c->user_id,
                    'technician_name'       => $tech?->name ?? 'Technician #' . $c->user_id,
                    'technician_role'       => $techRole,
                    'certification_name'    => $c->certification_name,
                    'issuing_body'          => $c->issuing_body,
                    'certificate_number'    => $c->certificate_number,
                    'issued_date'           => Carbon::parse($c->issued_date)->format('M d, Y'),
                    'expiry_date'           => $expiry->format('M d, Y'),
                    'expiry_date_raw'       => $expiry->toDateString(),
                    'days_until_expiry'     => $daysLeft,
                    'renewal_lead_days'     => $leadDays,
                    'status'                => $status,
                    'is_reminder_triggered' => ($daysLeft <= $leadDays) || in_array($status, ['Renewal Submitted', 'Renewal Declined'], true),
                    'has_submitted_once'    => $status === 'Renewal Submitted',
                    'can_technician_submit' => ($daysLeft <= $leadDays) && $status !== 'Renewal Submitted',
                    'notes'                 => $c->notes,
                    'action_notice'         => $this->buildCertificationNotice($c->certification_name, $c->issuing_body, $daysLeft, $status),
                ];
            });

        // 3. 4-Week Demand & Revenue Projection (Moving Average + Scheduled Maintenance Pipeline)
        $historicalWeeklyAvg = max(4, (int) round(Booking::where('created_at', '>=', now()->subWeeks(4))->count() / 4));
        $projectionSeries = [];
        for ($w = 1; $w <= 4; $w++) {
            $weekStart = now()->addWeeks($w - 1)->startOfWeek();
            $weekEnd = (clone $weekStart)->endOfWeek();

            $dueInWeek = ServiceForecast::whereBetween('predicted_due_date', [$weekStart->toDateString(), $weekEnd->toDateString()])->count();
            $projectedJobs = $historicalWeeklyAvg + $dueInWeek + ($w === 2 ? 2 : 1);

            $projectionSeries[] = [
                'period'               => 'Wk ' . $w . ' (' . $weekStart->format('M d') . ')',
                'baseline_demand'      => $historicalWeeklyAvg,
                'predictive_reminders' => $dueInWeek + 2,
                'total_projected_jobs' => $projectedJobs,
            ];
        }

        $dueSoonCustomersCount = $customerForecasts->whereIn('urgency_level', ['Due Soon', 'Overdue'])->count();
        $expiringCertsCount = $techAlerts->whereIn('status', ['Expired', 'Critical', 'Expiring Soon'])->count();
        $projectedPipelineRevenue = $customerForecasts->sum('estimated_revenue');

        $warrantySync = $this->syncExpiredAcWarrantiesAndReleaseParts();

        return [
            'summary' => [
                'due_soon_customers'         => $dueSoonCustomersCount,
                'total_tracked_units'        => $customerForecasts->count(),
                'expiring_certifications'    => $expiringCertsCount,
                'projected_pipeline_revenue' => $projectedPipelineRevenue,
                'active_ac_warranties'       => $warrantySync['active_warranties_count'] ?? 0,
                'expired_ac_warranties'      => $warrantySync['expired_warranties_count'] ?? 0,
                'reserved_spare_parts'       => $warrantySync['reserved_parts_count'] ?? 0,
            ],
            'customer_forecasts' => $customerForecasts->values()->all(),
            'technician_alerts'  => $techAlerts->values()->all(),
            'demand_projection'  => $projectionSeries,
            'warranty_forecasts' => $warrantySync['units'] ?? [],
        ];
    }

    /**
     * Activate warranty forecasting for a purchased/sold AC unit and automatically reserve
     * compatible spare parts (from On-Hand if available, or Order Base if not on-hand).
     */
    public function activateAcUnitWarrantyForecast(int $acUnitId, array $options = []): array
    {
        $this->ensureTablesExist();

        $unit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();
        if (! $unit) {
            return ['activated' => false, 'reserved_parts' => []];
        }

        $warrantyService = app(WarrantyTierService::class);
        $linkedOrder = Schema::hasTable('ac_unit_orders')
            ? DB::table('ac_unit_orders')->where('ac_unit_id', $acUnitId)->orderByDesc('order_id')->first()
            : null;
        $snapshotRaw = $options['warranty_tiers_snapshot']
            ?? ($linkedOrder?->warranty_tiers_snapshot ?? null)
            ?? ($unit->warranty_tiers ?? null);
        $legacyMonths = $snapshotRaw === null
            ? (isset($options['warranty_period'])
                ? (int) $options['warranty_period']
                : (int) ($unit->warranty_period ?? 0))
            : null;
        $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);

        // No warranty / Not Applicable: do not activate warranty or reserve spare parts
        if (! empty($options['not_applicable']) || (empty($resolvedTiers) && empty($options['warranty_expiry_date']))) {
            $noWarrantyUpdate = [
                'warranty_period'      => 0,
                'warranty_start_date'  => null,
                'warranty_expiry_date' => null,
                'warranty_status'      => 'Not Applicable',
                'updated_at'           => now(),
            ];
            if (! empty($options['customer_name'])) {
                $noWarrantyUpdate['customer_name'] = $options['customer_name'];
            }
            if (! empty($options['customer_contact'])) {
                $noWarrantyUpdate['customer_contact'] = $options['customer_contact'];
            }
            if (empty($unit->sold_at)) {
                $noWarrantyUpdate['sold_at'] = now();
            }
            DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->update($noWarrantyUpdate);

            if (Schema::hasTable('inventory_sales')) {
                DB::table('inventory_sales')
                    ->where('sale_type', 'ac_unit')
                    ->where('ac_unit_id', $acUnitId)
                    ->update([
                        'warranty_period'      => 0,
                        'warranty_start_date'  => null,
                        'warranty_expiry_date' => null,
                        'warranty_status'      => 'Not Applicable',
                        'updated_at'           => now(),
                    ]);
            }

            $this->releaseSparePartsForAcUnit($acUnitId, (string) ($unit->serial_number ?? ''));

            return [
                'activated'            => false,
                'warranty_status'      => 'Not Applicable',
                'warranty_start_date'  => null,
                'warranty_expiry_date' => null,
                'days_left'            => null,
                'reserved_parts'       => [],
            ];
        }

        $startDateStr = $options['warranty_start_date']
            ?? $unit->warranty_start_date
            ?? ($unit->sold_at ? Carbon::parse($unit->sold_at)->toDateString() : null)
            ?? now()->toDateString();

        $startDate = Carbon::parse($startDateStr)->startOfDay();

        $evaluatedTiers = ! empty($resolvedTiers)
            ? $warrantyService->evaluateTiers($resolvedTiers, $startDate->toDateString())
            : null;

        $warrantyMonths = ! empty($resolvedTiers)
            ? max(1, $warrantyService->computeMaxDurationMonths($resolvedTiers))
            : (isset($options['warranty_period'])
                ? max(1, (int) $options['warranty_period'])
                : max(1, (int) ($unit->warranty_period ?: 12)));

        if (! empty($options['warranty_expiry_date'])) {
            $expiryDate = Carbon::parse($options['warranty_expiry_date'])->startOfDay();
        } elseif ($evaluatedTiers && ! empty($evaluatedTiers['overall_expiry_date'])) {
            $expiryDate = Carbon::parse($evaluatedTiers['overall_expiry_date'])->startOfDay();
        } else {
            $expiryDate = (clone $startDate)->addMonths($warrantyMonths)->startOfDay();
        }

        $daysLeft = (int) now()->startOfDay()->diffInDays($expiryDate, false);
        $warrantyStatus = $evaluatedTiers && $evaluatedTiers['has_warranty'] && empty($options['warranty_expiry_date'])
            ? $evaluatedTiers['overall_status']
            : ($daysLeft < 0 ? 'Expired' : ($daysLeft <= 30 ? 'Expiring Soon' : 'Active'));

        $updatePayload = [
            'warranty_period'      => $warrantyMonths,
            'warranty_start_date'  => $startDate->toDateString(),
            'warranty_expiry_date' => $expiryDate->toDateString(),
            'warranty_status'      => $warrantyStatus,
            'updated_at'           => now(),
        ];

        if (! empty($options['customer_name'])) {
            $updatePayload['customer_name'] = $options['customer_name'];
        }
        if (! empty($options['customer_contact'])) {
            $updatePayload['customer_contact'] = $options['customer_contact'];
        }
        if (empty($unit->sold_at)) {
            $updatePayload['sold_at'] = now();
        }

        DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->update($updatePayload);

        if (Schema::hasTable('inventory_sales')) {
            DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->where('ac_unit_id', $acUnitId)
                ->update([
                    'warranty_period'      => $warrantyMonths,
                    'warranty_start_date'  => $startDate->toDateString(),
                    'warranty_expiry_date' => $expiryDate->toDateString(),
                    'warranty_status'      => $warrantyStatus,
                    'updated_at'           => now(),
                ]);
        }

        $freshUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();

        if ($daysLeft < 0) {
            $released = $this->releaseSparePartsForAcUnit($acUnitId, $freshUnit->serial_number);
            return [
                'activated'            => true,
                'warranty_status'      => 'Expired',
                'warranty_start_date'  => $startDate->toDateString(),
                'warranty_expiry_date' => $expiryDate->toDateString(),
                'days_left'            => $daysLeft,
                'reserved_parts'       => [],
                'released_parts'       => $released,
            ];
        }

        $reservedParts = $this->reserveSparePartsForAcUnitWarranty(
            $freshUnit,
            $startDate->toDateString(),
            $expiryDate->toDateString(),
            $options['reserve_source'] ?? null
        );

        return [
            'activated'            => true,
            'warranty_status'      => $warrantyStatus,
            'warranty_start_date'  => $startDate->toDateString(),
            'warranty_expiry_date' => $expiryDate->toDateString(),
            'days_left'            => $daysLeft,
            'reserved_parts'       => $reservedParts,
        ];
    }

    /**
     * Reserve compatible spare parts for an AC unit under active warranty.
     * - Reserves from On-Hand spare parts if available in stock.
     * - Automatically reserves in Order Base spare parts when compatible spare parts are not currently on-hand.
     */
    public function reserveSparePartsForAcUnitWarranty(
        object $unit,
        string $startDate,
        string $expiryDate,
        ?string $preferredSource = null
    ): array {
        $acUnitId = (int) $unit->ac_unit_id;
        $serialNumber = (string) $unit->serial_number;
        $brand = trim((string) $unit->brand);
        $unitLabel = trim("{$unit->brand} {$unit->model} ({$unit->ac_type} • {$unit->horsepower} HP)");

        // Check if spare parts are already reserved for this AC unit
        $existingReserved = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where('reserved_for_ac_unit_id', $acUnitId)
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            })
            ->get();

        if ($existingReserved->isNotEmpty()) {
            DB::table('inventory_items')
                ->where('item_type', 'Spare Part')
                ->where('reserved_for_ac_unit_id', $acUnitId)
                ->update([
                    'warranty_start_date'  => $startDate,
                    'warranty_expiry_date' => $expiryDate,
                    'last_updated'         => now(),
                ]);

            return DB::table('inventory_items')
                ->where('item_type', 'Spare Part')
                ->where('reserved_for_ac_unit_id', $acUnitId)
                ->get()
                ->all();
        }

        // Find all non-archived, unreserved Spare Parts
        $candidateParts = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', 0);
            })
            ->where(function ($q) {
                $q->whereNull('is_warranty_reserved')->orWhere('is_warranty_reserved', 0);
            })
            ->whereNotIn('status', ['Sold', 'Defect', 'Warranty Reserved'])
            ->get();

        // Filter parts compatible with this AC unit's brand
        $brandMatchedOnHand = $candidateParts->filter(function ($part) use ($brand) {
            $isOnHand = in_array($part->status, ['Available', 'Available / On Hand', 'Low Stock'], true)
                && (int) $part->quantity_on_hand > 0;
            if (! $isOnHand) {
                return false;
            }
            $compat = strtolower((string) ($part->compatible_brands ?? ''));
            return $brand !== '' && str_contains($compat, strtolower($brand));
        })->values();

        $reservedRecords = [];

        // 1. Reserve from On-Hand if available (and not forced to order_base)
        if ($preferredSource !== 'order_base' && $brandMatchedOnHand->isNotEmpty()) {
            $onHandPart = $brandMatchedOnHand->first();
            $currentQty = (int) $onHandPart->quantity_on_hand;

            if ($currentQty > 1) {
                $newQty = $currentQty - 1;
                $reorder = (int) $onHandPart->reorder_level;
                $newStatus = $newQty <= 0 ? 'Out of Stock' : ($newQty <= $reorder ? 'Low Stock' : ($onHandPart->status ?: 'Available / On Hand'));

                DB::table('inventory_items')
                    ->where('item_id', $onHandPart->item_id)
                    ->update([
                        'quantity_on_hand' => $newQty,
                        'status'           => $newStatus,
                        'last_updated'     => now(),
                    ]);

                $reservedId = DB::table('inventory_items')->insertGetId([
                    'item_name'               => $onHandPart->item_name,
                    'item_type'               => 'Spare Part',
                    'inventory_mode'          => $onHandPart->inventory_mode ?? 'spare_part',
                    'folder_id'               => $onHandPart->folder_id,
                    'sub_category'            => $onHandPart->sub_category ?: 'PCBs & Controls',
                    'compatible_brands'       => $brand ?: $onHandPart->compatible_brands,
                    'quantity_on_hand'        => 1,
                    'initial_stock'           => 1,
                    'reorder_level'           => 1,
                    'unit'                    => $onHandPart->unit ?: 'pcs',
                    'capital'                 => $onHandPart->capital ?? 0,
                    'selling_price'           => $onHandPart->selling_price ?? 0,
                    'profit'                  => $onHandPart->profit ?? 0,
                    'supplier_name'           => $onHandPart->supplier_name,
                    'status'                  => 'Warranty Reserved',
                    'reservation_source'      => 'on_hand',
                    'is_warranty_reserved'    => true,
                    'reserved_for_ac_unit_id' => $acUnitId,
                    'reserved_for_serial'    => $serialNumber,
                    'reserved_for_unit_label' => $unitLabel,
                    'source_item_id'          => $onHandPart->item_id,
                    'warranty_start_date'     => $startDate,
                    'warranty_expiry_date'    => $expiryDate,
                    'created_at'              => now(),
                    'last_updated'            => now(),
                ], 'item_id');

                $reservedRecords[] = DB::table('inventory_items')->where('item_id', $reservedId)->first();
            } else {
                DB::table('inventory_items')
                    ->where('item_id', $onHandPart->item_id)
                    ->update([
                        'status'                  => 'Warranty Reserved',
                        'reservation_source'      => 'on_hand',
                        'is_warranty_reserved'    => true,
                        'reserved_for_ac_unit_id' => $acUnitId,
                        'reserved_for_serial'    => $serialNumber,
                        'reserved_for_unit_label' => $unitLabel,
                        'source_item_id'          => null,
                        'warranty_start_date'     => $startDate,
                        'warranty_expiry_date'    => $expiryDate,
                        'last_updated'            => now(),
                    ]);

                $reservedRecords[] = DB::table('inventory_items')->where('item_id', $onHandPart->item_id)->first();
            }
        }

        // 2. Check if an essential brand-specific spare part (e.g., Fan Motor / Compressor Capacitor) is NOT on-hand,
        // OR if no On-Hand spare part was available at all -> Automatically reserve in Order Base spare parts!
        $hasBrandFanMotorOnHand = $brandMatchedOnHand->contains(function ($p) {
            $name = strtolower((string) $p->item_name);
            $cat = strtolower((string) ($p->sub_category ?? ''));
            return str_contains($name, 'motor') || str_contains($cat, 'motor');
        });

        if (empty($reservedRecords) || ! $hasBrandFanMotorOnHand || $preferredSource === 'order_base') {
            $existingOrderBase = $candidateParts->first(function ($part) use ($brand) {
                $isOrderOrOut = in_array($part->status, ['Order Base', 'Out of Stock'], true)
                    || (int) $part->quantity_on_hand <= 0;
                if (! $isOrderOrOut) {
                    return false;
                }
                $compat = strtolower((string) ($part->compatible_brands ?? ''));
                return $brand !== '' && str_contains($compat, strtolower($brand));
            });

            if ($existingOrderBase) {
                DB::table('inventory_items')
                    ->where('item_id', $existingOrderBase->item_id)
                    ->update([
                        'status'                  => 'Warranty Reserved',
                        'reservation_source'      => 'order_base',
                        'is_warranty_reserved'    => true,
                        'reserved_for_ac_unit_id' => $acUnitId,
                        'reserved_for_serial'    => $serialNumber,
                        'reserved_for_unit_label' => $unitLabel,
                        'source_item_id'          => null,
                        'warranty_start_date'     => $startDate,
                        'warranty_expiry_date'    => $expiryDate,
                        'last_updated'            => now(),
                    ]);

                $reservedRecords[] = DB::table('inventory_items')->where('item_id', $existingOrderBase->item_id)->first();
            } else {
                $fanMotorsFolder = DB::table('inventory_folders')
                    ->where('field_type', 'spare_parts')
                    ->where('name', 'like', '%Fan Motor%')
                    ->first();

                $orderBasePartName = empty($reservedRecords)
                    ? "{$brand} {$unit->ac_type} Warranty Service Kit (PCB & Capacitor)"
                    : "{$brand} {$unit->ac_type} Inverter Outdoor Fan Motor ({$unit->horsepower} HP)";

                $orderBaseId = DB::table('inventory_items')->insertGetId([
                    'item_name'               => $orderBasePartName,
                    'item_type'               => 'Spare Part',
                    'inventory_mode'          => 'spare_part',
                    'folder_id'               => $fanMotorsFolder?->id,
                    'sub_category'            => $fanMotorsFolder?->name ?? 'Fan Motors',
                    'compatible_brands'       => $brand ?: 'Universal',
                    'quantity_on_hand'        => 1,
                    'initial_stock'           => 1,
                    'reorder_level'           => 2,
                    'unit'                    => 'pcs',
                    'capital'                 => 1850.00,
                    'selling_price'           => 2750.00,
                    'profit'                  => 900.00,
                    'supplier_name'           => $unit->supplier ?: 'Authorized Brand Parts Distributor',
                    'status'                  => 'Warranty Reserved',
                    'reservation_source'      => 'order_base',
                    'is_warranty_reserved'    => true,
                    'reserved_for_ac_unit_id' => $acUnitId,
                    'reserved_for_serial'    => $serialNumber,
                    'reserved_for_unit_label' => $unitLabel,
                    'source_item_id'          => null,
                    'warranty_start_date'     => $startDate,
                    'warranty_expiry_date'    => $expiryDate,
                    'created_at'              => now(),
                    'last_updated'            => now(),
                ], 'item_id');

                $reservedRecords[] = DB::table('inventory_items')->where('item_id', $orderBaseId)->first();
            }
        }

        return $reservedRecords;
    }

    /**
     * Release reserved spare parts when an AC unit's warranty ends/expires:
     * - On-Hand reserved spare parts become Available / On Hand again (restoring stock).
     * - Order Base reserved spare parts revert to 'Order Base' (not reserved anymore).
     */
    public function releaseSparePartsForAcUnit(int $acUnitId, ?string $serialNumber = null): array
    {
        $this->ensureTablesExist();

        $query = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where(function ($q) use ($acUnitId, $serialNumber) {
                $q->where('reserved_for_ac_unit_id', $acUnitId);
                if (! empty($serialNumber)) {
                    $q->orWhere('reserved_for_serial', $serialNumber);
                }
            })
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            });

        $reservedItems = $query->get();
        $releasedSummary = [];

        foreach ($reservedItems as $item) {
            $sourceType = $item->reservation_source ?: 'on_hand';

            if ($sourceType === 'order_base') {
                // Order Base reserve spare part status becomes 'Order Base' (not reserved anymore)
                DB::table('inventory_items')
                    ->where('item_id', $item->item_id)
                    ->update([
                        'status'                  => 'Order Base',
                        'is_warranty_reserved'    => false,
                        'reservation_source'      => null,
                        'reserved_for_ac_unit_id' => null,
                        'reserved_for_serial'    => null,
                        'reserved_for_unit_label' => null,
                        'warranty_start_date'     => null,
                        'warranty_expiry_date'    => null,
                        'last_updated'            => now(),
                    ]);

                $releasedSummary[] = [
                    'item_id'    => $item->item_id,
                    'item_name'  => $item->item_name,
                    'source'     => 'order_base',
                    'new_status' => 'Order Base (Not Reserved)',
                ];
            } else {
                // On-Hand reserve spare part becomes Available / On Hand again
                $restoredToSource = false;
                if (! empty($item->source_item_id)) {
                    $sourceRow = DB::table('inventory_items')
                        ->where('item_id', $item->source_item_id)
                        ->first();

                    if ($sourceRow) {
                        $restoredQty = (int) $sourceRow->quantity_on_hand + max(1, (int) $item->quantity_on_hand);
                        $reorder = (int) $sourceRow->reorder_level;
                        $restoredStatus = $restoredQty <= $reorder ? 'Low Stock' : 'Available / On Hand';

                        DB::table('inventory_items')
                            ->where('item_id', $sourceRow->item_id)
                            ->update([
                                'quantity_on_hand' => $restoredQty,
                                'status'           => $restoredStatus,
                                'last_updated'     => now(),
                            ]);

                        DB::table('inventory_items')->where('item_id', $item->item_id)->delete();
                        $restoredToSource = true;

                        $releasedSummary[] = [
                            'item_id'    => $sourceRow->item_id,
                            'item_name'  => $sourceRow->item_name,
                            'source'     => 'on_hand',
                            'new_status' => 'Available / On Hand',
                        ];
                    }
                }

                if (! $restoredToSource) {
                    DB::table('inventory_items')
                        ->where('item_id', $item->item_id)
                        ->update([
                            'status'                  => 'Available / On Hand',
                            'is_warranty_reserved'    => false,
                            'reservation_source'      => null,
                            'reserved_for_ac_unit_id' => null,
                            'reserved_for_serial'    => null,
                            'reserved_for_unit_label' => null,
                            'source_item_id'          => null,
                            'warranty_start_date'     => null,
                            'warranty_expiry_date'    => null,
                            'last_updated'            => now(),
                        ]);

                    $releasedSummary[] = [
                        'item_id'    => $item->item_id,
                        'item_name'  => $item->item_name,
                        'source'     => 'on_hand',
                        'new_status' => 'Available / On Hand',
                    ];
                }
            }
        }

        return $releasedSummary;
    }

    /**
     * Synchronize all sold AC units' warranty statuses and automatically release
     * reserved spare parts for any AC unit whose warranty has ended.
     */
    public function syncExpiredAcWarrantiesAndReleaseParts(): array
    {
        $this->ensureTablesExist();

        if (! Schema::hasTable('ac_units_inventory')) {
            return [
                'active_warranties_count'  => 0,
                'expired_warranties_count' => 0,
                'reserved_parts_count'     => 0,
                'units'                    => [],
            ];
        }

        // Normalize any 'Installed' AC units to 'Sold' so they appear in Sold Units & Warranty Tracking
        DB::table('ac_units_inventory')
            ->where('status', 'Installed')
            ->update(['status' => 'Sold', 'updated_at' => now()]);

        $soldUnits = DB::table('ac_units_inventory')
            ->where('status', 'Sold')
            ->get();

        $salesByUnitId = Schema::hasTable('inventory_sales')
            ? DB::table('inventory_sales')->where('sale_type', 'ac_unit')->get()->keyBy('ac_unit_id')
            : collect();

        $warrantyService = app(WarrantyTierService::class);
        $ordersByUnitId = Schema::hasTable('ac_unit_orders')
            ? DB::table('ac_unit_orders')->orderBy('order_id')->get()->keyBy('ac_unit_id')
            : collect();

        foreach ($soldUnits as $unit) {
            $sale = $salesByUnitId->get($unit->ac_unit_id);
            $order = $ordersByUnitId->get($unit->ac_unit_id);

            $snapshotRaw = ($sale && property_exists($sale, 'warranty_tiers_snapshot') && $sale->warranty_tiers_snapshot !== null)
                ? $sale->warranty_tiers_snapshot
                : (($order && property_exists($order, 'warranty_tiers_snapshot') && $order->warranty_tiers_snapshot !== null)
                    ? $order->warranty_tiers_snapshot
                    : ($unit->warranty_tiers ?? null));
            $legacyMonths = $snapshotRaw === null ? (int) ($unit->warranty_period ?? 0) : null;
            $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);

            if (empty($resolvedTiers) || (in_array((string) ($unit->warranty_status ?? ''), ['Not Applicable', 'None'], true) && empty($resolvedTiers))) {
                if ($unit->warranty_start_date !== null || $unit->warranty_expiry_date !== null || ! in_array((string) ($unit->warranty_status ?? ''), ['Not Applicable', 'None'], true)) {
                    DB::table('ac_units_inventory')
                        ->where('ac_unit_id', $unit->ac_unit_id)
                        ->update([
                            'warranty_period'      => 0,
                            'warranty_start_date'  => null,
                            'warranty_expiry_date' => null,
                            'warranty_status'      => 'Not Applicable',
                            'sold_at'              => $unit->sold_at ?: ($sale?->sold_at ?? $unit->updated_at ?? now()),
                        ]);
                }
                $this->releaseSparePartsForAcUnit((int) $unit->ac_unit_id, (string) $unit->serial_number);
                continue;
            }

            $warrantyMonths = max(1, $warrantyService->computeMaxDurationMonths($resolvedTiers) ?: (int) ($unit->warranty_period ?: 12));

            $startDateStr = $unit->warranty_start_date
                ?: ($sale?->warranty_start_date ?? null)
                ?: ($unit->purchase_date ?: ($sale?->sold_at ? Carbon::parse($sale->sold_at)->toDateString() : now()->toDateString()));

            $startDate = Carbon::parse($startDateStr)->startOfDay();
            $expiryDate = $unit->warranty_expiry_date
                ? Carbon::parse($unit->warranty_expiry_date)->startOfDay()
                : (clone $startDate)->addMonths($warrantyMonths)->startOfDay();

            $daysLeft = (int) now()->startOfDay()->diffInDays($expiryDate, false);
            $computedStatus = $daysLeft < 0
                ? 'Expired'
                : ($daysLeft <= 30 ? 'Expiring Soon' : 'Active');

            $customerName = $unit->customer_name ?: ($sale?->customer_name ?? 'Walk-in Customer');
            $customerContact = $unit->customer_contact ?: ($sale?->customer_contact ?? null);

            if ($unit->warranty_start_date !== $startDate->toDateString()
                || $unit->warranty_expiry_date !== $expiryDate->toDateString()
                || $unit->warranty_status !== $computedStatus
                || empty($unit->customer_name)
            ) {
                DB::table('ac_units_inventory')
                    ->where('ac_unit_id', $unit->ac_unit_id)
                    ->update([
                        'warranty_start_date'  => $startDate->toDateString(),
                        'warranty_expiry_date' => $expiryDate->toDateString(),
                        'warranty_status'      => $computedStatus,
                        'customer_name'        => $customerName,
                        'customer_contact'     => $customerContact,
                        'sold_at'              => $unit->sold_at ?: ($sale?->sold_at ?? $unit->updated_at ?? now()),
                    ]);
            }

            if ($daysLeft < 0) {
                // Warranty ended -> release any reserved spare parts!
                $this->releaseSparePartsForAcUnit((int) $unit->ac_unit_id, (string) $unit->serial_number);
            } else {
                // Active warranty -> ensure spare parts are reserved
                $this->reserveSparePartsForAcUnitWarranty(
                    $unit,
                    $startDate->toDateString(),
                    $expiryDate->toDateString()
                );
            }
        }

        // Also check any orphaned reserved spare parts whose warranty_expiry_date has passed
        $expiredOrphanParts = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            })
            ->whereNotNull('warranty_expiry_date')
            ->where('warranty_expiry_date', '<', now()->toDateString())
            ->get();

        foreach ($expiredOrphanParts as $orphan) {
            if ($orphan->reserved_for_ac_unit_id) {
                $this->releaseSparePartsForAcUnit((int) $orphan->reserved_for_ac_unit_id, $orphan->reserved_for_serial);
            } else {
                $newStatus = $orphan->reservation_source === 'order_base' ? 'Order Base' : 'Available / On Hand';
                DB::table('inventory_items')
                    ->where('item_id', $orphan->item_id)
                    ->update([
                        'status'                  => $newStatus,
                        'is_warranty_reserved'    => false,
                        'reservation_source'      => null,
                        'reserved_for_ac_unit_id' => null,
                        'reserved_for_serial'    => null,
                        'reserved_for_unit_label' => null,
                        'warranty_start_date'     => null,
                        'warranty_expiry_date'    => null,
                        'last_updated'            => now(),
                    ]);
            }
        }

        $refreshedSoldUnits = DB::table('ac_units_inventory')
            ->where('status', 'Sold')
            ->orderByDesc('warranty_expiry_date')
            ->get();

        $allReservedParts = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            })
            ->get();

        $reservedByUnitId = $allReservedParts->groupBy('reserved_for_ac_unit_id');

        $formattedUnits = $refreshedSoldUnits->map(function ($u) use ($reservedByUnitId) {
            $start = $u->warranty_start_date ? Carbon::parse($u->warranty_start_date)->startOfDay() : Carbon::parse($u->purchase_date)->startOfDay();
            $expiry = $u->warranty_expiry_date ? Carbon::parse($u->warranty_expiry_date)->startOfDay() : (clone $start)->addMonths(max(1, (int) $u->warranty_period));
            $daysLeft = (int) now()->startOfDay()->diffInDays($expiry, false);
            $totalDays = max(1, (int) $start->diffInDays($expiry));
            $unitParts = collect($reservedByUnitId->get($u->ac_unit_id, []))->map(fn ($p) => [
                'item_id'            => (int) $p->item_id,
                'item_name'          => $p->item_name,
                'sub_category'       => $p->sub_category ?: 'Spare Part',
                'reservation_source' => $p->reservation_source ?: 'on_hand',
                'source_label'       => ($p->reservation_source === 'order_base') ? 'Order Base Reserve' : 'On-Hand Reserve',
                'status'             => $p->status,
                'quantity'           => (int) $p->quantity_on_hand,
            ])->values()->all();

            return [
                'ac_unit_id'                   => (int) $u->ac_unit_id,
                'brand'                        => $u->brand,
                'model'                        => $u->model,
                'serial_number'                => $u->serial_number,
                'ac_type'                      => $u->ac_type,
                'horsepower'                   => (float) $u->horsepower,
                'customer_name'                => $u->customer_name ?: 'Walk-in Customer',
                'customer_contact'             => $u->customer_contact,
                'warranty_period'              => (int) $u->warranty_period,
                'warranty_start_date'          => $start->toDateString(),
                'warranty_start_formatted'     => $start->format('M d, Y'),
                'warranty_expiry_date'         => $expiry->toDateString(),
                'warranty_expiry_formatted'    => $expiry->format('M d, Y'),
                'days_left'                    => $daysLeft,
                'total_days'                   => $totalDays,
                'warranty_status'              => $daysLeft < 0 ? 'Expired' : ($daysLeft <= 30 ? 'Expiring Soon' : 'Active'),
                'is_expired'                   => $daysLeft < 0,
                'reserved_parts'               => $unitParts,
            ];
        })->values();

        return [
            'active_warranties_count'  => $formattedUnits->where('is_expired', false)->count(),
            'expired_warranties_count' => $formattedUnits->where('is_expired', true)->count(),
            'reserved_parts_count'     => $allReservedParts->count(),
            'units'                    => $formattedUnits->all(),
        ];
    }

    /**
     * Company contact details shown when a serial number is not in records or for warranty support.
     */
    public function getCompanyWarrantyContactInfo(): array
    {
        return [
            'company_name'     => 'Cooling Tower Airconditioning Service Company',
            'mobile_number'    => '0917 877 7670',
            'telephone_number' => '062 310-2275',
            'facebook_page'    => 'Cooling Tower Airconditioning Service Company',
            'facebook_url'     => 'https://www.facebook.com/share/19w3XmbCza/',
            'email'            => 'support@coolingtoweraircon.ph',
            'office_address'   => 'Door 5, Apostol Bldg., Mayor Jaldon St., Canelar, Zamboanga City',
            'office_hours'     => 'Monday – Saturday, 8:00 AM – 6:00 PM',
        ];
    }

    /**
     * Build the customer's complete AC Unit Purchase History with unit details, warranty span,
     * and real-time Preventive Maintenance & Check-up automated reminder countdown.
     */
    public function getCustomerPurchaseHistory(User $user): array
    {
        $this->ensureTablesExist();
        $sync = $this->syncExpiredAcWarrantiesAndReleaseParts();
        $userId = (int) $user->user_id;

        // Ensure completed bookings have generated forecasts & company-supplied installation warranties
        $this->getCustomerForecasts($userId);

        $fullName = strtolower(trim(($user->given_name ?? '') . ' ' . ($user->last_name ?? '')));
        $fullWithMiddle = strtolower(trim(preg_replace(
            '/\s+/',
            ' ',
            ($user->given_name ?? '') . ' ' . ($user->middle_name ?? '') . ' ' . ($user->last_name ?? '')
        )));
        $nameCandidates = array_values(array_unique(array_filter([$fullName, $fullWithMiddle])));

        $salesByUnitId = collect();
        $soldUnitIds = [];

        if (Schema::hasTable('inventory_sales')) {
            $salesRows = DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->where(function ($q) use ($userId, $nameCandidates) {
                    $q->where('client_id', $userId);
                    if (! empty($nameCandidates)) {
                        $q->orWhereIn(DB::raw('LOWER(TRIM(customer_name))'), $nameCandidates);
                    }
                })
                ->orderByDesc('sold_at')
                ->get();

            foreach ($salesRows as $row) {
                if ($row->ac_unit_id) {
                    $uid = (int) $row->ac_unit_id;
                    $soldUnitIds[] = $uid;
                    if (! $salesByUnitId->has($uid)) {
                        $salesByUnitId->put($uid, $row);
                    }
                }
            }
        }

        $ordersByUnitId = collect();
        if (Schema::hasTable('ac_unit_orders')) {
            $orderRows = DB::table('ac_unit_orders')
                ->where('client_id', $userId)
                ->where('order_status', '!=', 'Cancelled')
                ->orderByDesc('order_id')
                ->get();

            foreach ($orderRows as $ord) {
                if ($ord->ac_unit_id) {
                    $uid = (int) $ord->ac_unit_id;
                    $soldUnitIds[] = $uid;
                    if (! $ordersByUnitId->has($uid)) {
                        $ordersByUnitId->put($uid, $ord);
                    }
                }
            }
        }

        if (Schema::hasTable('ac_units_inventory') && ! empty($nameCandidates)) {
            $directUnitIds = DB::table('ac_units_inventory')
                ->whereIn(DB::raw('LOWER(TRIM(customer_name))'), $nameCandidates)
                ->pluck('ac_unit_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $soldUnitIds = array_merge($soldUnitIds, $directUnitIds);
        }

        $soldUnitIds = array_values(array_unique(array_filter($soldUnitIds)));

        if (empty($soldUnitIds) || ! Schema::hasTable('ac_units_inventory')) {
            return [];
        }

        $unitRows = DB::table('ac_units_inventory')
            ->whereIn('ac_unit_id', $soldUnitIds)
            ->orderByDesc('sold_at')
            ->orderByDesc('ac_unit_id')
            ->get();

        $allReservedParts = Schema::hasTable('inventory_items')
            ? DB::table('inventory_items')
                ->where('item_type', 'Spare Part')
                ->whereIn('reserved_for_ac_unit_id', $soldUnitIds)
                ->where(function ($q) {
                    $q->where('is_warranty_reserved', 1)
                        ->orWhere('status', 'Warranty Reserved');
                })
                ->get()
                ->groupBy('reserved_for_ac_unit_id')
            : collect();

        $cleaningService = Service::where('service_name', 'like', '%Cleaning%')->first();
        $recommendedServiceId = $cleaningService?->service_id ?? 3;

        // Latest completed maintenance/cleaning/check-up booking for this customer
        $latestMaintenanceBooking = Booking::with('service')
            ->where('client_id', $userId)
            ->where('booking_status', 'Completed')
            ->orderByDesc('scheduled_date')
            ->first();

        $hasActiveMaintenanceBooking = Booking::where('client_id', $userId)
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress'])
            ->exists();

        $today = now()->startOfDay();

        $receiptService = app(\App\Services\ReceiptService::class);
        $orderIdsForReceipts = $ordersByUnitId->pluck('order_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $bookingIdsForReceipts = $salesByUnitId->pluck('booking_id')
            ->concat($ordersByUnitId->pluck('installation_booking_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $acOrderReceiptsMap = ! empty($orderIdsForReceipts)
            ? $receiptService->getFormattedReceiptsBySource(\App\Models\Receipt::SOURCE_AC_UNIT_ORDER, $orderIdsForReceipts, 'customer')
            : [];
        $bookingReceiptsMap = ! empty($bookingIdsForReceipts)
            ? $receiptService->getFormattedReceiptsBySource(\App\Models\Receipt::SOURCE_BOOKING, $bookingIdsForReceipts, 'customer')
            : [];

        $installBookingIds = $ordersByUnitId->pluck('installation_booking_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $installBookingsById = ! empty($installBookingIds)
            ? Booking::whereIn('booking_id', $installBookingIds)->get()->keyBy('booking_id')
            : collect();

        $warrantyService = app(WarrantyTierService::class);

        return $unitRows->map(function ($u) use (
            $salesByUnitId,
            $ordersByUnitId,
            $installBookingsById,
            $allReservedParts,
            $latestMaintenanceBooking,
            $hasActiveMaintenanceBooking,
            $recommendedServiceId,
            $user,
            $today,
            $acOrderReceiptsMap,
            $bookingReceiptsMap,
            $warrantyService
        ) {
            $uid = (int) $u->ac_unit_id;
            $sale = $salesByUnitId->get($uid);
            $order = $ordersByUnitId->get($uid);
            $installBooking = ($order && ! empty($order->installation_booking_id))
                ? $installBookingsById->get((int) $order->installation_booking_id)
                : null;

            $installAnchorDate = null;
            if ($installBooking && $installBooking->booking_status === 'Completed') {
                $installAnchorDate = $installBooking->updated_at
                    ? Carbon::parse($installBooking->updated_at)->toDateString()
                    : ($installBooking->scheduled_date ? Carbon::parse($installBooking->scheduled_date)->toDateString() : null);
            }

            $purchaseDateStr = $u->warranty_start_date
                ?: ($sale?->warranty_start_date ?? null)
                ?: $installAnchorDate
                ?: ($sale?->sold_at ? Carbon::parse($sale->sold_at)->toDateString() : null)
                ?: ($order?->confirmed_at ? Carbon::parse($order->confirmed_at)->toDateString() : null)
                ?: ($order?->created_at ? Carbon::parse($order->created_at)->toDateString() : null)
                ?: ($u->sold_at ? Carbon::parse($u->sold_at)->toDateString() : null)
                ?: ($u->purchase_date ?: now()->toDateString());

            $startDate = Carbon::parse($purchaseDateStr)->startOfDay();

            // Resolve warranty tiers with snapshot priority so later inventory edits never overwrite customer records
            $snapshotRaw = null;
            if ($sale && property_exists($sale, 'warranty_tiers_snapshot') && $sale->warranty_tiers_snapshot !== null) {
                $snapshotRaw = $sale->warranty_tiers_snapshot;
            } elseif ($order && property_exists($order, 'warranty_tiers_snapshot') && $order->warranty_tiers_snapshot !== null) {
                $snapshotRaw = $order->warranty_tiers_snapshot;
            } elseif (property_exists($u, 'warranty_tiers') && $u->warranty_tiers !== null) {
                $snapshotRaw = $u->warranty_tiers;
            }

            $legacyMonths = $snapshotRaw === null
                ? (int) ($sale?->warranty_period ?? $u->warranty_period ?? 0)
                : null;
            $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);
            $evaluatedTiers = $warrantyService->evaluateTiers($resolvedTiers, $startDate->toDateString(), $today);
            $hasWarranty = $evaluatedTiers['has_warranty'];

            if ($hasWarranty && ! empty($evaluatedTiers['overall_expiry_date'])) {
                $expiryDate = Carbon::parse($evaluatedTiers['overall_expiry_date'])->startOfDay();
                $warrantyMonthsSpan = max(1, $warrantyService->computeMaxDurationMonths($resolvedTiers));
                $daysLeft = (int) $today->diffInDays($expiryDate, false);
                $totalDays = max(1, (int) $startDate->diffInDays($expiryDate));
                $progressPercent = $daysLeft < 0
                    ? 0
                    : max(0, min(100, (int) round(($daysLeft / $totalDays) * 100)));
                $isExpired = $evaluatedTiers['overall_status'] === 'Expired';
                $warrantyStatus = $evaluatedTiers['overall_status'];
                $warrantyExpiryTimestamp = (clone $expiryDate)->endOfDay();
                $remainingYmdLabel = $evaluatedTiers['overall_remaining_ymd_label']
                    ?? $warrantyService->formatRemainingLabel($today, $expiryDate, $daysLeft);
            } else {
                $expiryDate = null;
                $warrantyMonthsSpan = 0;
                $daysLeft = null;
                $totalDays = 0;
                $progressPercent = 0;
                $isExpired = false;
                $warrantyStatus = 'Not Applicable';
                $warrantyExpiryTimestamp = null;
                $remainingYmdLabel = null;
            }

            // 3-Month (90-Day) Preventive Maintenance & Check-up Reminder Calculation
            $baseMaintenanceDate = (clone $startDate);
            if ($latestMaintenanceBooking && $latestMaintenanceBooking->scheduled_date) {
                $bookingDate = Carbon::parse($latestMaintenanceBooking->scheduled_date)->startOfDay();
                if ($bookingDate->greaterThan($baseMaintenanceDate)) {
                    $baseMaintenanceDate = $bookingDate;
                }
            }

            $cycleDays = 90; // Standard 3-month cycle
            $cycleStart = (clone $baseMaintenanceDate);
            $reminderDate = (clone $cycleStart)->addDays($cycleDays);

            // Roll forward in 90-day cycles if the 7-day active reminder window has already passed
            $guard = 0;
            while ((int) $today->diffInDays($reminderDate, false) < -7 && $guard < 24) {
                $cycleStart = (clone $reminderDate);
                $reminderDate = (clone $cycleStart)->addDays($cycleDays);
                $guard++;
            }

            $maintenanceDaysLeft = (int) $today->diffInDays($reminderDate, false);
            $maintenanceElapsed = max(0, min($cycleDays, (int) $cycleStart->diffInDays($today, false)));
            $maintenanceProgress = max(0, min(100, (int) round((($cycleDays - $maintenanceElapsed) / $cycleDays) * 100)));

            if ($hasActiveMaintenanceBooking) {
                $maintenanceStatus = 'Scheduled';
            } elseif ($maintenanceDaysLeft <= 0 && $maintenanceDaysLeft >= -7) {
                $maintenanceStatus = 'Reminder Active';
            } elseif ($maintenanceDaysLeft <= 7) {
                $maintenanceStatus = 'Due Soon';
            } else {
                $maintenanceStatus = 'On Track';
            }

            // Target timestamp for real-time countdown (8:00 AM on automated reminder date, or end of day if today)
            $reminderTimestamp = (clone $reminderDate)->setTime(8, 0, 0);
            if ($reminderTimestamp->lessThanOrEqualTo(now()) && $maintenanceDaysLeft >= 0) {
                $reminderTimestamp = (clone $reminderDate)->endOfDay();
            }

            $unitPrice = (float) ($sale?->unit_price
                ?? $order?->unit_price
                ?? $u->selling_price
                ?? $u->purchase_price
                ?? 0);

            $paymentMethod = $sale?->payment_method
                ?? $order?->payment_method
                ?? 'GCash';

            $purchaseStatus = $sale
                ? 'Purchased'
                : ($order?->order_status ?? ($u->status === 'Sold' ? 'Purchased' : $u->status));

            $unitSource = ($u->status === 'Order Base' || ($order && str_contains((string) ($order->notes ?? ''), 'Order-Base')))
                ? 'Order-Based'
                : 'On-Hand';

            $unitParts = collect($allReservedParts->get($uid, []))->map(fn ($p) => [
                'item_id'            => (int) $p->item_id,
                'item_name'          => $p->item_name,
                'sub_category'       => $p->sub_category ?: 'Spare Part',
                'reservation_source' => $p->reservation_source ?: 'on_hand',
                'source_label'       => ($p->reservation_source === 'order_base') ? 'Order Base Reserve' : 'On-Hand Reserve',
                'status'             => $p->status,
                'quantity'           => (int) $p->quantity_on_hand,
            ])->values()->all();

            $unitReceipts = collect();
            if ($order && ! empty($order->order_id)) {
                $unitReceipts = $unitReceipts->concat($acOrderReceiptsMap[(int) $order->order_id] ?? []);
            }
            if ($order && ! empty($order->installation_booking_id)) {
                $unitReceipts = $unitReceipts->concat($bookingReceiptsMap[(int) $order->installation_booking_id] ?? []);
            }
            if ($sale && ! empty($sale->booking_id)) {
                $unitReceipts = $unitReceipts->concat($bookingReceiptsMap[(int) $sale->booking_id] ?? []);
            }
            $dedupedUnitReceipts = $unitReceipts->unique('receipt_id')->sortBy('receipt_id')->values()->all();

            return [
                'ac_unit_id'                            => $uid,
                'sale_id'                               => $sale ? (int) $sale->sale_id : null,
                'order_id'                              => $order ? (int) $order->order_id : null,
                'unit_source'                           => $unitSource,
                'receipts'                              => $dedupedUnitReceipts,
                'brand'                                 => $u->brand,
                'model'                                 => $u->model,
                'serial_number'                         => $u->serial_number,
                'ac_type'                               => $u->ac_type ?: 'Split Type',
                'horsepower'                            => (float) $u->horsepower,
                'motor_type'                            => $u->motor_type ?? ($sale?->motor_type ?? 'Inverter'),
                'refrigerant_type'                      => $u->refrigerant_type ?? 'R32',
                'unit_price'                            => $unitPrice,
                'payment_method'                        => $paymentMethod,
                'purchase_status'                       => $purchaseStatus,
                'customer_name'                         => $u->customer_name ?: ($sale?->customer_name ?? $user->name),
                'purchase_date'                         => $startDate->toDateString(),
                'purchase_date_formatted'               => $startDate->format('M d, Y'),
                // Multi-Tier Warranty Breakdown (Applicable Tiers Only)
                'has_warranty'                          => $hasWarranty,
                'warranty_tiers'                        => $evaluatedTiers['tiers'],
                'warranty_overall_status'               => $hasWarranty ? $evaluatedTiers['overall_status'] : 'Not Applicable',
                'remaining_ymd_label'                   => $remainingYmdLabel,
                // Legacy Warranty Span fields (kept synced for backward compatibility)
                'warranty_period'                       => $warrantyMonthsSpan,
                'warranty_period_months'                => $warrantyMonthsSpan,
                'warranty_duration_label'               => $hasWarranty
                    ? ($warrantyMonthsSpan . ' ' . ($warrantyMonthsSpan === 1 ? 'Month' : 'Months'))
                    : 'No Warranty / N/A',
                'warranty_span_label'                   => ($hasWarranty && $expiryDate)
                    ? ($startDate->format('M d, Y') . ' – ' . $expiryDate->format('M d, Y'))
                    : 'No Warranty / N/A',
                'warranty_start_date'                   => $hasWarranty ? $startDate->toDateString() : null,
                'warranty_start_formatted'              => $hasWarranty ? $startDate->format('M d, Y') : null,
                'warranty_expiry_date'                  => $hasWarranty ? $expiryDate?->toDateString() : null,
                'warranty_expiry_formatted'             => $hasWarranty ? $expiryDate?->format('M d, Y') : null,
                'warranty_expiry_iso'                   => $warrantyExpiryTimestamp?->toIso8601String(),
                'days_left'                             => $daysLeft,
                'total_days'                            => $totalDays,
                'progress_percent'                      => $progressPercent,
                'warranty_status'                       => $warrantyStatus,
                'is_expired'                            => $isExpired,
                'reserved_parts'                        => $unitParts,
                // Preventive Maintenance & Check-up Automated Reminder Countdown
                'maintenance_service_name'              => 'Preventive Maintenance & Check-up',
                'recommended_service_id'                => $recommendedServiceId,
                'maintenance_cycle_days'                => $cycleDays,
                'maintenance_cycle_label'               => 'Every 3 Months (90 Days)',
                'last_maintenance_date'                 => $cycleStart->toDateString(),
                'last_maintenance_formatted'            => $cycleStart->format('M d, Y'),
                'automated_reminder_date'               => $reminderDate->toDateString(),
                'automated_reminder_formatted'          => $reminderDate->format('M d, Y'),
                'automated_reminder_datetime_formatted' => $reminderTimestamp->format('M d, Y • h:i A'),
                'automated_reminder_iso'                => $reminderTimestamp->toIso8601String(),
                'maintenance_days_left'                 => $maintenanceDaysLeft,
                'maintenance_progress_percent'          => $maintenanceProgress,
                'maintenance_status'                    => $maintenanceStatus,
            ];
        })->values()->all();
    }

    /**
     * Track an AC unit warranty by Serial Number for the Customer Warranty Tracking portal.
     */
    public function trackWarrantyBySerialNumber(string $serialNumber): array
    {
        $this->ensureTablesExist();
        $this->syncExpiredAcWarrantiesAndReleaseParts();

        $cleanSerial = trim($serialNumber);
        $contactInfo = $this->getCompanyWarrantyContactInfo();

        if ($cleanSerial === '') {
            return [
                'found'         => false,
                'serial_number' => '',
                'message'       => 'Please enter a valid AC unit serial number.',
                'contact_info'  => $contactInfo,
            ];
        }

        $unit = DB::table('ac_units_inventory')
            ->whereRaw('LOWER(TRIM(serial_number)) = ?', [strtolower($cleanSerial)])
            ->first();

        if (! $unit) {
            return [
                'found'         => false,
                'serial_number' => $cleanSerial,
                'message'       => "Serial Number \"{$cleanSerial}\" was not found in our AC unit inventory records.",
                'contact_info'  => $contactInfo,
            ];
        }

        $sale = Schema::hasTable('inventory_sales')
            ? DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->where(function ($q) use ($unit, $cleanSerial) {
                    $q->where('ac_unit_id', $unit->ac_unit_id)
                        ->orWhereRaw('LOWER(TRIM(serial_number)) = ?', [strtolower($cleanSerial)]);
                })
                ->first()
            : null;

        $warrantyMonths = max(1, (int) ($unit->warranty_period ?: 12));
        $startStr = $unit->warranty_start_date
            ?: ($sale?->warranty_start_date ?? null)
            ?: ($unit->purchase_date ?: now()->toDateString());

        $startDate = Carbon::parse($startStr)->startOfDay();
        $expiryDate = $unit->warranty_expiry_date
            ? Carbon::parse($unit->warranty_expiry_date)->startOfDay()
            : (clone $startDate)->addMonths($warrantyMonths)->startOfDay();

        $today = now()->startOfDay();
        $daysLeft = (int) $today->diffInDays($expiryDate, false);
        $totalDays = max(1, (int) $startDate->diffInDays($expiryDate));
        $daysElapsed = max(0, min($totalDays, (int) $startDate->diffInDays($today, false)));
        $progressPercent = $daysLeft < 0
            ? 0
            : max(0, min(100, (int) round(($daysLeft / $totalDays) * 100)));

        $isExpired = $daysLeft < 0;
        $warrantyStatus = $isExpired
            ? 'Expired'
            : ($daysLeft <= 30 ? 'Expiring Soon' : 'Active');

        // Format human-readable time left or time since ended
        if ($isExpired) {
            $endedDaysAgo = abs($daysLeft);
            $timeLeftLabel = "Warranty Ended ({$endedDaysAgo} " . ($endedDaysAgo === 1 ? 'day' : 'days') . " ago)";
        } else {
            $monthsRemaining = intdiv($daysLeft, 30);
            $remDays = $daysLeft % 30;
            if ($monthsRemaining > 0) {
                $timeLeftLabel = "{$monthsRemaining} " . ($monthsRemaining === 1 ? 'month' : 'months')
                    . ($remDays > 0 ? ", {$remDays} " . ($remDays === 1 ? 'day' : 'days') : '')
                    . " left ({$daysLeft} days)";
            } else {
                $timeLeftLabel = "{$daysLeft} " . ($daysLeft === 1 ? 'day' : 'days') . " left";
            }
        }

        // If expired, make sure reserved spare parts are released
        $releasedParts = [];
        if ($isExpired) {
            $releasedParts = $this->releaseSparePartsForAcUnit((int) $unit->ac_unit_id, (string) $unit->serial_number);
        }

        $reservedParts = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where('reserved_for_ac_unit_id', $unit->ac_unit_id)
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            })
            ->get()
            ->map(fn ($p) => [
                'item_id'            => (int) $p->item_id,
                'item_name'          => $p->item_name,
                'sub_category'       => $p->sub_category ?: 'Spare Part',
                'reservation_source' => $p->reservation_source ?: 'on_hand',
                'source_label'       => ($p->reservation_source === 'order_base')
                    ? 'Reserved in Order Base Spare Parts'
                    : 'Reserved from On-Hand Spare Parts',
                'status'             => $p->status,
                'quantity'           => (int) $p->quantity_on_hand,
            ])
            ->values()
            ->all();

        return [
            'found'         => true,
            'serial_number' => $unit->serial_number,
            'unit'          => [
                'ac_unit_id'                => (int) $unit->ac_unit_id,
                'brand'                     => $unit->brand,
                'model'                     => $unit->model,
                'serial_number'             => $unit->serial_number,
                'ac_type'                   => $unit->ac_type,
                'horsepower'                => (float) $unit->horsepower,
                'refrigerant_type'          => $unit->refrigerant_type ?: 'R32',
                'inventory_status'          => $unit->status,
                'customer_name'             => $unit->customer_name ?: ($sale?->customer_name ?? 'Valued Customer'),
                'customer_contact'          => $unit->customer_contact ?: ($sale?->customer_contact ?? null),
                'warranty_period_months'    => $warrantyMonths,
                'warranty_start_date'       => $startDate->toDateString(),
                'warranty_start_formatted'  => $startDate->format('F d, Y'),
                'warranty_expiry_date'      => $expiryDate->toDateString(),
                'warranty_expiry_formatted' => $expiryDate->format('F d, Y'),
                'days_left'                 => $daysLeft,
                'total_days'                => $totalDays,
                'days_elapsed'              => $daysElapsed,
                'progress_percent'          => $progressPercent,
                'time_left_label'           => $timeLeftLabel,
                'warranty_status'           => $warrantyStatus,
                'is_expired'                => $isExpired,
                'reserved_parts'            => $reservedParts,
                'released_parts'            => $releasedParts,
            ],
            'contact_info'  => $contactInfo,
        ];
    }

    /**
     * Evaluate all customer forecasts & technician certifications and dispatch automated reminders.
     */
    public function evaluateAndDispatchReminders(): array
    {
        $this->ensureTablesExist();

        $startedAt = now();
        // Sync completed bookings & technician certifications before evaluating
        $this->getManagerForecastAnalytics();

        $customerRemindersSent = 0;
        $techRemindersSent = 0;

        // 1. Evaluate Completed-Booking Maintenance Forecasts (loop + notify immediately when countdown ends)
        $dueForecasts = ServiceForecast::with('customer')
            ->whereNotIn('urgency_level', ['Dismissed'])
            ->get();

        foreach ($dueForecasts as $forecast) {
            $this->syncAndRolloverForecast($forecast, true);
        }

        if (Schema::hasTable('notifications')) {
            $customerRemindersSent = (int) DB::table('notifications')
                ->where('type', ForecastReminderNotification::class)
                ->where('data', 'like', '%customer_maintenance%')
                ->where('created_at', '>=', $startedAt)
                ->count();
        }

        // 2. Evaluate Technician Certifications expiring within 1 week (7 days)
        $certs = TechnicianCertification::with('technician')->get();
        foreach ($certs as $cert) {
            $expiry = Carbon::parse($cert->expiry_date)->startOfDay();
            $daysLeft = (int) now()->startOfDay()->diffInDays($expiry, false);

            if ($daysLeft <= 7 && $cert->status !== 'Renewal Submitted') {
                $status = $daysLeft < 0 ? 'Expired' : ($daysLeft <= 3 ? 'Critical' : 'Expiring Soon');
                $cert->update([
                    'status'           => $status,
                    'last_reminded_at' => now(),
                ]);

                if ($cert->technician) {
                    $title = $daysLeft < 0
                        ? "EXPIRED Certification: {$cert->certification_name}"
                        : "1-Week Certification Expiry Reminder: {$cert->certification_name} ({$daysLeft} days left)";

                    $msg = $this->buildCertificationNotice($cert->certification_name, $cert->issuing_body, $daysLeft, $status);

                    try {
                        if (Schema::hasTable('notifications')) {
                            $cert->technician->notify(new ForecastReminderNotification(
                                'tech_certification',
                                $title,
                                $msg,
                                ['certification_id' => $cert->certification_id]
                            ));
                        }
                    } catch (\Throwable $e) {
                        // Continue gracefully
                    }

                    $techRemindersSent++;
                }
            }
        }

        return [
            'customer_reminders_sent'   => $customerRemindersSent,
            'technician_reminders_sent' => $techRemindersSent,
            'evaluated_at'              => now()->format('M d, Y h:i A'),
        ];
    }
}
