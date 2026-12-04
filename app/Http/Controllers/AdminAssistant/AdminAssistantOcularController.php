<?php

namespace App\Http\Controllers\AdminAssistant;

use App\Services\OcularInspectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminAssistantOcularController extends AdminAssistantBaseController
{
    protected const UNITS_OF_MEASUREMENT = OcularInspectionService::UNITS_OF_MEASUREMENT;

    protected const SUN_EXPOSURE_LEVELS = OcularInspectionService::SUN_EXPOSURE_LEVELS;

    protected const WINDOW_GLAZING_SIZES = OcularInspectionService::WINDOW_GLAZING_SIZES;

    protected const RECOMMENDED_AC_TYPES = OcularInspectionService::RECOMMENDED_AC_TYPES;

    protected const RECOMMENDED_MOTOR_TYPES = OcularInspectionService::RECOMMENDED_MOTOR_TYPES;

    protected function authorizeOcularStaff(Request $request): void
    {
        abort_unless($request->user() && in_array((int) $request->user()->role_id, [1, 2, 3], true), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeOcularStaff($request);

        $currentUserId = (int) $request->user()->user_id;

        $rows = $this->bookingsBaseQuery()
            ->where(function ($q) {
                $q->where('bookings.service_id', 4)
                    ->orWhere('services.service_name', 'like', '%Ocular%');
            })
            ->orderByDesc('bookings.booking_id')
            ->get();

        $bookingIds = $rows->pluck('booking_id')->map(fn ($id) => (int) $id)->all();

        $roomsByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('ocular_inspection_rooms')) {
            $roomsByBooking = DB::table('ocular_inspection_rooms')
                ->whereIn('booking_id', $bookingIds)
                ->orderBy('room_id')
                ->get()
                ->map(fn ($r) => $this->formatRoom($r))
                ->groupBy('booking_id');
        }

        $recsByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('ocular_inspection_recommendations')) {
            $recsByBooking = DB::table('ocular_inspection_recommendations')
                ->leftJoin('ac_units_inventory', 'ac_units_inventory.ac_unit_id', '=', 'ocular_inspection_recommendations.ac_unit_id')
                ->whereIn('ocular_inspection_recommendations.booking_id', $bookingIds)
                ->orderBy('ocular_inspection_recommendations.recommendation_id')
                ->select([
                    'ocular_inspection_recommendations.*',
                    'ac_units_inventory.serial_number as inv_serial_number',
                    'ac_units_inventory.image_path as inv_image_path',
                    'ac_units_inventory.status as inv_current_status',
                    'ac_units_inventory.horsepower as inv_horsepower',
                    'ac_units_inventory.ac_type as inv_ac_type',
                    'ac_units_inventory.motor_type as inv_motor_type',
                ])
                ->get()
                ->map(fn ($rec) => $this->formatRecommendation($rec))
                ->groupBy('booking_id');
        }

        $ordersByOcular = collect();
        if (! empty($bookingIds) && Schema::hasTable('ac_unit_orders')) {
            $ordersByOcular = $this->unitOrdersCollection()
                ->whereIn('ocular_booking_id', $bookingIds)
                ->groupBy('ocular_booking_id');
        }

        // Latest Tool Checklists for these Ocular Inspection bookings
        $checklistsByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('tool_checklists')) {
            $checklistRows = DB::table('tool_checklists')
                ->leftJoin('users as creator', 'creator.user_id', '=', 'tool_checklists.technician_id')
                ->leftJoin('users as part_approver', 'part_approver.user_id', '=', 'tool_checklists.partially_approved_by')
                ->leftJoin('users as approver', 'approver.user_id', '=', 'tool_checklists.approved_by')
                ->leftJoin('users as part_completer', 'part_completer.user_id', '=', 'tool_checklists.partially_completed_by')
                ->leftJoin('users as completer', 'completer.user_id', '=', 'tool_checklists.completed_by')
                ->whereIn('tool_checklists.booking_id', $bookingIds)
                ->orderByDesc('tool_checklists.checklist_id')
                ->get([
                    'tool_checklists.*',
                    'creator.given_name as creator_given_name',
                    'creator.last_name as creator_last_name',
                    'part_approver.given_name as pa_given_name',
                    'part_approver.last_name as pa_last_name',
                    'approver.given_name as app_given_name',
                    'approver.last_name as app_last_name',
                    'part_completer.given_name as pc_given_name',
                    'part_completer.last_name as pc_last_name',
                    'completer.given_name as comp_given_name',
                    'completer.last_name as comp_last_name',
                ]);

            $clIds = $checklistRows->pluck('checklist_id')->all();
            $itemsByChecklist = collect();
            if (! empty($clIds)) {
                $itemsByChecklist = DB::table('tool_checklist_items')
                    ->leftJoin('inventory_items', 'inventory_items.item_id', '=', 'tool_checklist_items.item_id')
                    ->whereIn('tool_checklist_items.checklist_id', $clIds)
                    ->select([
                        'tool_checklist_items.*',
                        'inventory_items.item_name',
                        'inventory_items.tool_subtype',
                        'inventory_items.serial_number',
                        'inventory_items.unit',
                    ])
                    ->get()
                    ->map(fn ($it) => [
                        'id'                 => (int) $it->id,
                        'checklist_item_id'  => (int) $it->id,
                        'checklist_id'       => (int) $it->checklist_id,
                        'item_id'            => (int) $it->item_id,
                        'item_name'          => $it->item_name ?? 'Tool',
                        'tool_name'          => $it->item_name ?? 'Tool',
                        'item_type'          => $it->item_type,
                        'tool_subtype'       => $it->tool_subtype,
                        'category'           => $it->tool_subtype ?? 'hand_tool',
                        'serial_number'      => $it->serial_number,
                        'unit'               => $it->unit ?? 'pc',
                        'quantity'           => (int) ($it->quantity_approved ?: $it->quantity_requested ?: 1),
                        'quantity_requested' => (int) $it->quantity_requested,
                        'quantity_approved'  => (int) $it->quantity_approved,
                        'status'             => $it->status,
                        'tool_status'        => $it->status,
                        'notes'              => $it->notes,
                    ])
                    ->groupBy('checklist_id');
            }

            $checklistsByBooking = $checklistRows->map(fn ($cl) => [
                'checklist_id'    => (int) $cl->checklist_id,
                'booking_id'      => (int) $cl->booking_id,
                'technician_id'   => $cl->technician_id ? (int) $cl->technician_id : null,
                'technician_name' => trim(($cl->creator_given_name ?? '') . ' ' . ($cl->creator_last_name ?? '')) ?: null,
                'status'          => $cl->status,
                'notes'           => $cl->notes,
                'created_at'      => $cl->created_at,
                'partially_approved_by_name' => trim(($cl->pa_given_name ?? '') . ' ' . ($cl->pa_last_name ?? '')) ?: null,
                'approved_by_name' => trim(($cl->app_given_name ?? '') . ' ' . ($cl->app_last_name ?? '')) ?: null,
                'approved_at'     => $cl->approved_at,
                'partially_completed_by_name' => trim(($cl->pc_given_name ?? '') . ' ' . ($cl->pc_last_name ?? '')) ?: null,
                'completed_by_name' => trim(($cl->comp_given_name ?? '') . ' ' . ($cl->comp_last_name ?? '')) ?: null,
                'completed_at'    => $cl->completed_at,
                'items'           => collect($itemsByChecklist->get($cl->checklist_id, []))->values()->all(),
            ])->groupBy('booking_id');
        }

        $mappedBookings = $this->mapBookings($rows)->map(function (array $b) use ($currentUserId, $roomsByBooking, $recsByBooking, $ordersByOcular, $checklistsByBooking) {
            $personnel = collect($b['ocular_personnel'] ?? []);
            $isAssignedToMe = $personnel->contains(fn ($p) => (int) ($p['user_id'] ?? 0) === $currentUserId);
            $checklists = collect($checklistsByBooking->get($b['booking_id'], []))->values();

            $b['is_assigned_to_me'] = $isAssignedToMe;
            $b['checklist'] = $checklists->first();
            $b['checklists'] = $checklists->all();
            $b['rooms'] = collect($roomsByBooking->get($b['booking_id'], []))->values()->all();
            $b['recommendations'] = collect($recsByBooking->get($b['booking_id'], []))->values()->all();
            $b['orders'] = collect($ordersByOcular->get($b['booking_id'], []))->values()->all();
            $b['technician_ocular_result'] = OcularInspectionService::formatTechnicianOcularResult(
                $b['service_details']['technician_ocular_result'] ?? null
            );
            $b['admin_customer_note'] = $b['service_details']['admin_customer_note'] ?? null;
            $b['admin_customer_attachment_url'] = ! empty($b['service_details']['admin_customer_attachment_path'])
                ? self::formatStorageUrl($b['service_details']['admin_customer_attachment_path'])
                : null;

            return $b;
        })->values();

        // On-hand (Available) & Order-Base AC units in inventory for direct unit selection
        $inventoryUnits = DB::table('ac_units_inventory')
            ->whereIn('status', ['Available', 'Order Base'])
            ->orderBy('brand')
            ->orderBy('horsepower')
            ->orderBy('model')
            ->get()
            ->map(function ($u) {
                $price = $u->selling_price !== null && (float) $u->selling_price > 0
                    ? (float) $u->selling_price
                    : (float) $u->purchase_price;

                return [
                    'ac_unit_id'       => (int) $u->ac_unit_id,
                    'brand'            => $u->brand,
                    'model'            => $u->model,
                    'serial_number'    => $u->serial_number,
                    'horsepower'       => (float) $u->horsepower,
                    'ac_type'          => $this->normalizeRecommendedAcType((string) $u->ac_type),
                    'raw_ac_type'      => $u->ac_type,
                    'motor_type'       => OcularInspectionService::normalizeMotorType($u->motor_type),
                    'status'           => $u->status,
                    'inventory_badge'  => $u->status === 'Order Base' ? 'Order-Base' : 'On-Hand',
                    'selling_price'    => $price,
                    'warranty_period'  => (int) ($u->warranty_period ?? 12),
                    'expected_arrival' => $u->expected_arrival ?? null,
                    'image_path'       => $u->image_path ?? null,
                    'image_url'        => self::formatStorageUrl($u->image_path),
                ];
            })
            ->values();

        $brandPriceRanges = $inventoryUnits
            ->groupBy('brand')
            ->map(function ($group, $brand) {
                $minPrice = (float) $group->min('selling_price');
                $maxPrice = (float) $group->max('selling_price');
                $rangeText = abs($maxPrice - $minPrice) < 0.01
                    ? '₱' . number_format($minPrice, 0)
                    : '₱' . number_format($minPrice, 0) . ' – ₱' . number_format($maxPrice, 0);

                return [
                    'brand'       => $brand,
                    'min_price'   => $minPrice,
                    'max_price'   => $maxPrice,
                    'price_range' => $rangeText,
                    'label'       => "{$brand} ({$rangeText})",
                    'units_count' => $group->count(),
                ];
            })
            ->values();

        return response()->json([
            'data'               => $mappedBookings,
            'inventory_units'    => $inventoryUnits,
            'brand_price_ranges' => $brandPriceRanges,
            'technicians'        => $this->techniciansCollection(),
            'schedule_config'    => \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig(),
        ]);
    }

    /**
     * Step 3: Admin Assistant (or Manager / Super Admin) reviews a customer's AC unit down payment.
     * - approve -> down_payment_status = Approved, order_status = Pending Fulfillment Selection, issues AR receipt, notifies customer
     * - reject  -> down_payment_status = Rejected, order_status = Down Payment Rejected, stores reason, notifies customer
     */
    public function reviewDownPayment(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeOcularStaff($request);

        $order = \App\Models\AcUnitOrder::find($orderId);
        if (! $order) {
            abort(404, 'AC unit order not found.');
        }

        if (! in_array((string) $order->order_status, ['Pending Down Payment Review', 'Down Payment Rejected'], true)
            && $order->down_payment_status === 'Approved'
        ) {
            throw ValidationException::withMessages([
                'order_id' => ["Down payment for Order #{$orderId} has already been approved."],
            ]);
        }

        $rawDecision = strtolower(trim((string) ($request->input('decision') ?? $request->input('action') ?? '')));
        if ($rawDecision === 'approved') {
            $rawDecision = 'approve';
        } elseif ($rawDecision === 'rejected') {
            $rawDecision = 'reject';
        }
        $request->merge(['decision' => $rawDecision]);

        if (! $request->filled('reason') && $request->filled('notes')) {
            $request->merge(['reason' => $request->input('notes')]);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approve', 'reject'])],
            'reason' => [
                Rule::requiredIf(fn () => $rawDecision === 'reject'),
                'nullable',
                'string',
                'min:2',
                'max:500',
            ],
        ]);

        $actor = $request->user();
        $actorId = (int) $actor->user_id;
        $notes = isset($validated['reason']) && trim($validated['reason']) !== ''
            ? trim($validated['reason'])
            : null;

        $arReceipt = null;

        DB::transaction(function () use ($order, $validated, $actor, $actorId, $notes, &$arReceipt) {
            if ($validated['decision'] === 'approve') {
                $order->update([
                    'down_payment_status' => 'Approved',
                    'down_payment_reviewed_by' => $actorId,
                    'down_payment_reviewed_at' => now(),
                    'down_payment_review_notes' => $notes,
                    'order_status' => 'Pending Fulfillment Selection',
                ]);

                if ($order->ocular_booking_id) {
                    DB::table('payment')
                        ->where('booking_id', (int) $order->ocular_booking_id)
                        ->where('payment_type', 'AC Unit Down Payment')
                        ->update([
                            'payment_status' => 'Paid',
                            'updated_at' => now(),
                        ]);
                }

                if ((float) $order->down_payment_amount > 0) {
                    $arReceipt = app(\App\Services\ReceiptService::class)->issueForAcUnitOrder(
                        $order->fresh(),
                        'down_payment',
                        $actor
                    );
                }

                $this->logActivity(
                    $actorId,
                    'AC_UNIT_ORDER_DP_APPROVED',
                    sprintf(
                        'Approved down payment (₱%s) for AC Unit Order #%d — unlocked customer fulfillment selection.',
                        number_format((float) $order->down_payment_amount, 2),
                        $order->order_id
                    )
                );
            } else {
                $order->update([
                    'down_payment_status' => 'Rejected',
                    'down_payment_reviewed_by' => $actorId,
                    'down_payment_reviewed_at' => now(),
                    'down_payment_review_notes' => $notes,
                    'order_status' => 'Down Payment Rejected',
                ]);

                if ($order->ocular_booking_id) {
                    DB::table('payment')
                        ->where('booking_id', (int) $order->ocular_booking_id)
                        ->where('payment_type', 'AC Unit Down Payment')
                        ->update([
                            'payment_status' => 'Rejected',
                            'updated_at' => now(),
                        ]);
                }

                $this->logActivity(
                    $actorId,
                    'AC_UNIT_ORDER_DP_REJECTED',
                    sprintf(
                        'Rejected down payment for AC Unit Order #%d. Reason: %s',
                        $order->order_id,
                        $notes ?? 'Invalid payment proof'
                    )
                );
            }
        });

        $freshOrder = $order->fresh();
        if ($validated['decision'] === 'approve') {
            $this->pushUserNotification(
                (int) $freshOrder->client_id,
                'down_payment_approved',
                'Down Payment Approved',
                "Your down payment for AC Unit Order #{$freshOrder->order_id} was approved. You can now choose Pick Up, Deliver, or Deliver & Install.",
                ['order_id' => (int) $freshOrder->order_id]
            );
        } else {
            $this->pushUserNotification(
                (int) $freshOrder->client_id,
                'down_payment_rejected',
                'Down Payment Needs Correction',
                "Your down payment for AC Unit Order #{$freshOrder->order_id} was rejected: {$notes}. Please resubmit corrected payment details.",
                ['order_id' => (int) $freshOrder->order_id, 'reason' => $notes]
            );
        }

        return response()->json([
            'message' => $validated['decision'] === 'approve'
                ? 'Down payment approved and Acknowledgment Receipt issued. Customer can now choose fulfillment.'
                : 'Down payment rejected. Customer has been notified to resubmit.',
            'data' => $this->unitOrdersCollection()->firstWhere('order_id', (int) $freshOrder->order_id),
            'receipt' => $arReceipt ? app(\App\Services\ReceiptService::class)->formatReceipt($arReceipt, 'staff') : null,
        ]);
    }

    /**
     * Dedicated endpoint for the "AC Unit Orders" tab (Admin Assistant, Manager, Super Admin).
     */
    public function unitOrdersIndex(Request $request): JsonResponse
    {
        $this->authorizeOcularStaff($request);

        $orders = $this->unitOrdersCollection();

        return response()->json([
            'data' => $orders->values(),
            'counts' => [
                'all' => $orders->count(),
                'pending_dp_review' => $orders->where('order_status', 'Pending Down Payment Review')->count(),
                'dp_rejected' => $orders->where('order_status', 'Down Payment Rejected')->count(),
                'pending_fulfillment' => $orders->where('order_status', 'Pending Fulfillment Selection')->count(),
                'awaiting_install' => $orders->where('order_status', 'Awaiting Installation Schedule')->count(),
                'pickup_delivery' => $orders->whereIn('order_status', ['Awaiting Pickup', 'Awaiting Delivery'])->count(),
                'scheduled' => $orders->where('order_status', 'Installation Scheduled')->count(),
                'completed' => $orders->where('order_status', 'Completed')->count(),
            ],
            'technicians' => $this->techniciansCollection(),
            'schedule_config' => \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig(),
        ]);
    }

    /**
     * Undo an accidental Approve DP or Reject decision and revert Order back to Pending Down Payment Review.
     * Allowed only while the order is still in Pending Fulfillment Selection (before customer selects fulfillment)
     * or Down Payment Rejected.
     */
    public function undoDownPaymentReview(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeOcularStaff($request);

        $order = \App\Models\AcUnitOrder::find($orderId);
        if (! $order) {
            abort(404, 'AC unit order not found.');
        }

        $canUndo = in_array((string) $order->order_status, ['Pending Fulfillment Selection', 'Down Payment Rejected'], true)
            && empty($order->fulfillment_type)
            && empty($order->installation_booking_id);

        if (! $canUndo) {
            throw ValidationException::withMessages([
                'order_id' => ["Cannot undo review for Order #{$orderId} in status \"{$order->order_status}\"."],
            ]);
        }

        $actor = $request->user();
        $actorId = (int) $actor->user_id;
        $previousDecision = (string) ($order->down_payment_status ?: $order->order_status);

        DB::transaction(function () use ($order, $actorId, $previousDecision) {
            // Void any active Down Payment AR receipt issued during the undone approval
            if ($previousDecision === 'Approved' && Schema::hasTable('receipts')) {
                $activeArReceipts = \App\Models\Receipt::query()
                    ->where('source_type', \App\Models\Receipt::SOURCE_AC_UNIT_ORDER)
                    ->where('source_id', (int) $order->order_id)
                    ->where('document_kind', \App\Models\Receipt::KIND_ACKNOWLEDGEMENT)
                    ->where('status', '!=', \App\Models\Receipt::STATUS_VOIDED)
                    ->get();

                foreach ($activeArReceipts as $receipt) {
                    if ($receipt->status === \App\Models\Receipt::STATUS_ISSUED) {
                        $receipt->applyVoidRequest($actorId, 'Down payment approval undone by staff.');
                    }
                    if ($receipt->status === \App\Models\Receipt::STATUS_VOID_REQUESTED) {
                        $receipt->applyVoidApproval($actorId);
                    }
                }
            }

            $order->update([
                'down_payment_status' => 'Pending Review',
                'down_payment_reviewed_by' => null,
                'down_payment_reviewed_at' => null,
                'down_payment_review_notes' => null,
                'order_status' => 'Pending Down Payment Review',
            ]);

            if ($order->ocular_booking_id) {
                DB::table('payment')
                    ->where('booking_id', (int) $order->ocular_booking_id)
                    ->where('payment_type', 'AC Unit Down Payment')
                    ->update([
                        'payment_status' => 'Pending Review',
                        'updated_at' => now(),
                    ]);
            }

            $this->logActivity(
                $actorId,
                'AC_UNIT_ORDER_DP_UNDO',
                sprintf(
                    'Undid down payment %s decision for AC Unit Order #%d — reverted to Pending Down Payment Review.',
                    strtolower($previousDecision),
                    $order->order_id
                )
            );
        });

        $this->pushUserNotification(
            (int) $order->client_id,
            'down_payment_review_reopened',
            'Down Payment Review Reopened',
            "Review for AC Unit Order #{$order->order_id} was reopened for re-verification.",
            ['order_id' => (int) $order->order_id]
        );

        return response()->json([
            'message' => "Review undone. Order #{$order->order_id} reverted to Pending Down Payment Review.",
            'data' => $this->unitOrdersCollection()->firstWhere('order_id', (int) $order->order_id),
        ]);
    }

    /**
     * Schedule Deliver & Install booking directly from OcularInspections.jsx / AcUnitOrders.jsx.
     */
    public function scheduleInstallation(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeOcularStaff($request);

        return response()->json($this->handleScheduleUnitOrderInstallationAction($request, $orderId));
    }

    public function storeRoom(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);
        $booking = $this->ensureOcularBookingExists($bookingId, true);

        $validated = $this->validateRoomPayload($request);
        $capacity = $this->calculateCoolingCapacity($validated);

        $roomId = DB::table('ocular_inspection_rooms')->insertGetId([
            'booking_id'                => $bookingId,
            'room_name'                 => $validated['room_name'] ?? null,
            'unit_of_measurement'       => $validated['unit_of_measurement'],
            'room_length'               => $validated['room_length'],
            'room_width'                => $validated['room_width'],
            'ceiling_height'            => $validated['ceiling_height'],
            'room_category'             => $validated['room_category'],
            'sun_exposure_level'        => $validated['sun_exposure_level'],
            'maximum_occupancy'         => (int) $validated['maximum_occupancy'],
            'window_size_glazing'       => $validated['window_size_glazing'],
            'heat_generating_equipment' => (int) $validated['heat_generating_equipment'],
            'estimated_btu'             => $capacity['estimated_btu'],
            'estimated_hp'              => $capacity['estimated_hp'],
            'created_by'                => (int) $request->user()->user_id,
            'created_at'                => now(),
            'updated_at'                => now(),
        ], 'room_id');

        $this->persistCustomerNoteFromRequest($request, $bookingId, $booking);

        $this->logActivity(
            (int) $request->user()->user_id,
            'OCULAR_INSPECTION',
            sprintf('Added inspected room (%s) to Ocular Inspection Booking #%d.', $validated['room_category'], $bookingId)
        );

        $room = DB::table('ocular_inspection_rooms')->where('room_id', $roomId)->first();

        return response()->json([
            'message' => 'Room capacity data saved.',
            'data'    => $this->formatRoom($room),
        ], 201);
    }

    public function updateRoom(Request $request, int $bookingId, int $roomId): JsonResponse
    {
        $this->authorizeRole($request);
        $booking = $this->ensureOcularBookingExists($bookingId, true);

        $existing = DB::table('ocular_inspection_rooms')
            ->where('room_id', $roomId)
            ->where('booking_id', $bookingId)
            ->first();

        if (! $existing) {
            abort(404, 'Room inspection record not found.');
        }

        $validated = $this->validateRoomPayload($request);
        $capacity = $this->calculateCoolingCapacity($validated);

        DB::table('ocular_inspection_rooms')
            ->where('room_id', $roomId)
            ->update([
                'room_name'                 => $validated['room_name'] ?? null,
                'unit_of_measurement'       => $validated['unit_of_measurement'],
                'room_length'               => $validated['room_length'],
                'room_width'                => $validated['room_width'],
                'ceiling_height'            => $validated['ceiling_height'],
                'room_category'             => $validated['room_category'],
                'sun_exposure_level'        => $validated['sun_exposure_level'],
                'maximum_occupancy'         => (int) $validated['maximum_occupancy'],
                'window_size_glazing'       => $validated['window_size_glazing'],
                'heat_generating_equipment' => (int) $validated['heat_generating_equipment'],
                'estimated_btu'             => $capacity['estimated_btu'],
                'estimated_hp'              => $capacity['estimated_hp'],
                'updated_at'                => now(),
            ]);

        $this->persistCustomerNoteFromRequest($request, $bookingId, $booking);

        $room = DB::table('ocular_inspection_rooms')->where('room_id', $roomId)->first();

        return response()->json([
            'message' => 'Room capacity data updated.',
            'data'    => $this->formatRoom($room),
        ]);
    }

    protected function persistCustomerNoteFromRequest(Request $request, int $bookingId, object $booking): void
    {
        if (! $request->has('customer_note') && ! $request->hasFile('customer_attachment')) {
            return;
        }

        $noteValidated = $request->validate([
            'customer_note'       => ['nullable', 'string', 'max:1500'],
            'customer_attachment' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf,doc,docx', 'max:10240'],
        ]);

        $serviceDetails = ! empty($booking->service_details)
            ? (is_string($booking->service_details) ? (json_decode($booking->service_details, true) ?: []) : (array) $booking->service_details)
            : [];

        if ($request->has('customer_note')) {
            $trimmed = trim((string) ($noteValidated['customer_note'] ?? ''));
            $serviceDetails['admin_customer_note'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($request->hasFile('customer_attachment')) {
            $serviceDetails['admin_customer_attachment_path'] = $request
                ->file('customer_attachment')
                ->store('ocular-inspections/notes', 'public');
        }

        DB::table('bookings')
            ->where('booking_id', $bookingId)
            ->update([
                'service_details' => json_encode($serviceDetails),
                'updated_at'      => now(),
            ]);
    }

    public function destroyRoom(Request $request, int $bookingId, int $roomId): JsonResponse
    {
        $this->authorizeRole($request);
        $this->ensureOcularBookingExists($bookingId, true);

        $deleted = DB::table('ocular_inspection_rooms')
            ->where('room_id', $roomId)
            ->where('booking_id', $bookingId)
            ->delete();

        if (! $deleted) {
            abort(404, 'Room inspection record not found.');
        }

        return response()->json([
            'message' => 'Room inspection record removed.',
        ]);
    }

    public function storeRecommendation(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);
        $this->ensureOcularBookingExists($bookingId, true);

        $validated = $this->validateRecommendationPayload($request);
        $payload = $this->buildRecommendationPersistencePayload($request, $validated, null);

        $recId = DB::table('ocular_inspection_recommendations')->insertGetId(array_merge($payload, [
            'booking_id' => $bookingId,
            'status'     => 'Draft',
            'created_by' => (int) $request->user()->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'recommendation_id');

        $this->logActivity(
            (int) $request->user()->user_id,
            'OCULAR_RECOMMENDATION',
            sprintf('Added AC recommendation (%s %.1f HP) for Booking #%d.', $payload['brand_recommendation'], (float) $payload['recommended_capacity'], $bookingId)
        );

        $rec = DB::table('ocular_inspection_recommendations')
            ->leftJoin('ac_units_inventory', 'ac_units_inventory.ac_unit_id', '=', 'ocular_inspection_recommendations.ac_unit_id')
            ->where('ocular_inspection_recommendations.recommendation_id', $recId)
            ->select([
                'ocular_inspection_recommendations.*',
                'ac_units_inventory.serial_number as inv_serial_number',
                'ac_units_inventory.image_path as inv_image_path',
                'ac_units_inventory.status as inv_current_status',
            ])
            ->first();

        return response()->json([
            'message' => 'AC specification recommendation added.',
            'data'    => $this->formatRecommendation($rec),
        ], 201);
    }

    public function updateRecommendation(Request $request, int $bookingId, int $recommendationId): JsonResponse
    {
        $this->authorizeRole($request);
        $this->ensureOcularBookingExists($bookingId, true);

        $existing = DB::table('ocular_inspection_recommendations')
            ->where('recommendation_id', $recommendationId)
            ->where('booking_id', $bookingId)
            ->first();

        if (! $existing) {
            abort(404, 'Recommendation not found.');
        }

        $validated = $this->validateRecommendationPayload($request);
        $payload = $this->buildRecommendationPersistencePayload($request, $validated, $existing);

        DB::table('ocular_inspection_recommendations')
            ->where('recommendation_id', $recommendationId)
            ->update(array_merge($payload, [
                'updated_at' => now(),
            ]));

        $rec = DB::table('ocular_inspection_recommendations')
            ->leftJoin('ac_units_inventory', 'ac_units_inventory.ac_unit_id', '=', 'ocular_inspection_recommendations.ac_unit_id')
            ->where('ocular_inspection_recommendations.recommendation_id', $recommendationId)
            ->select([
                'ocular_inspection_recommendations.*',
                'ac_units_inventory.serial_number as inv_serial_number',
                'ac_units_inventory.image_path as inv_image_path',
                'ac_units_inventory.status as inv_current_status',
            ])
            ->first();

        return response()->json([
            'message' => 'AC specification recommendation updated.',
            'data'    => $this->formatRecommendation($rec),
        ]);
    }

    public function destroyRecommendation(Request $request, int $bookingId, int $recommendationId): JsonResponse
    {
        $this->authorizeRole($request);
        $this->ensureOcularBookingExists($bookingId, true);

        $deleted = DB::table('ocular_inspection_recommendations')
            ->where('recommendation_id', $recommendationId)
            ->where('booking_id', $bookingId)
            ->delete();

        if (! $deleted) {
            abort(404, 'Recommendation not found.');
        }

        return response()->json([
            'message' => 'Recommendation removed.',
        ]);
    }

    public function submitToCustomer(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);
        $booking = $this->ensureOcularBookingExists($bookingId, true);

        $roomsCount = DB::table('ocular_inspection_rooms')
            ->where('booking_id', $bookingId)
            ->count();

        if ($roomsCount < 1) {
            throw ValidationException::withMessages([
                'rooms' => ['Please input at least one room\'s dimensions & thermal load before submitting to the customer.'],
            ]);
        }

        $recsCount = DB::table('ocular_inspection_recommendations')
            ->where('booking_id', $bookingId)
            ->count();

        if ($recsCount < 1) {
            throw ValidationException::withMessages([
                'recommendations' => ['Please add at least one AC unit specification recommendation before submitting to the customer.'],
            ]);
        }

        $serviceDetails = ! empty($booking->service_details)
            ? (is_string($booking->service_details) ? (json_decode($booking->service_details, true) ?: []) : (array) $booking->service_details)
            : [];

        $serviceDetails['is_ocular_inspection'] = true;
        $serviceDetails['inspection_status'] = 'Submitted';
        $serviceDetails['inspection_submitted_at'] = now()->toISOString();
        $serviceDetails['inspection_submitted_by'] = (int) $request->user()->user_id;

        $latestChecklist = Schema::hasTable('tool_checklists')
            ? DB::table('tool_checklists')
                ->where('booking_id', $bookingId)
                ->orderByDesc('checklist_id')
                ->first()
            : null;

        $canCompleteBooking = ! $latestChecklist || $latestChecklist->status === 'Completed';

        DB::transaction(function () use ($bookingId, $booking, $serviceDetails, $canCompleteBooking, $request) {
            DB::table('ocular_inspection_recommendations')
                ->where('booking_id', $bookingId)
                ->update([
                    'status'     => 'Submitted',
                    'updated_at' => now(),
                ]);

            $bookingUpdate = [
                'service_details' => json_encode($serviceDetails),
                'updated_at'      => now(),
            ];

            if ($canCompleteBooking && in_array($booking->booking_status, ['Approved', 'In-Progress'], true)) {
                $bookingUpdate['booking_status'] = 'Completed';
                $bookingUpdate['service_order_status'] = 'Completed';
            } elseif ($booking->booking_status === 'Completed') {
                $bookingUpdate['service_order_status'] = 'Completed';
            } elseif (! in_array($booking->service_order_status ?? '', ['Completed', 'Results Ready'], true)) {
                $bookingUpdate['service_order_status'] = 'Results Ready';
            }

            DB::table('bookings')->where('booking_id', $bookingId)->update($bookingUpdate);

            if (($bookingUpdate['booking_status'] ?? $booking->booking_status) === 'Completed' && Schema::hasTable('schedule')) {
                DB::table('schedule')
                    ->where('scheduled_booking_id', $bookingId)
                    ->delete();
            }

            $this->logActivity(
                (int) $request->user()->user_id,
                'OCULAR_SUBMITTED',
                sprintf('Submitted Ocular Inspection results and AC recommendations to customer for Booking #%d.', $bookingId)
            );
        });

        return response()->json([
            'message'           => 'Inspection results and AC unit recommendations submitted to the customer.',
            'inspection_status' => 'Submitted',
        ]);
    }

    protected function ensureOcularBookingExists(int $bookingId, bool $requireApproved = false): object
    {
        $booking = DB::table('bookings')
            ->leftJoin('services', 'services.service_id', '=', 'bookings.service_id')
            ->where('bookings.booking_id', $bookingId)
            ->select(['bookings.*', 'services.service_name'])
            ->first();

        if (! $booking) {
            abort(404, 'Booking not found.');
        }

        if ($requireApproved && strtolower($booking->booking_status ?? '') === 'pending') {
            abort(422, 'Ocular inspection cannot be managed while booking is pending approval.');
        }

        return $booking;
    }

    protected function validateRoomPayload(Request $request): array
    {
        return $request->validate(OcularInspectionService::roomValidationRules());
    }

    protected function validateRecommendationPayload(Request $request): array
    {
        return $request->validate([
            'room_id'                   => ['nullable', 'integer'],
            'ac_unit_id'                => ['nullable', 'integer', 'exists:ac_units_inventory,ac_unit_id'],
            'recommended_capacity'      => ['required_without:ac_unit_id', 'nullable', 'numeric', 'min:0.5', 'max:20'],
            'recommended_ac_type'       => ['required_without:ac_unit_id', 'nullable', 'string', Rule::in(self::RECOMMENDED_AC_TYPES)],
            'motor_type_recommendation' => ['required_without:ac_unit_id', 'nullable', 'string', Rule::in(self::RECOMMENDED_MOTOR_TYPES)],
            'brand_recommendation'      => ['required_without:ac_unit_id', 'nullable', 'string', 'max:120'],
            'price_range_label'         => ['nullable', 'string', 'max:160'],
            'price_min'                 => ['nullable', 'numeric', 'min:0'],
            'price_max'                 => ['nullable', 'numeric', 'min:0'],
            'model'                     => ['nullable', 'string', 'max:150'],
            'model_recommendation'      => ['nullable', 'string', 'max:150'],
            'unit_status'               => ['nullable', 'string', 'max:40'],
            'unit_price'                => ['nullable', 'numeric', 'min:0'],
            'notes'                     => ['nullable', 'string', 'max:1000'],
            'unit_image'                => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ]);
    }

    protected function buildRecommendationPersistencePayload(Request $request, array $validated, ?object $existing): array
    {
        $acUnit = null;
        if (! empty($validated['ac_unit_id'])) {
            $acUnit = DB::table('ac_units_inventory')
                ->where('ac_unit_id', (int) $validated['ac_unit_id'])
                ->first();
        }

        $unitImagePath = $existing?->unit_image_path ?? ($acUnit?->image_path ?? null);
        if ($request->hasFile('unit_image')) {
            $unitImagePath = $request->file('unit_image')->store('ac_units', 'public');
            if ($acUnit) {
                DB::table('ac_units_inventory')
                    ->where('ac_unit_id', (int) $acUnit->ac_unit_id)
                    ->update([
                        'image_path' => $unitImagePath,
                        'updated_at' => now(),
                    ]);
            }
        }

        $unitPrice = isset($validated['unit_price']) && $validated['unit_price'] !== null && $validated['unit_price'] !== ''
            ? (float) $validated['unit_price']
            : ($acUnit ? (float) ($acUnit->selling_price ?? $acUnit->purchase_price ?? 0) : null);

        $inventoryStatus = $acUnit
            ? ($acUnit->status === 'Order Base' ? 'Order-Base' : 'On-Hand')
            : (! empty($validated['unit_status'])
                ? (stripos($validated['unit_status'], 'order') !== false ? 'Order-Base' : 'On-Hand')
                : ($existing?->inventory_status ?? 'On-Hand'));

        $resolvedModel = $validated['model']
            ?? $validated['model_recommendation']
            ?? ($acUnit?->model ?? ($existing?->model ?? null));

        $resolvedCapacity = isset($validated['recommended_capacity']) && $validated['recommended_capacity'] !== null && $validated['recommended_capacity'] !== ''
            ? (float) $validated['recommended_capacity']
            : (float) ($acUnit?->horsepower ?? 1.5);

        $resolvedAcType = ! empty($validated['recommended_ac_type'])
            ? $validated['recommended_ac_type']
            : $this->normalizeRecommendedAcType((string) ($acUnit?->ac_type ?? 'Wall-Mounted Split'));

        $resolvedMotor = ! empty($validated['motor_type_recommendation'])
            ? $validated['motor_type_recommendation']
            : OcularInspectionService::normalizeMotorType($acUnit?->motor_type ?? 'Inverter');

        $resolvedBrand = trim((string) ($validated['brand_recommendation'] ?? ($acUnit?->brand ?? '')));

        $priceRangeLabel = $validated['price_range_label'] ?? null;
        if (empty($priceRangeLabel) && isset($validated['price_min'], $validated['price_max']) && $validated['price_min'] !== '' && $validated['price_max'] !== '') {
            $minP = (float) $validated['price_min'];
            $maxP = (float) $validated['price_max'];
            $priceRangeLabel = abs($maxP - $minP) < 0.01
                ? '₱' . number_format($minP, 0)
                : '₱' . number_format($minP, 0) . ' – ₱' . number_format($maxP, 0);
        }

        return [
            'room_id'                   => ! empty($validated['room_id']) ? (int) $validated['room_id'] : null,
            'ac_unit_id'                => $acUnit ? (int) $acUnit->ac_unit_id : null,
            'recommended_capacity'      => $resolvedCapacity,
            'recommended_ac_type'       => $resolvedAcType,
            'motor_type_recommendation' => $resolvedMotor,
            'brand_recommendation'      => $resolvedBrand,
            'price_range_label'         => $priceRangeLabel,
            'model'                     => $resolvedModel,
            'inventory_status'          => $inventoryStatus,
            'unit_price'                => $unitPrice,
            'unit_image_path'           => $unitImagePath,
            'notes'                     => $validated['notes'] ?? null,
        ];
    }

    protected function calculateCoolingCapacity(array $room): array
    {
        return OcularInspectionService::calculateCoolingCapacity($room);
    }

    protected function normalizeRecommendedAcType(string $rawType): string
    {
        return OcularInspectionService::normalizeRecommendedAcType($rawType);
    }

    protected function formatRoom(object $r): array
    {
        return OcularInspectionService::formatRoom($r);
    }

    protected function formatRecommendation(object $rec): array
    {
        return OcularInspectionService::formatRecommendation($rec);
    }
}

