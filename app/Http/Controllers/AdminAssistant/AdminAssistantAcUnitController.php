<?php

namespace App\Http\Controllers\AdminAssistant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AdminAssistantAcUnitController extends AdminAssistantBaseController
{
    public function acUnitsIndex(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        $forecasting = app(\App\Services\ForecastingService::class);
        $forecasting->syncExpiredAcWarrantiesAndReleaseParts();
        $warrantyService = app(\App\Services\WarrantyTierService::class);

        $units = DB::table('ac_units_inventory')->orderBy('brand')->orderBy('model')->get();

        $salesByUnitId = collect();
        $soldRecords = collect();
        if (Schema::hasTable('inventory_sales')) {
            $soldRecords = DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->orderByDesc('sold_at')
                ->orderByDesc('sale_id')
                ->get();
            $salesByUnitId = $soldRecords->keyBy('ac_unit_id');
        }

        $reservedPartsByUnitId = DB::table('inventory_items')
            ->where('item_type', 'Spare Part')
            ->where(function ($q) {
                $q->where('is_warranty_reserved', 1)
                    ->orWhere('status', 'Warranty Reserved');
            })
            ->get()
            ->groupBy('reserved_for_ac_unit_id');

        return response()->json([
            'data' => $units->map(function ($unit) use ($salesByUnitId, $reservedPartsByUnitId, $warrantyService) {
                $sale = $salesByUnitId->get($unit->ac_unit_id);
                $reservedParts = collect($reservedPartsByUnitId->get($unit->ac_unit_id, []))->map(fn ($p) => [
                    'item_id'            => (int) $p->item_id,
                    'item_name'          => $p->item_name,
                    'sub_category'       => $p->sub_category ?: 'Spare Part',
                    'reservation_source' => $p->reservation_source ?: 'on_hand',
                    'source_label'       => ($p->reservation_source === 'order_base') ? 'Order Base Reserve' : 'On-Hand Reserve',
                    'status'             => $p->status,
                    'quantity'           => (int) $p->quantity_on_hand,
                ])->values()->all();

                $configuredTiers = $warrantyService->resolveStoredTiers(
                    $unit->warranty_tiers ?? null,
                    (int) ($unit->warranty_period ?? 0)
                );
                $activeTiersSource = ($sale && property_exists($sale, 'warranty_tiers_snapshot') && $sale->warranty_tiers_snapshot !== null)
                    ? $warrantyService->resolveStoredTiers($sale->warranty_tiers_snapshot, null)
                    : $configuredTiers;

                $wStart = $unit->warranty_start_date ?? ($sale?->warranty_start_date ?? ($sale?->sold_at ? \Carbon\Carbon::parse($sale->sold_at)->toDateString() : null));
                $evaluated = $warrantyService->evaluateTiers($activeTiersSource, $wStart);

                $wExpiry = $evaluated['overall_expiry_date'] ?? ($unit->warranty_expiry_date ?? ($sale?->warranty_expiry_date ?? null));
                $wDaysLeft = $evaluated['overall_days_left']
                    ?? ($wExpiry ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($wExpiry)->startOfDay(), false) : null);
                $wStatus = ! $evaluated['has_warranty']
                    ? 'None'
                    : ($wStart !== null
                        ? $evaluated['overall_status']
                        : ($unit->warranty_status ?? 'Not Activated'));

                return [
                    'ac_unit_id'               => (int) $unit->ac_unit_id,
                    'brand'                    => $unit->brand,
                    'model'                    => $unit->model,
                    'serial_number'            => $unit->serial_number,
                    'horsepower'               => (float) $unit->horsepower,
                    'ac_type'                  => $unit->ac_type,
                    'motor_type'               => in_array($unit->motor_type ?? '', self::AC_MOTOR_TYPES, true) ? $unit->motor_type : 'Inverter',
                    'refrigerant_type'         => $unit->refrigerant_type,
                    'supplier'                 => $unit->supplier,
                    'purchase_price'           => (float) $unit->purchase_price,
                    'selling_price'            => $unit->selling_price !== null ? (float) $unit->selling_price : null,
                    'purchase_date'            => $unit->purchase_date,
                    'warranty_period'          => (int) $unit->warranty_period,
                    'warranty_tiers'           => $configuredTiers,
                    'warranty_tiers_evaluated' => $evaluated['tiers'],
                    'has_warranty'             => $evaluated['has_warranty'],
                    'warranty_overall_status'  => $evaluated['overall_status'],
                    'warranty_start_date'      => $wStart,
                    'warranty_expiry_date'     => $wExpiry,
                    'warranty_days_left'       => $wDaysLeft,
                    'warranty_status'          => $wStatus,
                    'reserved_spare_parts' => $reservedParts,
                    'status'               => $unit->status,
                    'expected_arrival'     => $unit->expected_arrival ?? null,
                    'image_path'           => $unit->image_path ?? null,
                    'image_url'            => self::formatStorageUrl($unit->image_path),
                    'created_at'           => $unit->created_at,
                    'updated_at'           => $unit->updated_at,
                    'sale_id'              => $sale?->sale_id ? (int) $sale->sale_id : null,
                    'booking_id'           => $sale?->booking_id ? (int) $sale->booking_id : null,
                    'customer_name'        => $unit->customer_name ?? ($sale?->customer_name ?? null),
                    'customer_contact'     => $unit->customer_contact ?? ($sale?->customer_contact ?? null),
                    'customer_address'     => $sale?->customer_address ?? null,
                    'payment_method'       => $sale?->payment_method ?? null,
                    'sold_price'           => $sale ? (float) $sale->total_amount : ($unit->selling_price !== null ? (float) $unit->selling_price : null),
                    'profit'               => $sale ? (float) $sale->profit : ($unit->selling_price !== null ? round((float) $unit->selling_price - (float) $unit->purchase_price, 2) : 0),
                    'sold_by_name'         => $sale?->sold_by_name ?? null,
                    'sold_at'              => $unit->sold_at ?? ($sale?->sold_at ?? null),
                ];
            })->values(),
            'sold_records' => $soldRecords->values(),
        ]);
    }

    public function storeAcUnit(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        $validated = $request->validate([
            'brand'            => ['required', 'string', 'max:100'],
            'model'            => ['required', 'string', 'max:100'],
            'serial_number'    => ['required', 'string', 'max:100', 'unique:ac_units_inventory,serial_number'],
            'horsepower'       => ['required', 'numeric', 'min:0.5'],
            'ac_type'          => ['required', 'string', 'max:100'],
            'motor_type'       => ['required', 'string', Rule::in(self::AC_MOTOR_TYPES)],
            'refrigerant_type' => ['nullable', 'string', 'max:20'],
            'supplier'         => ['nullable', 'string', 'max:150'],
            'purchase_price'   => ['required', 'numeric', 'min:0'],
            'selling_price'    => ['nullable', 'numeric', 'min:0'],
            'purchase_date'    => ['required', 'date'],
            'warranty_period'  => ['nullable', 'integer', 'min:0'],
            'status'           => ['required', Rule::in(self::AC_STATUSES)],
            'expected_arrival' => ['nullable', 'date', 'after_or_equal:today'],
            'unit_image'       => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ]);

        $warrantyService = app(\App\Services\WarrantyTierService::class);
        $insertData = collect($validated)->except(['unit_image'])->all();

        if ($request->has('warranty_tiers')) {
            $parsedTiers = $warrantyService->parseInput($request->input('warranty_tiers'));
            $normalizedTiers = $warrantyService->validateAndNormalize($parsedTiers ?? []);
            if (Schema::hasColumn('ac_units_inventory', 'warranty_tiers')) {
                $insertData['warranty_tiers'] = json_encode($normalizedTiers);
            }
            $insertData['warranty_period'] = $warrantyService->computeMaxDurationMonths($normalizedTiers);
        } else {
            $insertData['warranty_period'] = (int) ($validated['warranty_period'] ?? 0);
        }

        if ($request->hasFile('unit_image')) {
            $insertData['image_path'] = $request->file('unit_image')->store('ac_units', 'public');
        }

        $unitId = DB::table('ac_units_inventory')->insertGetId(array_merge($insertData, [
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'ac_unit_id');

        if (($validated['status'] ?? '') === 'Sold') {
            app(\App\Services\ForecastingService::class)->activateAcUnitWarrantyForecast((int) $unitId, [
                'warranty_period' => (int) $insertData['warranty_period'],
            ]);
        }

        $this->logActivity((int) $request->user()->user_id, 'INVENTORY', sprintf('Created AC unit %s %s.', $validated['brand'], $validated['model']));

        $createdUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $unitId)->first();
        if ($createdUnit) {
            $createdUnit->warranty_tiers = $warrantyService->resolveStoredTiers(
                $createdUnit->warranty_tiers ?? null,
                (int) ($createdUnit->warranty_period ?? 0)
            );
        }

        return response()->json([
            'message' => 'AC unit created successfully.',
            'data'    => $createdUnit,
        ], 201);
    }

    public function updateAcUnit(Request $request, int $acUnitId): JsonResponse
    {
        $this->authorizeRole($request);

        $unit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();
        if (! $unit) { abort(404); }

        $validated = $request->validate([
            'brand'                => ['sometimes', 'string', 'max:100'],
            'model'                => ['sometimes', 'string', 'max:100'],
            'serial_number'        => ['sometimes', 'string', 'max:100', Rule::unique('ac_units_inventory', 'serial_number')->ignore($acUnitId, 'ac_unit_id')],
            'horsepower'           => ['sometimes', 'numeric', 'min:0.5'],
            'ac_type'              => ['sometimes', 'string', 'max:100'],
            'motor_type'           => ['sometimes', 'string', Rule::in(self::AC_MOTOR_TYPES)],
            'refrigerant_type'     => ['nullable', 'string', 'max:20'],
            'supplier'             => ['nullable', 'string', 'max:150'],
            'purchase_price'       => ['sometimes', 'numeric', 'min:0'],
            'selling_price'        => ['nullable', 'numeric', 'min:0'],
            'purchase_date'        => ['sometimes', 'date'],
            'warranty_period'      => ['sometimes', 'integer', 'min:0'],
            'warranty_start_date'  => ['sometimes', 'nullable', 'date'],
            'warranty_expiry_date' => ['sometimes', 'nullable', 'date'],
            'reserve_source'       => ['sometimes', 'nullable', 'string', 'max:40'],
            'status'               => ['sometimes', Rule::in(self::AC_STATUSES)],
            'expected_arrival'     => ['nullable', 'date'],
            'client_id'            => ['sometimes', 'nullable', 'integer'],
            'customer_name'        => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_contact'     => ['sometimes', 'nullable', 'string', 'max:80'],
            'customer_address'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'payment_method'       => ['sometimes', 'nullable', 'string', 'max:50'],
            'notes'                => ['sometimes', 'nullable', 'string', 'max:500'],
            'unit_image'           => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ]);

        $warrantyService = app(\App\Services\WarrantyTierService::class);
        $unitColumns = [
            'brand', 'model', 'serial_number', 'horsepower', 'ac_type', 'motor_type',
            'refrigerant_type', 'supplier', 'purchase_price', 'selling_price',
            'purchase_date', 'warranty_period', 'warranty_start_date', 'warranty_expiry_date',
            'status', 'expected_arrival',
        ];
        $unitUpdate = array_intersect_key($validated, array_flip($unitColumns));
        if ($request->has('warranty_tiers')) {
            $parsedTiers = $warrantyService->parseInput($request->input('warranty_tiers'));
            $normalizedTiers = $warrantyService->validateAndNormalize($parsedTiers ?? []);
            if (Schema::hasColumn('ac_units_inventory', 'warranty_tiers')) {
                $unitUpdate['warranty_tiers'] = json_encode($normalizedTiers);
            }
            $unitUpdate['warranty_period'] = $warrantyService->computeMaxDurationMonths($normalizedTiers);
        }
        if ($request->hasFile('unit_image')) {
            $unitUpdate['image_path'] = $request->file('unit_image')->store('ac_units', 'public');
        }

        $isBeingSold = (($validated['status'] ?? null) === 'Sold' && $unit->status !== 'Sold')
            || (($validated['status'] ?? null) === 'Sold' && $request->hasAny(['customer_name', 'payment_method', 'client_id']));

        $soldRecord = null;
        $bookingId = null;
        $warrantyForecastResult = null;

        DB::transaction(function () use ($acUnitId, $unit, $unitUpdate, $validated, $isBeingSold, $request, &$soldRecord, &$bookingId, &$warrantyForecastResult) {
            if ($unitUpdate !== []) {
                DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->update(array_merge($unitUpdate, ['updated_at' => now()]));
            }

            if ($isBeingSold) {
                $updatedUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();
                $sellingPrice = isset($validated['selling_price']) && $validated['selling_price'] !== null
                    ? (float) $validated['selling_price']
                    : (float) ($updatedUnit->selling_price ?? $updatedUnit->purchase_price ?? 0);
                $purchasePrice = (float) ($updatedUnit->purchase_price ?? 0);
                $profit = round($sellingPrice - $purchasePrice, 2);
                $paymentMethod = $validated['payment_method'] ?? 'Cash';
                $warrantyPeriod = array_key_exists('warranty_period', $unitUpdate)
                    ? (int) $unitUpdate['warranty_period']
                    : (int) ($updatedUnit->warranty_period ?? 0);

                $clientId = $validated['client_id'] ?? null;
                $customerUser = null;
                if ($clientId) {
                    $customerUser = DB::table('users')->where('user_id', $clientId)->first();
                }

                $customerName = trim((string) ($validated['customer_name'] ?? ''));
                if ($customerName === '' && $customerUser) {
                    $customerName = trim(($customerUser->given_name ?? '') . ' ' . ($customerUser->last_name ?? ''));
                }
                if ($customerName === '') {
                    $customerName = 'Walk-in Customer';
                }

                $customerContact = $validated['customer_contact'] ?? ($customerUser->contact_number ?? null);
                $customerAddress = $validated['customer_address'] ?? ($customerUser->address ?? null);

                $bookingClientId = $customerUser?->user_id;
                if (! $bookingClientId && $customerName !== '') {
                    $matchedCustomer = DB::table('users')
                        ->where('role_id', 6)
                        ->whereRaw("CONCAT(given_name, ' ', last_name) LIKE ?", ['%' . $customerName . '%'])
                        ->first();
                    $bookingClientId = $matchedCustomer?->user_id;
                }
                if (! $bookingClientId) {
                    $fallbackCustomer = DB::table('users')->where('role_id', 6)->orderBy('user_id')->first()
                        ?: DB::table('users')->orderBy('user_id')->first();
                    $bookingClientId = $fallbackCustomer?->user_id;
                }

                $serviceName = 'AC Unit Sale: ' . trim(($updatedUnit->brand ?? '') . ' ' . ($updatedUnit->model ?? ''));
                $service = DB::table('services')->where('service_name', $serviceName)->first();
                if (! $service) {
                    $serviceId = DB::table('services')->insertGetId([
                        'service_name'  => $serviceName,
                        'description'   => sprintf(
                            'Direct AC Unit Sale (%s - %s HP, SN: %s)',
                            $updatedUnit->ac_type,
                            $updatedUnit->horsepower,
                            $updatedUnit->serial_number
                        ),
                        'base_price'    => $sellingPrice,
                        'is_active'     => 1,
                        'category'      => 'AC Unit Sale',
                        'display_order' => 99,
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ], 'service_id');
                } else {
                    $serviceId = $service->service_id;
                }

                $paymentId = null;
                if ($bookingClientId) {
                    $bookingId = DB::table('bookings')->insertGetId([
                        'client_id'      => $bookingClientId,
                        'service_id'     => $serviceId,
                        'scheduled_date' => now(),
                        'booking_status' => 'Completed',
                        'notes'          => sprintf(
                            'Sold AC Unit: %s %s (SN: %s) to %s',
                            $updatedUnit->brand,
                            $updatedUnit->model,
                            $updatedUnit->serial_number,
                            $customerName
                        ),
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ], 'booking_id');

                    $paymentId = DB::table('payment')->insertGetId([
                        'booking_id'        => $bookingId,
                        'booking_price'     => $sellingPrice,
                        'unit_price'        => $sellingPrice,
                        'spare_parts_price' => 0.00,
                        'amount_paid'       => $sellingPrice,
                        'payment_status'    => 'Paid',
                        'payment_method'    => $paymentMethod,
                        'payment_type'      => 'Full Payment',
                        'payment_date'      => now(),
                        'created_at'        => now(),
                        'updated_at'        => now(),
                    ], 'payment_id');
                }

                $soldByUser = $request->user();
                $soldByName = $soldByUser ? trim(($soldByUser->given_name ?? '') . ' ' . ($soldByUser->last_name ?? '')) : 'Admin Assistant';

                if (Schema::hasTable('inventory_sales')) {
                    $salePayload = [
                        'booking_id'       => $bookingId,
                        'payment_id'       => $paymentId,
                        'sale_type'        => 'ac_unit',
                        'ac_unit_id'       => $acUnitId,
                        'item_name'        => trim(($updatedUnit->brand ?? '') . ' ' . ($updatedUnit->model ?? '')),
                        'brand'            => $updatedUnit->brand,
                        'model'            => $updatedUnit->model,
                        'serial_number'    => $updatedUnit->serial_number,
                        'sub_category'     => $updatedUnit->ac_type ?: 'Split',
                        'item_type'        => 'AC Unit',
                        'horsepower'       => (string) ($updatedUnit->horsepower ?? '1.0'),
                        'quantity'         => 1,
                        'unit'             => 'unit',
                        'cost_price'       => $purchasePrice,
                        'unit_price'       => $sellingPrice,
                        'total_amount'     => $sellingPrice,
                        'profit'           => $profit,
                        'payment_method'   => $paymentMethod,
                        'payment_status'   => 'Paid',
                        'client_id'        => $bookingClientId,
                        'customer_name'    => $customerName,
                        'customer_contact' => $customerContact,
                        'customer_address' => $customerAddress,
                        'warranty_period'  => $warrantyPeriod,
                        'sold_by'          => $soldByUser?->user_id,
                        'sold_by_name'     => $soldByName ?: 'Admin Assistant',
                        'notes'            => $validated['notes'] ?? sprintf('Sold AC Unit: %s %s (SN: %s)', $updatedUnit->brand, $updatedUnit->model, $updatedUnit->serial_number),
                        'sold_at'          => now(),
                        'updated_at'       => now(),
                    ];
                    if (Schema::hasColumn('inventory_sales', 'motor_type')) {
                        $salePayload['motor_type'] = in_array($updatedUnit->motor_type ?? '', self::AC_MOTOR_TYPES, true) ? $updatedUnit->motor_type : 'Inverter';
                    }
                    if (Schema::hasColumn('inventory_sales', 'warranty_tiers_snapshot')) {
                        $snapshotTiers = app(\App\Services\WarrantyTierService::class)->resolveStoredTiers(
                            $updatedUnit->warranty_tiers ?? null,
                            (int) ($updatedUnit->warranty_period ?? 0)
                        );
                        $salePayload['warranty_tiers_snapshot'] = json_encode($snapshotTiers);
                    }

                    $existingSale = DB::table('inventory_sales')
                        ->where('sale_type', 'ac_unit')
                        ->where('ac_unit_id', $acUnitId)
                        ->first();

                    if ($existingSale) {
                        DB::table('inventory_sales')->where('sale_id', $existingSale->sale_id)->update($salePayload);
                        $soldRecord = DB::table('inventory_sales')->where('sale_id', $existingSale->sale_id)->first();
                    } else {
                        $salePayload['created_at'] = now();
                        $saleId = DB::table('inventory_sales')->insertGetId($salePayload, 'sale_id');
                        $soldRecord = DB::table('inventory_sales')->where('sale_id', $saleId)->first();
                    }
                }

                if ($bookingId && $paymentId && $soldByUser) {
                    $bModel = \App\Models\Booking::find($bookingId);
                    $pModel = \App\Models\Payment::find($paymentId);
                    if ($bModel && $pModel) {
                        $directAcReceipt = app(\App\Services\ReceiptService::class)->issueForBookingPayment($bModel, $pModel, $soldByUser);
                        if ($directAcReceipt && $soldRecord && Schema::hasColumn('inventory_sales', 'receipt_reference_number')) {
                            DB::table('inventory_sales')->where('sale_id', $soldRecord->sale_id)->update([
                                'receipt_reference_number' => $directAcReceipt->receipt_number,
                            ]);
                            $soldRecord = DB::table('inventory_sales')->where('sale_id', $soldRecord->sale_id)->first();
                        }
                    }
                }

                // Activate Warranty Forecasting & Automatically Reserve Spare Parts (On-Hand or Order Base)
                $warrantyForecastResult = app(\App\Services\ForecastingService::class)->activateAcUnitWarrantyForecast($acUnitId, [
                    'warranty_period'      => $warrantyPeriod,
                    'warranty_start_date'  => $validated['warranty_start_date'] ?? now()->toDateString(),
                    'warranty_expiry_date' => $validated['warranty_expiry_date'] ?? null,
                    'customer_name'        => $customerName,
                    'customer_contact'     => $customerContact,
                    'reserve_source'       => $validated['reserve_source'] ?? null,
                ]);
            } elseif (($validated['status'] ?? $unit->status) === 'Sold' && $request->hasAny(['warranty_start_date', 'warranty_expiry_date', 'warranty_period'])) {
                $warrantyForecastResult = app(\App\Services\ForecastingService::class)->activateAcUnitWarrantyForecast($acUnitId, [
                    'warranty_period'      => $validated['warranty_period'] ?? $unit->warranty_period,
                    'warranty_start_date'  => $validated['warranty_start_date'] ?? $unit->warranty_start_date,
                    'warranty_expiry_date' => $validated['warranty_expiry_date'] ?? $unit->warranty_expiry_date,
                ]);
            } elseif (isset($validated['status']) && $validated['status'] !== 'Sold' && $unit->status === 'Sold') {
                app(\App\Services\ForecastingService::class)->releaseSparePartsForAcUnit($acUnitId, (string) $unit->serial_number);
            }
        });

        $this->logActivity(
            (int) $request->user()->user_id,
            $isBeingSold ? 'SALE' : 'INVENTORY',
            $isBeingSold
                ? sprintf('Sold AC unit %s %s (SN: %s) and activated warranty spare parts forecast.', $unit->brand, $unit->model, $unit->serial_number)
                : sprintf('Updated AC unit %s %s.', $unit->brand, $unit->model)
        );

        $freshUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();
        if ($freshUnit) {
            $freshUnit->warranty_tiers = $warrantyService->resolveStoredTiers(
                $freshUnit->warranty_tiers ?? null,
                (int) ($freshUnit->warranty_period ?? 0)
            );
        }

        return response()->json([
            'message'           => $isBeingSold ? 'AC unit sale recorded in Sales & Records and warranty spare parts reserved.' : 'AC unit updated successfully.',
            'booking_id'        => $bookingId,
            'sold_record'       => $soldRecord,
            'warranty_forecast' => $warrantyForecastResult,
            'data'              => $freshUnit,
        ]);
    }

    public function destroyAcUnit(Request $request, int $acUnitId): JsonResponse
    {
        $this->authorizeRole($request);

        $unit = DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->first();
        if (! $unit) { abort(404); }

        app(\App\Services\ForecastingService::class)->releaseSparePartsForAcUnit($acUnitId, (string) $unit->serial_number);
        DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->delete();
        $this->logActivity((int) $request->user()->user_id, 'INVENTORY', sprintf('Deleted AC unit %s %s.', $unit->brand, $unit->model));

        return response()->json(['message' => 'AC unit deleted successfully.']);
    }
}
