<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Brand;
use App\Models\CustomerUnitDetail;
use App\Models\Receipt;
use App\Models\ServiceForecast;
use App\Models\UnitType;
use App\Models\User;
use App\Services\ReceiptService;
use App\Services\WarrantyTierService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerMasterlistController extends Controller
{
    /**
     * Allowed roles: Super Admin (1), Manager (2), Admin Assistant (3),
     * Tools Man (4), Technician (5), Head Technician (7).
     * Excluded: Customer (6).
     */
    public const ALLOWED_ROLES = [1, 2, 3, 4, 5, 7];

    protected function authorizeStaff(Request $request): User
    {
        $user = $request->user();
        if (! $user || ! in_array((int) $user->role_id, self::ALLOWED_ROLES, true)) {
            abort(403, 'Unauthorized access to My Customers.');
        }

        return $user;
    }

    /**
     * GET .../{role}/my-customers
     * Server-side filtered and paginated Customer Masterlist.
     */
    public function index(Request $request): JsonResponse
    {
        $viewer = $this->authorizeStaff($request);
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        $search = trim((string) $request->query('search', ''));
        $customerType = strtolower(trim((string) $request->query('customer_type', 'all')));
        $warrantyFilter = strtolower(trim((string) $request->query('warranty_status', 'all')));
        $brandFilter = trim((string) $request->query('brand', ''));
        $unitTypeFilter = trim((string) $request->query('unit_type', ''));
        $pmsFilter = strtolower(trim((string) $request->query('pms_status', 'all')));
        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        $perPage = max(5, min(50, (int) $request->query('per_page', 15)));
        $page = max(1, (int) $request->query('page', 1));

        $canFilterMyServiced = in_array((int) $viewer->role_id, [5, 7], true);

        $customerQuery = User::query()->where('role_id', 6);

        if ($customerType === 'business') {
            $customerQuery->where('account_type', 'business');
        } elseif ($customerType === 'residential') {
            $customerQuery->where(function ($q) {
                $q->whereNull('account_type')
                    ->orWhere('account_type', '!=', 'business');
            });
        }

        if ($canFilterMyServiced && $scope === 'my_serviced') {
            $servicedCustomerIds = $this->getTechnicianServicedCustomerIds((int) $viewer->user_id);
            if (empty($servicedCustomerIds)) {
                return response()->json([
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                        'from' => null,
                        'to' => null,
                    ],
                    'filter_options' => $this->getFilterOptions(),
                    'can_filter_my_serviced' => true,
                ]);
            }
            $customerQuery->whereIn('user_id', $servicedCustomerIds);
        }

        $customers = $customerQuery
            ->orderByDesc('created_at')
            ->orderBy('user_id')
            ->get();

        $customerIds = $customers->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $unitsByCustomer = $this->buildUnitsForCustomers($customers, $today);
        $latestServiceByCustomer = $this->getLatestCompletedBookings($customerIds);
        $forecastsByCustomer = $this->getNextForecastsByCustomer($customerIds, $today);

        $warrantyService = app(WarrantyTierService::class);
        $searchLower = mb_strtolower($search);
        $brandLower = mb_strtolower($brandFilter);
        $unitTypeNorm = $this->normalizeUnitTypeKey($unitTypeFilter);

        $rows = [];
        foreach ($customers as $customer) {
            $cid = (int) $customer->user_id;
            $units = $unitsByCustomer[$cid] ?? [];
            $overallWarranty = $warrantyService->aggregateOverallStatus(
                array_map(fn ($u) => $u['warranty_overall_status'] ?? 'None', $units)
            );
            $latestBooking = $latestServiceByCustomer[$cid] ?? null;
            $nextForecast = $forecastsByCustomer[$cid] ?? null;

            $pmsStatus = $nextForecast ? $nextForecast['pms_bucket'] : 'No Forecast';

            // Filter: Warranty Status
            if ($warrantyFilter !== '' && $warrantyFilter !== 'all') {
                $mappedWarranty = match ($warrantyFilter) {
                    'active' => 'Active',
                    'expiring_soon', 'expiring' => 'Expiring Soon',
                    'expired' => 'Expired',
                    'none', 'no_warranty' => 'None',
                    default => null,
                };
                if ($mappedWarranty !== null && $overallWarranty !== $mappedWarranty) {
                    continue;
                }
            }

            // Filter: PMS Status
            if ($pmsFilter !== '' && $pmsFilter !== 'all') {
                $mappedPms = match ($pmsFilter) {
                    'upcoming' => 'Upcoming',
                    'overdue' => 'Overdue',
                    'no_forecast', 'none' => 'No Forecast',
                    default => null,
                };
                if ($mappedPms !== null && $pmsStatus !== $mappedPms) {
                    continue;
                }
            }

            // Filter: Brand
            if ($brandLower !== '') {
                $hasBrand = false;
                foreach ($units as $u) {
                    if (mb_strtolower(trim((string) ($u['brand'] ?? ''))) === $brandLower) {
                        $hasBrand = true;
                        break;
                    }
                }
                if (! $hasBrand) {
                    continue;
                }
            }

            // Filter: Unit Type
            if ($unitTypeNorm !== '') {
                $hasType = false;
                foreach ($units as $u) {
                    if ($this->normalizeUnitTypeKey((string) ($u['ac_type'] ?? '')) === $unitTypeNorm) {
                        $hasType = true;
                        break;
                    }
                }
                if (! $hasType) {
                    continue;
                }
            }

            // Filter: Search (name, company, email, phone, address, or AC brand/model/serial)
            if ($searchLower !== '') {
                $haystackParts = [
                    $customer->name,
                    $customer->company_name ?? '',
                    $customer->email ?? '',
                    $customer->contact_number ?? '',
                    $customer->address ?? '',
                ];
                foreach ($units as $u) {
                    $haystackParts[] = (string) ($u['brand'] ?? '');
                    $haystackParts[] = (string) ($u['model'] ?? '');
                    $haystackParts[] = (string) ($u['serial_number'] ?? '');
                    $haystackParts[] = (string) ($u['ac_type'] ?? '');
                }
                $haystack = mb_strtolower(implode(' ', array_filter($haystackParts)));
                if (! str_contains($haystack, $searchLower)) {
                    continue;
                }
            }

            $isBusiness = strtolower((string) ($customer->account_type ?? '')) === 'business';
            $primaryUnit = $units[0] ?? null;
            $primaryPreview = $primaryUnit
                ? trim(($primaryUnit['brand'] ?? '') . ' ' . ($primaryUnit['model'] ?? ($primaryUnit['ac_type'] ?? '')))
                : null;

            $rows[] = [
                'user_id' => $cid,
                'name' => $customer->name,
                'company_name' => $customer->company_name,
                'account_type' => $isBusiness ? 'business' : 'individual',
                'customer_type_label' => $isBusiness ? 'Business' : 'Residential',
                'email' => $customer->email,
                'contact_number' => $customer->contact_number,
                'address' => $customer->address,
                'location_short' => $this->extractConciseLocation((string) ($customer->address ?? '')),
                'unit_count' => count($units),
                'primary_unit_preview' => $primaryPreview,
                'warranty_status' => $overallWarranty,
                'last_service_date' => $latestBooking['date'] ?? null,
                'last_service_formatted' => $latestBooking['formatted'] ?? null,
                'last_service_name' => $latestBooking['service_name'] ?? null,
                'next_pms_date' => $nextForecast['predicted_due_date'] ?? null,
                'next_pms_formatted' => $nextForecast['predicted_due_formatted'] ?? null,
                'pms_status' => $pmsStatus,
                'pms_urgency' => $nextForecast['urgency'] ?? 'No Forecast',
                'created_at' => $customer->created_at?->toIso8601String(),
            ];
        }

        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($page, $lastPage);
        $offset = ($currentPage - 1) * $perPage;
        $pagedRows = array_slice($rows, $offset, $perPage);

        return response()->json([
            'data' => $pagedRows,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total > 0 ? $offset + 1 : null,
                'to' => $total > 0 ? $offset + count($pagedRows) : null,
            ],
            'filter_options' => $this->getFilterOptions($unitsByCustomer),
            'can_filter_my_serviced' => $canFilterMyServiced,
        ]);
    }

    /**
     * GET .../{role}/my-customers/{customerId}
     * Structured 3-tab detail payload (Details, AC Units & Warranty, Service History).
     */
    public function show(Request $request, int $customerId): JsonResponse
    {
        $this->authorizeStaff($request);
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        $customer = User::where('role_id', 6)->where('user_id', $customerId)->first();
        if (! $customer) {
            abort(404, 'Customer not found.');
        }

        $unitsByCustomer = $this->buildUnitsForCustomers(collect([$customer]), $today);
        $units = $unitsByCustomer[$customerId] ?? [];
        $warrantyService = app(WarrantyTierService::class);
        $overallWarranty = $warrantyService->aggregateOverallStatus(
            array_map(fn ($u) => $u['warranty_overall_status'] ?? 'None', $units)
        );

        $isBusiness = strtolower((string) ($customer->account_type ?? '')) === 'business';

        $profile = [
            'user_id' => (int) $customer->user_id,
            'name' => $customer->name,
            'given_name' => $customer->given_name,
            'middle_name' => $customer->middle_name,
            'last_name' => $customer->last_name,
            'account_type' => $isBusiness ? 'business' : 'individual',
            'customer_type_label' => $isBusiness ? 'Business' : 'Residential',
            'company_name' => $customer->company_name,
            'representative_role' => $customer->representative_role,
            'tin' => $customer->tin,
            'verification_status' => $customer->verification_status,
            'verified_at' => $customer->verified_at?->format('M j, Y'),
            'email' => $customer->email,
            'contact_number' => $customer->contact_number,
            'address' => $customer->address,
            'location_short' => $this->extractConciseLocation((string) ($customer->address ?? '')),
            'is_active' => (bool) ($customer->is_active ?? true),
            'registered_at' => $customer->created_at?->format('M j, Y'),
            'warranty_status' => $overallWarranty,
        ];

        // Chronological Service History
        $bookings = Booking::with([
            'service',
            'technician',
            'leadTechnician',
            'assistantTechnician',
            'team.leader',
            'latestPayment',
        ])
            ->where('client_id', $customerId)
            ->orderByDesc('scheduled_date')
            ->orderByDesc('booking_id')
            ->get();

        $bookingIds = $bookings->pluck('booking_id')->map(fn ($id) => (int) $id)->all();

        $receiptsByBooking = [];
        if (! empty($bookingIds) && Schema::hasTable('receipts')) {
            try {
                $receiptService = app(ReceiptService::class);
                $receiptsByBooking = $receiptService->getFormattedReceiptsBySource(
                    Receipt::SOURCE_BOOKING,
                    $bookingIds,
                    'staff'
                );
            } catch (\Throwable $e) {
                $receiptsByBooking = [];
            }
        }

        $forecastsByBooking = Schema::hasTable('service_forecasts')
            ? ServiceForecast::whereIn('source_booking_id', $bookingIds)
                ->get()
                ->keyBy('source_booking_id')
            : collect();

        $serviceHistory = $bookings->map(function (Booking $b) use ($receiptsByBooking, $forecastsByBooking) {
            $bid = (int) $b->booking_id;
            $payment = $b->latestPayment;
            $receipts = $receiptsByBooking[$bid] ?? [];
            $primaryReceipt = $receipts[0] ?? null;
            $forecast = $forecastsByBooking->get($bid);

            $assignedDisplay = 'Unassigned';
            if ($b->team && $b->team->team_name) {
                $assignedDisplay = $b->team->team_name;
                if ($b->team->leader) {
                    $assignedDisplay .= ' (' . $b->team->leader->name . ')';
                }
            } elseif ($b->leadTechnician) {
                $assignedDisplay = $b->leadTechnician->name;
                if ($b->assistantTechnician) {
                    $assignedDisplay .= ' & ' . $b->assistantTechnician->name;
                }
            } elseif ($b->technician) {
                $assignedDisplay = $b->technician->name;
            }

            $totalAmount = null;
            if ($payment) {
                $amountPaid = (float) ($payment->amount_paid ?? 0);
                $bookingPrice = (float) ($payment->booking_price ?? 0);
                $totalAmount = $amountPaid > 0 ? $amountPaid : ($bookingPrice > 0 ? $bookingPrice : null);
            }

            return [
                'booking_id' => $bid,
                'booking_ref' => 'BK-' . str_pad((string) $bid, 4, '0', STR_PAD_LEFT),
                'service_name' => $b->service?->service_name ?? 'HVAC Service',
                'service_category' => $b->service?->category ?? null,
                'scheduled_date' => $b->scheduled_date?->toDateString(),
                'scheduled_date_formatted' => $b->scheduled_date?->format('M j, Y · g:i A'),
                'booking_status' => $b->booking_status,
                'assigned_display' => $assignedDisplay,
                'total_amount' => $totalAmount,
                'payment_status' => $payment?->payment_status ?? null,
                'payment_method' => $payment?->payment_method ?? $b->service_payment_method ?? null,
                'receipt_number' => $primaryReceipt['receipt_number'] ?? null,
                'units_data' => is_array($b->units_data) ? $b->units_data : [],
                'notes' => $b->notes,
                'cancellation_reason' => $b->cancellation_reason,
                'next_pms_date' => $forecast?->predicted_due_date?->toDateString(),
                'next_pms_formatted' => $forecast?->predicted_due_date?->format('M j, Y'),
            ];
        })->values()->all();

        $nextForecastMap = $this->getNextForecastsByCustomer([$customerId], $today);

        return response()->json([
            'profile' => $profile,
            'next_pms' => $nextForecastMap[$customerId] ?? null,
            'units' => $units,
            'service_history' => $serviceHistory,
        ]);
    }

    /**
     * Collect all AC units linked to a set of customers in batched queries (zero N+1):
     * 1. Purchased / Ordered AC Units (inventory_sales, ac_unit_orders, ac_units_inventory)
     * 2. Completed installation bookings (units_data not already represented)
     * 3. Registered customer_unit_details fallback
     */
    protected function buildUnitsForCustomers(Collection $customers, Carbon $today): array
    {
        $customerIds = $customers->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if (empty($customerIds)) {
            return [];
        }

        $warrantyService = app(WarrantyTierService::class);
        $result = [];
        foreach ($customerIds as $cid) {
            $result[$cid] = [];
        }

        // Map lowercased names to customer_ids for legacy direct-sold matching
        $nameToCustomerId = [];
        foreach ($customers as $c) {
            $fullName = mb_strtolower(trim((string) $c->name));
            if ($fullName !== '') {
                $nameToCustomerId[$fullName] = (int) $c->user_id;
            }
            $shortName = mb_strtolower(trim((string) ($c->given_name . ' ' . $c->last_name)));
            if ($shortName !== '') {
                $nameToCustomerId[$shortName] = (int) $c->user_id;
            }
            if (! empty($c->company_name)) {
                $nameToCustomerId[mb_strtolower(trim((string) $c->company_name))] = (int) $c->user_id;
            }
        }

        $salesByCustomerUnit = [];
        $ordersByCustomerUnit = [];
        $referencedAcUnitIds = [];

        if (Schema::hasTable('inventory_sales')) {
            $sales = DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->whereIn('client_id', $customerIds)
                ->orderByDesc('sold_at')
                ->orderByDesc('sale_id')
                ->get();

            foreach ($sales as $s) {
                $cid = (int) $s->client_id;
                $uid = (int) ($s->ac_unit_id ?? 0);
                if ($uid > 0 && ! isset($salesByCustomerUnit[$cid][$uid])) {
                    $salesByCustomerUnit[$cid][$uid] = $s;
                    $referencedAcUnitIds[] = $uid;
                }
            }
        }

        $installBookingIds = [];
        if (Schema::hasTable('ac_unit_orders')) {
            $orders = DB::table('ac_unit_orders')
                ->whereIn('client_id', $customerIds)
                ->whereNotIn('order_status', ['Cancelled', 'Rejected'])
                ->orderByDesc('order_id')
                ->get();

            foreach ($orders as $o) {
                $cid = (int) $o->client_id;
                $uid = (int) ($o->ac_unit_id ?? 0);
                if ($uid > 0 && ! isset($ordersByCustomerUnit[$cid][$uid])) {
                    $ordersByCustomerUnit[$cid][$uid] = $o;
                    $referencedAcUnitIds[] = $uid;
                    if (! empty($o->installation_booking_id)) {
                        $installBookingIds[] = (int) $o->installation_booking_id;
                    }
                }
            }
        }

        $directUnitsByCustomer = [];
        if (Schema::hasTable('ac_units_inventory')) {
            $directCandidates = DB::table('ac_units_inventory')
                ->whereNotNull('customer_name')
                ->where('customer_name', '!=', '')
                ->get();

            foreach ($directCandidates as $du) {
                $matchedCid = $nameToCustomerId[mb_strtolower(trim((string) $du->customer_name))] ?? null;
                if ($matchedCid && in_array($matchedCid, $customerIds, true)) {
                    $uid = (int) $du->ac_unit_id;
                    $directUnitsByCustomer[$matchedCid][$uid] = true;
                    $referencedAcUnitIds[] = $uid;
                }
            }
        }

        $referencedAcUnitIds = array_values(array_unique($referencedAcUnitIds));
        $inventoryUnitsById = ! empty($referencedAcUnitIds) && Schema::hasTable('ac_units_inventory')
            ? DB::table('ac_units_inventory')->whereIn('ac_unit_id', $referencedAcUnitIds)->get()->keyBy('ac_unit_id')
            : collect();

        $installBookingsById = ! empty($installBookingIds)
            ? Booking::whereIn('booking_id', array_unique($installBookingIds))->get()->keyBy('booking_id')
            : collect();

        $seenUnitKeysByCustomer = [];

        // 1. Inventory-backed purchased & ordered units
        foreach ($customerIds as $cid) {
            $unitIdsForCust = array_values(array_unique(array_merge(
                array_keys($salesByCustomerUnit[$cid] ?? []),
                array_keys($ordersByCustomerUnit[$cid] ?? []),
                array_keys($directUnitsByCustomer[$cid] ?? [])
            )));

            foreach ($unitIdsForCust as $uid) {
                $u = $inventoryUnitsById->get($uid);
                $sale = $salesByCustomerUnit[$cid][$uid] ?? null;
                $order = $ordersByCustomerUnit[$cid][$uid] ?? null;

                if (! $u && ! $sale) {
                    continue;
                }

                $installBooking = ($order && ! empty($order->installation_booking_id))
                    ? $installBookingsById->get((int) $order->installation_booking_id)
                    : null;

                $installAnchor = null;
                if ($installBooking && $installBooking->booking_status === 'Completed') {
                    $installAnchor = $installBooking->updated_at
                        ? Carbon::parse($installBooking->updated_at)->toDateString()
                        : ($installBooking->scheduled_date ? Carbon::parse($installBooking->scheduled_date)->toDateString() : null);
                }

                $anchorDateStr = ($u?->warranty_start_date ?? null)
                    ?: ($sale?->warranty_start_date ?? null)
                    ?: $installAnchor
                    ?: ($sale?->sold_at ? Carbon::parse($sale->sold_at)->toDateString() : null)
                    ?: ($order?->confirmed_at ? Carbon::parse($order->confirmed_at)->toDateString() : null)
                    ?: ($order?->created_at ? Carbon::parse($order->created_at)->toDateString() : null)
                    ?: ($u?->sold_at ? Carbon::parse($u->sold_at)->toDateString() : null)
                    ?: ($u?->purchase_date ?? null);

                // Snapshot priority: sale snapshot > order snapshot > inventory tiers > legacy months
                $snapshotRaw = null;
                if ($sale && property_exists($sale, 'warranty_tiers_snapshot') && $sale->warranty_tiers_snapshot !== null) {
                    $snapshotRaw = $sale->warranty_tiers_snapshot;
                } elseif ($order && property_exists($order, 'warranty_tiers_snapshot') && $order->warranty_tiers_snapshot !== null) {
                    $snapshotRaw = $order->warranty_tiers_snapshot;
                } elseif ($u && property_exists($u, 'warranty_tiers') && $u->warranty_tiers !== null) {
                    $snapshotRaw = $u->warranty_tiers;
                }

                $legacyMonths = $snapshotRaw === null
                    ? (int) ($sale?->warranty_period ?? $u?->warranty_period ?? 0)
                    : null;

                $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);
                $evaluated = $warrantyService->evaluateTiers($resolvedTiers, $anchorDateStr, $today);

                $brand = (string) ($u?->brand ?? $sale?->brand ?? '');
                $model = (string) ($u?->model ?? $sale?->model ?? '');
                $acType = (string) ($u?->ac_type ?? $sale?->sub_category ?? 'Split');
                $serial = (string) ($u?->serial_number ?? $sale?->serial_number ?? '');

                $source = (($u?->status ?? '') === 'Order Base'
                    || ($order && str_contains((string) ($order->notes ?? ''), 'Order-Base')))
                    ? 'Order-Based'
                    : 'On-Hand';

                $result[$cid][] = [
                    'unit_key' => 'ac_' . $uid,
                    'ac_unit_id' => $uid,
                    'brand' => $brand,
                    'model' => $model,
                    'ac_type' => $acType,
                    'horsepower' => $u?->horsepower !== null ? (float) $u->horsepower : ($sale?->horsepower ? (float) $sale->horsepower : null),
                    'motor_type' => $u?->motor_type ?? ($sale?->motor_type ?? null),
                    'refrigerant_type' => $u?->refrigerant_type ?? null,
                    'serial_number' => $serial ?: null,
                    'source' => $source,
                    'install_or_purchase_date' => $anchorDateStr,
                    'install_or_purchase_formatted' => $anchorDateStr
                        ? Carbon::parse($anchorDateStr)->format('M j, Y')
                        : null,
                    'purchase_status' => $sale ? 'Purchased' : ($order?->order_status ?? ($u?->status ?? 'Owned')),
                    'unit_price' => (float) ($sale?->unit_price ?? $order?->unit_price ?? $u?->selling_price ?? 0),
                    'has_warranty' => $evaluated['has_warranty'],
                    'warranty_overall_status' => $evaluated['has_warranty'] ? $evaluated['overall_status'] : 'Not Applicable',
                    'warranty_start_date' => $evaluated['has_warranty'] ? $anchorDateStr : null,
                    'warranty_expiry_date' => $evaluated['has_warranty'] ? $evaluated['overall_expiry_date'] : null,
                    'remaining_ymd_label' => $evaluated['overall_remaining_ymd_label'] ?? null,
                    'warranty_tiers' => $evaluated['tiers'],
                ];

                $seenUnitKeysByCustomer[$cid][mb_strtolower($brand . '|' . $this->normalizeUnitTypeKey($acType))] = true;
            }
        }

        // 2. Completed installation bookings (units_data) not already linked via AcUnitOrder
        $completedInstallBookings = Booking::with('service')
            ->whereIn('client_id', $customerIds)
            ->where('booking_status', 'Completed')
            ->whereNotNull('units_data')
            ->orderByDesc('scheduled_date')
            ->get();

        $linkedInstallIdsMap = array_flip($installBookingIds);

        foreach ($completedInstallBookings as $booking) {
            $cid = (int) $booking->client_id;
            if (isset($linkedInstallIdsMap[(int) $booking->booking_id])) {
                continue;
            }
            $serviceName = mb_strtolower((string) ($booking->service?->service_name ?? ''));
            if (! str_contains($serviceName, 'install')) {
                continue;
            }
            $unitsData = is_array($booking->units_data) ? $booking->units_data : [];
            foreach ($unitsData as $idx => $ud) {
                if (! is_array($ud)) {
                    continue;
                }
                $brand = trim((string) ($ud['brand'] ?? $ud['aircon_brand'] ?? ''));
                $acType = trim((string) ($ud['unit_type'] ?? $ud['ac_type'] ?? $ud['aircon_type'] ?? ''));
                $model = trim((string) ($ud['model'] ?? ''));
                if ($brand === '' && $acType === '') {
                    continue;
                }
                $dedupeKey = mb_strtolower($brand . '|' . $this->normalizeUnitTypeKey($acType));
                if (isset($seenUnitKeysByCustomer[$cid][$dedupeKey])) {
                    continue;
                }
                $seenUnitKeysByCustomer[$cid][$dedupeKey] = true;

                $installDate = $booking->scheduled_date?->toDateString();
                $result[$cid][] = [
                    'unit_key' => 'bk_' . $booking->booking_id . '_' . $idx,
                    'ac_unit_id' => null,
                    'brand' => $brand ?: 'Unspecified',
                    'model' => $model ?: null,
                    'ac_type' => $acType ?: 'Split',
                    'horsepower' => isset($ud['horsepower']) && is_numeric($ud['horsepower']) ? (float) $ud['horsepower'] : null,
                    'motor_type' => $ud['motor_type'] ?? null,
                    'refrigerant_type' => null,
                    'serial_number' => $ud['serial_number'] ?? null,
                    'source' => 'Installed',
                    'install_or_purchase_date' => $installDate,
                    'install_or_purchase_formatted' => $installDate ? Carbon::parse($installDate)->format('M j, Y') : null,
                    'purchase_status' => 'Installed',
                    'unit_price' => null,
                    'has_warranty' => false,
                    'warranty_overall_status' => 'None',
                    'warranty_tiers' => [],
                ];
            }
        }

        // 3. Registered CustomerUnitDetail fallback (if not already covered)
        if (Schema::hasTable('customer_unit_details')) {
            $registeredDetails = CustomerUnitDetail::whereIn('user_id', $customerIds)->get();
            foreach ($registeredDetails as $det) {
                $cid = (int) $det->user_id;
                $brand = trim((string) ($det->aircon_brand ?? ''));
                $acType = trim((string) ($det->aircon_type ?? ''));
                if ($brand === '' && $acType === '') {
                    continue;
                }
                $dedupeKey = mb_strtolower($brand . '|' . $this->normalizeUnitTypeKey($acType));
                if (isset($seenUnitKeysByCustomer[$cid][$dedupeKey])) {
                    continue;
                }
                $seenUnitKeysByCustomer[$cid][$dedupeKey] = true;

                $qty = max(1, (int) ($det->unit_quantity ?? 1));
                $result[$cid][] = [
                    'unit_key' => 'reg_' . $cid,
                    'ac_unit_id' => null,
                    'brand' => $brand ?: 'Unspecified',
                    'model' => $qty > 1 ? "{$qty} Units" : null,
                    'ac_type' => $acType ?: 'Split',
                    'horsepower' => null,
                    'motor_type' => null,
                    'refrigerant_type' => null,
                    'serial_number' => null,
                    'source' => 'Registered',
                    'install_or_purchase_date' => null,
                    'install_or_purchase_formatted' => null,
                    'purchase_status' => 'Customer Unit',
                    'unit_price' => null,
                    'has_warranty' => false,
                    'warranty_overall_status' => 'None',
                    'warranty_tiers' => [],
                ];
            }
        }

        return $result;
    }

    protected function getLatestCompletedBookings(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $rows = Booking::with('service')
            ->whereIn('client_id', $customerIds)
            ->where('booking_status', 'Completed')
            ->orderByDesc('scheduled_date')
            ->orderByDesc('booking_id')
            ->get();

        $latest = [];
        foreach ($rows as $b) {
            $cid = (int) $b->client_id;
            if (isset($latest[$cid])) {
                continue;
            }
            $latest[$cid] = [
                'booking_id' => (int) $b->booking_id,
                'date' => $b->scheduled_date?->toDateString(),
                'formatted' => $b->scheduled_date?->format('M j, Y'),
                'service_name' => $b->service?->service_name ?? 'Service',
            ];
        }

        return $latest;
    }

    protected function getNextForecastsByCustomer(array $customerIds, Carbon $today): array
    {
        if (empty($customerIds) || ! Schema::hasTable('service_forecasts')) {
            return [];
        }

        $forecasts = ServiceForecast::whereIn('user_id', $customerIds)
            ->where(function ($q) {
                $q->whereNull('urgency_level')
                    ->orWhere('urgency_level', '!=', 'Dismissed');
            })
            ->whereNotNull('predicted_due_date')
            ->orderBy('predicted_due_date')
            ->get();

        $map = [];
        foreach ($forecasts as $f) {
            $cid = (int) $f->user_id;
            if (isset($map[$cid])) {
                continue;
            }
            $dueDate = Carbon::parse($f->predicted_due_date)->startOfDay();
            $daysRemaining = (int) $today->diffInDays($dueDate, false);
            $isOverdue = $daysRemaining < 0;
            $urgency = $isOverdue
                ? 'Overdue'
                : ($daysRemaining <= 7 ? 'Due Soon' : 'Upcoming');

            $map[$cid] = [
                'forecast_id' => (int) $f->forecast_id,
                'predicted_due_date' => $dueDate->toDateString(),
                'predicted_due_formatted' => $dueDate->format('M j, Y'),
                'days_remaining' => $daysRemaining,
                'pms_bucket' => $isOverdue ? 'Overdue' : 'Upcoming',
                'urgency' => $urgency,
                'recommended_service_name' => $f->recommended_service_name,
            ];
        }

        return $map;
    }

    protected function getTechnicianServicedCustomerIds(int $techUserId): array
    {
        $teamIds = Schema::hasTable('technician_team_members')
            ? DB::table('technician_team_members')
                ->where('technician_id', $techUserId)
                ->pluck('team_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $ledTeamIds = Schema::hasTable('technician_teams')
            ? DB::table('technician_teams')
                ->where('leader_id', $techUserId)
                ->pluck('team_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $allTeamIds = array_values(array_unique(array_merge($teamIds, $ledTeamIds)));

        $bookingIdsFromSchedule = Schema::hasTable('schedule')
            ? DB::table('schedule')
                ->where('technician_id', $techUserId)
                ->whereNotNull('scheduled_booking_id')
                ->pluck('scheduled_booking_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        return Booking::query()
            ->where(function ($q) use ($techUserId, $allTeamIds, $bookingIdsFromSchedule) {
                $q->where('assigned_tech_id', $techUserId)
                    ->orWhere('lead_technician_id', $techUserId)
                    ->orWhere('assistant_technician_id', $techUserId);

                if (! empty($allTeamIds)) {
                    $q->orWhereIn('assigned_team_id', $allTeamIds);
                }
                if (! empty($bookingIdsFromSchedule)) {
                    $q->orWhereIn('booking_id', $bookingIdsFromSchedule);
                }
            })
            ->distinct()
            ->pluck('client_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function getFilterOptions(array $unitsByCustomer = []): array
    {
        $brands = Schema::hasTable('brands')
            ? Brand::active()->orderBy('display_order')->orderBy('name')->pluck('name')->all()
            : [];

        $unitTypes = Schema::hasTable('unit_types')
            ? UnitType::active()->orderBy('display_order')->orderBy('name')->pluck('name')->all()
            : [];

        foreach ($unitsByCustomer as $units) {
            foreach ($units as $u) {
                $b = trim((string) ($u['brand'] ?? ''));
                if ($b !== '' && $b !== 'Unspecified' && ! in_array($b, $brands, true)) {
                    $brands[] = $b;
                }
                $t = trim((string) ($u['ac_type'] ?? ''));
                if ($t !== '' && ! in_array($t, $unitTypes, true)) {
                    $unitTypes[] = $t;
                }
            }
        }

        return [
            'brands' => array_values(array_unique($brands)),
            'unit_types' => array_values(array_unique($unitTypes)),
        ];
    }

    protected function normalizeUnitTypeKey(string $raw): string
    {
        $clean = mb_strtolower(trim($raw));
        $clean = preg_replace('/\btype\b/i', '', $clean);
        $clean = preg_replace('/[^a-z0-9]+/', '', $clean);

        return (string) $clean;
    }

    protected function extractConciseLocation(string $address): string
    {
        $raw = trim(preg_replace('/\(Landmark:[^)]*\)/i', '', $address));
        if ($raw === '') {
            return '—';
        }
        $parts = array_values(array_filter(array_map('trim', explode(',', $raw))));
        if (count($parts) >= 3) {
            return $parts[count($parts) - 3] . ', ' . $parts[count($parts) - 2];
        }
        if (count($parts) === 2) {
            return $parts[0] . ', ' . $parts[1];
        }

        return mb_strlen($raw) > 40 ? mb_substr($raw, 0, 38) . '…' : $raw;
    }
}
