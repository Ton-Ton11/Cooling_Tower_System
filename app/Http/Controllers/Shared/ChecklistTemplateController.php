<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChecklistTemplateController extends Controller
{
    /**
     * List checklist templates along with metadata options (services, unit types, live worker inventory).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! in_array((int) $user->role_id, [1, 2, 3, 4], true)) {
            abort(403, 'Unauthorized access to checklist templates.');
        }

        $includeArchived = $request->boolean('include_archived', true);

        $query = ChecklistTemplate::with([
            'service:service_id,service_name,category',
            'creator:user_id,given_name,last_name',
            'unitTypes:id,name,code,is_active',
            'items.inventoryItem:item_id,item_name,item_type,inventory_mode,tool_subtype,serial_number,quantity_on_hand,initial_stock,reorder_level,unit,status,sub_category,is_archived',
        ])->orderByDesc('is_active')->orderByDesc('updated_at');

        if (! $includeArchived) {
            $query->where('is_active', true)->whereNull('archived_at');
        }

        if ($serviceId = $request->integer('service_id')) {
            $query->where('service_id', $serviceId);
        }

        $templates = $query->get()->map(fn (ChecklistTemplate $t) => $this->formatTemplate($t))->values();

        $services = DB::table('services')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('service_name')
            ->get(['service_id', 'service_name', 'category']);

        $unitTypes = DB::table('unit_types')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $workerInventory = $this->getWorkerInventoryCatalog();

        return response()->json([
            'data' => $templates,
            'services' => $services,
            'unit_types' => $unitTypes,
            'worker_inventory' => $workerInventory,
        ]);
    }

    /**
     * Create a new checklist template (Tools Man & Super Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizeTemplateManager($request);

        $validated = $this->validateTemplatePayload($request);
        $resolvedItems = $this->resolveAndValidateWorkerItems($validated['items']);
        $unitTypeIds = array_values(array_unique(array_map('intval', $validated['unit_type_ids'])));

        $template = DB::transaction(function () use ($validated, $unitTypeIds, $resolvedItems, $user) {
            $template = ChecklistTemplate::create([
                'name' => trim($validated['name']),
                'service_id' => (int) $validated['service_id'],
                'created_by' => (int) $user->user_id,
                'is_active' => true,
                'archived_at' => null,
            ]);

            $template->unitTypes()->sync($unitTypeIds);

            foreach ($resolvedItems as $item) {
                ChecklistTemplateItem::create([
                    'checklist_template_id' => $template->id,
                    'inventory_item_id' => $item['inventory_item_id'],
                    'category' => $item['category'],
                    'default_quantity' => $item['default_quantity'],
                ]);
            }

            return $template;
        });

        DB::table('activity_logs')->insert([
            'user_id' => (int) $user->user_id,
            'action_type' => 'CREATE',
            'description' => sprintf('Created checklist template "%s" (#%d).', $template->name, $template->id),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Checklist template created successfully.',
            'data' => $this->formatTemplate($template->fresh([
                'service',
                'creator',
                'unitTypes',
                'items.inventoryItem',
            ])),
        ], 201);
    }

    /**
     * Update an existing checklist template (Tools Man & Super Admin).
     */
    public function update(Request $request, int $templateId): JsonResponse
    {
        $user = $this->authorizeTemplateManager($request);

        $template = ChecklistTemplate::findOrFail($templateId);
        $validated = $this->validateTemplatePayload($request);
        $resolvedItems = $this->resolveAndValidateWorkerItems($validated['items']);
        $unitTypeIds = array_values(array_unique(array_map('intval', $validated['unit_type_ids'])));

        DB::transaction(function () use ($template, $validated, $unitTypeIds, $resolvedItems) {
            $template->update([
                'name' => trim($validated['name']),
                'service_id' => (int) $validated['service_id'],
            ]);

            $template->unitTypes()->sync($unitTypeIds);

            $template->items()->delete();
            foreach ($resolvedItems as $item) {
                ChecklistTemplateItem::create([
                    'checklist_template_id' => $template->id,
                    'inventory_item_id' => $item['inventory_item_id'],
                    'category' => $item['category'],
                    'default_quantity' => $item['default_quantity'],
                ]);
            }
        });

        DB::table('activity_logs')->insert([
            'user_id' => (int) $user->user_id,
            'action_type' => 'UPDATE',
            'description' => sprintf('Updated checklist template "%s" (#%d).', $template->name, $template->id),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Checklist template updated successfully.',
            'data' => $this->formatTemplate($template->fresh([
                'service',
                'creator',
                'unitTypes',
                'items.inventoryItem',
            ])),
        ]);
    }

    /**
     * Archive a checklist template (soft deactivate).
     */
    public function archive(Request $request, int $templateId): JsonResponse
    {
        $user = $this->authorizeTemplateManager($request);
        $template = ChecklistTemplate::findOrFail($templateId);

        $template->update([
            'is_active' => false,
            'archived_at' => now(),
        ]);

        DB::table('activity_logs')->insert([
            'user_id' => (int) $user->user_id,
            'action_type' => 'ARCHIVE',
            'description' => sprintf('Archived checklist template "%s" (#%d).', $template->name, $template->id),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Checklist template archived.',
            'data' => $this->formatTemplate($template->fresh([
                'service',
                'creator',
                'unitTypes',
                'items.inventoryItem',
            ])),
        ]);
    }

    /**
     * Restore an archived checklist template.
     */
    public function restore(Request $request, int $templateId): JsonResponse
    {
        $user = $this->authorizeTemplateManager($request);
        $template = ChecklistTemplate::findOrFail($templateId);

        $template->update([
            'is_active' => true,
            'archived_at' => null,
        ]);

        DB::table('activity_logs')->insert([
            'user_id' => (int) $user->user_id,
            'action_type' => 'RESTORE',
            'description' => sprintf('Restored checklist template "%s" (#%d).', $template->name, $template->id),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Checklist template restored.',
            'data' => $this->formatTemplate($template->fresh([
                'service',
                'creator',
                'unitTypes',
                'items.inventoryItem',
            ])),
        ]);
    }

    /**
     * Permanently delete a checklist template.
     */
    public function destroy(Request $request, int $templateId): JsonResponse
    {
        $user = $this->authorizeTemplateManager($request);
        $template = ChecklistTemplate::findOrFail($templateId);
        $name = $template->name;

        $template->delete();

        DB::table('activity_logs')->insert([
            'user_id' => (int) $user->user_id,
            'action_type' => 'ARCHIVE',
            'description' => sprintf('Deleted checklist template "%s" (#%d).', $name, $templateId),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Checklist template deleted.',
        ]);
    }

    /**
     * Match active checklist templates to a booking's service & AC unit type(s).
     */
    public function matchingForBooking(Request $request, int $bookingId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! in_array((int) $user->role_id, [1, 2, 3, 4, 5, 7], true)) {
            abort(403, 'Unauthorized.');
        }

        $booking = Booking::with('service')->findOrFail($bookingId);
        $bookingUnitTypes = $this->extractBookingUnitTypes($booking);
        $bookingUnitKeys = array_values(array_unique(array_filter(array_map(
            fn (string $label) => self::normalizeUnitTypeKey($label),
            $bookingUnitTypes
        ))));

        $templates = ChecklistTemplate::with([
            'service:service_id,service_name,category',
            'creator:user_id,given_name,last_name',
            'unitTypes:id,name,code,is_active',
            'items.inventoryItem:item_id,item_name,item_type,inventory_mode,tool_subtype,serial_number,quantity_on_hand,initial_stock,reorder_level,unit,status,sub_category,is_archived',
        ])
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderByDesc('updated_at')
            ->get();

        $recommended = [];
        $other = [];

        foreach ($templates as $template) {
            $formatted = $this->formatTemplate($template);
            $sameService = (int) $template->service_id === (int) $booking->service_id;
            $matchedNames = [];

            if (empty($bookingUnitKeys)) {
                $unitMatch = true;
                $matchScore = 1;
            } else {
                foreach ($template->unitTypes as $ut) {
                    $utNameKey = self::normalizeUnitTypeKey((string) $ut->name);
                    $utCodeKey = self::normalizeUnitTypeKey((string) $ut->code);
                    if (
                        in_array($utNameKey, $bookingUnitKeys, true)
                        || in_array($utCodeKey, $bookingUnitKeys, true)
                    ) {
                        $matchedNames[] = $ut->name;
                    }
                }
                $unitMatch = count($matchedNames) > 0;
                $matchScore = count($matchedNames);
            }

            $isRecommended = $sameService && $unitMatch;
            $formatted['is_recommended'] = $isRecommended;
            $formatted['same_service'] = $sameService;
            $formatted['matched_unit_types'] = $matchedNames;
            $formatted['match_score'] = $matchScore;

            if ($isRecommended) {
                $recommended[] = $formatted;
            } else {
                $other[] = $formatted;
            }
        }

        usort($recommended, fn (array $a, array $b) => ($b['match_score'] <=> $a['match_score']) ?: ($b['id'] <=> $a['id']));
        usort($other, fn (array $a, array $b) => (($b['same_service'] ? 1 : 0) <=> ($a['same_service'] ? 1 : 0))
            ?: ($b['match_score'] <=> $a['match_score'])
            ?: ($b['id'] <=> $a['id']));

        return response()->json([
            'booking_id' => (int) $booking->booking_id,
            'service_id' => (int) $booking->service_id,
            'service_name' => $booking->service?->service_name ?? 'Aircon Service',
            'booking_unit_types' => $bookingUnitTypes,
            'recommended' => array_values($recommended),
            'other_templates' => array_values($other),
        ]);
    }

    /**
     * Extract human-readable AC unit type labels from a booking's units_data or customer_unit_details.
     */
    protected function extractBookingUnitTypes(Booking $booking): array
    {
        $labels = [];
        $units = is_array($booking->units_data) ? $booking->units_data : [];

        foreach ($units as $u) {
            if (is_array($u) && ! empty($u['unit_type'])) {
                $labels[] = trim((string) $u['unit_type']);
            } elseif (is_array($u) && ! empty($u['ac_type'])) {
                $labels[] = trim((string) $u['ac_type']);
            }
        }

        if (empty($labels) && $booking->unit_detail_id) {
            $acType = DB::table('customer_unit_details')
                ->where('unit_detail_id', $booking->unit_detail_id)
                ->value('ac_type');
            if ($acType) {
                $labels[] = trim((string) $acType);
            }
        }

        return array_values(array_unique(array_filter($labels)));
    }

    /**
     * Canonicalize AC unit type strings across unit_types catalog and customer booking labels.
     */
    public static function normalizeUnitTypeKey(string $raw): string
    {
        $lower = strtolower(trim($raw));
        if ($lower === '') {
            return '';
        }
        if (str_contains($lower, 'multi-split') || str_contains($lower, 'multisplit')) {
            return 'multi_split';
        }
        if (str_contains($lower, 'split')) {
            return 'split';
        }
        if (str_contains($lower, 'window')) {
            return 'window';
        }
        if (str_contains($lower, 'cassette')) {
            return 'cassette';
        }
        if (str_contains($lower, 'floor')) {
            return 'floor_mounted';
        }
        if (str_contains($lower, 'suspended')) {
            return 'ceiling_suspended';
        }
        if (str_contains($lower, 'duct') || str_contains($lower, 'conceal')) {
            return 'ducted';
        }
        if (str_contains($lower, 'central') || str_contains($lower, 'package')) {
            return 'central';
        }
        if (str_contains($lower, 'vrf') || str_contains($lower, 'vrv')) {
            return 'vrf';
        }
        if (str_contains($lower, 'portable')) {
            return 'portable';
        }

        return preg_replace('/[^a-z0-9]+/', '_', $lower) ?: $lower;
    }

    protected function authorizeTemplateManager(Request $request)
    {
        $user = $request->user();
        if (! $user || ! in_array((int) $user->role_id, [1, 4], true)) {
            abort(403, 'Only Tools Man and Super Admin can manage checklist templates.');
        }

        return $user;
    }

    protected function validateTemplatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'service_id' => ['required', 'integer', 'exists:services,service_id'],
            'unit_type_ids' => ['required', 'array', 'min:1'],
            'unit_type_ids.*' => ['required', 'integer', 'exists:unit_types,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,item_id'],
            'items.*.default_quantity' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /**
     * Strictly validate that every template item exists in Worker's Inventory and is currently available.
     */
    protected function resolveAndValidateWorkerItems(array $items): array
    {
        $deduped = [];
        foreach ($items as $row) {
            $id = (int) $row['inventory_item_id'];
            $qty = max(1, (int) ($row['default_quantity'] ?? 1));
            $deduped[$id] = isset($deduped[$id]) ? $deduped[$id] + $qty : $qty;
        }

        $inventoryRows = DB::table('inventory_items')
            ->whereIn('item_id', array_keys($deduped))
            ->get()
            ->keyBy('item_id');

        $resolved = [];
        foreach ($deduped as $itemId => $qty) {
            $inv = $inventoryRows->get($itemId);
            if (! $inv) {
                throw ValidationException::withMessages([
                    'items' => ["Inventory item #{$itemId} was not found."],
                ]);
            }

            if ((bool) ($inv->is_archived ?? false)) {
                throw ValidationException::withMessages([
                    'items' => ["Item '{$inv->item_name}' is archived and cannot be included in a template."],
                ]);
            }

            if (strtolower((string) ($inv->inventory_mode ?? 'worker')) === 'sale') {
                throw ValidationException::withMessages([
                    'items' => ["Item '{$inv->item_name}' belongs to the customer sale catalog, not Worker's Inventory."],
                ]);
            }

            if (! in_array($inv->item_type, ['Tool', 'Material'], true)) {
                throw ValidationException::withMessages([
                    'items' => ["Item '{$inv->item_name}' is not a worker tool or material."],
                ]);
            }

            [$isAvailable, $reason] = self::evaluateInventoryAvailability($inv);
            if (! $isAvailable) {
                throw ValidationException::withMessages([
                    'items' => ["Item '{$inv->item_name}' is currently unavailable ({$reason}) and cannot be selected."],
                ]);
            }

            $category = self::resolveInventoryCategory($inv);
            $effectiveQty = $category === ChecklistTemplateItem::CATEGORY_POWER_TOOL ? 1 : $qty;

            if ($effectiveQty > (int) $inv->quantity_on_hand) {
                throw ValidationException::withMessages([
                    'items' => [
                        sprintf(
                            "Default quantity for '%s' (%d) exceeds available worker stock (%d %s).",
                            $inv->item_name,
                            $effectiveQty,
                            (int) $inv->quantity_on_hand,
                            $inv->unit ?: 'pcs'
                        ),
                    ],
                ]);
            }

            $resolved[] = [
                'inventory_item_id' => $itemId,
                'category' => $category,
                'default_quantity' => $effectiveQty,
            ];
        }

        return $resolved;
    }

    public static function resolveInventoryCategory(object $inv): string
    {
        $isTool = strtolower((string) ($inv->item_type ?? '')) === 'tool';
        if (! $isTool) {
            return ChecklistTemplateItem::CATEGORY_MATERIAL;
        }
        $subtype = strtolower((string) ($inv->tool_subtype ?? ''));

        return str_contains($subtype, 'power')
            ? ChecklistTemplateItem::CATEGORY_POWER_TOOL
            : ChecklistTemplateItem::CATEGORY_HAND_TOOL;
    }

    /**
     * @return array{0: bool, 1: string|null}
     */
    public static function evaluateInventoryAvailability(object $inv): array
    {
        if ((bool) ($inv->is_archived ?? false)) {
            return [false, 'Archived'];
        }
        if (strtolower((string) ($inv->inventory_mode ?? 'worker')) === 'sale') {
            return [false, 'Sale Item'];
        }

        $isTool = strtolower((string) ($inv->item_type ?? '')) === 'tool';
        $statusLower = strtolower((string) ($inv->status ?? 'available'));
        $onHand = (int) ($inv->quantity_on_hand ?? 0);

        if ($statusLower === 'lost') {
            return [false, 'Lost'];
        }
        if (in_array($statusLower, ['damaged', 'broken'], true)) {
            return [false, 'Damaged'];
        }
        if ($statusLower === 'lost/damaged') {
            return [false, 'Lost / Damaged'];
        }
        if ($statusLower === 'borrowed') {
            return [false, 'Checked Out'];
        }
        if ($onHand <= 0) {
            $isPower = $isTool && str_contains(strtolower((string) ($inv->tool_subtype ?? '')), 'power');

            return [false, $isPower ? 'Checked Out' : 'Out of Stock'];
        }

        return [true, null];
    }

    protected function getWorkerInventoryCatalog(): array
    {
        $items = DB::table('inventory_items')
            ->where(function ($query) {
                $query->whereNull('inventory_mode')
                    ->orWhere('inventory_mode', 'worker');
            })
            ->whereIn('item_type', ['Tool', 'Material'])
            ->where('is_archived', false)
            ->orderBy('item_type')
            ->orderBy('item_name')
            ->get([
                'item_id',
                'item_name',
                'item_type',
                'inventory_mode',
                'tool_subtype',
                'serial_number',
                'quantity_on_hand',
                'initial_stock',
                'reorder_level',
                'unit',
                'status',
                'sub_category',
                'is_archived',
            ]);

        return $items->map(function ($item) {
            [$isAvailable, $unavailableReason] = self::evaluateInventoryAvailability($item);
            $category = self::resolveInventoryCategory($item);

            return [
                'item_id' => (int) $item->item_id,
                'inventory_item_id' => (int) $item->item_id,
                'item_name' => $item->item_name,
                'item_type' => $item->item_type,
                'tool_subtype' => $category === 'power_tool' ? 'power' : ($category === 'hand_tool' ? 'hand' : null),
                'category' => $category,
                'category_group' => $category,
                'serial_number' => $item->serial_number,
                'quantity_on_hand' => (int) $item->quantity_on_hand,
                'unit' => $item->unit ?: 'pcs',
                'status' => $item->status ?: 'Available',
                'sub_category' => $item->sub_category,
                'is_available' => $isAvailable,
                'unavailable_reason' => $unavailableReason,
            ];
        })->values()->all();
    }

    protected function formatTemplate(ChecklistTemplate $template): array
    {
        $items = $template->items->map(function (ChecklistTemplateItem $tplItem) {
            $inv = $tplItem->inventoryItem;
            [$isAvailable, $unavailableReason] = $inv
                ? self::evaluateInventoryAvailability($inv)
                : [false, 'Missing'];
            $category = $inv ? self::resolveInventoryCategory($inv) : $tplItem->category;

            return [
                'id' => (int) $tplItem->id,
                'inventory_item_id' => (int) $tplItem->inventory_item_id,
                'item_id' => (int) $tplItem->inventory_item_id,
                'item_name' => $inv?->item_name ?? "Item #{$tplItem->inventory_item_id}",
                'item_type' => $inv?->item_type ?? ($category === 'material' ? 'Material' : 'Tool'),
                'tool_subtype' => $category === 'power_tool' ? 'power' : ($category === 'hand_tool' ? 'hand' : null),
                'category' => $category,
                'category_group' => $category,
                'default_quantity' => (int) ($tplItem->default_quantity ?: 1),
                'unit' => $inv?->unit ?: 'pcs',
                'serial_number' => $inv?->serial_number,
                'sub_category' => $inv?->sub_category,
                'quantity_on_hand' => (int) ($inv?->quantity_on_hand ?? 0),
                'status' => $inv?->status ?? 'Unavailable',
                'is_available' => $isAvailable,
                'unavailable_reason' => $unavailableReason,
            ];
        })->values();

        $materialsCount = $items->where('category', ChecklistTemplateItem::CATEGORY_MATERIAL)->count();
        $handToolsCount = $items->where('category', ChecklistTemplateItem::CATEGORY_HAND_TOOL)->count();
        $powerToolsCount = $items->where('category', ChecklistTemplateItem::CATEGORY_POWER_TOOL)->count();
        $unavailableCount = $items->where('is_available', false)->count();

        return [
            'id' => (int) $template->id,
            'name' => $template->name,
            'service_id' => (int) $template->service_id,
            'service_name' => $template->service?->service_name ?? 'Service',
            'created_by' => $template->created_by ? (int) $template->created_by : null,
            'created_by_name' => $template->creator ? $template->creator->name : null,
            'is_active' => (bool) $template->is_active,
            'archived_at' => $template->archived_at?->toISOString(),
            'created_at' => $template->created_at?->toISOString(),
            'updated_at' => $template->updated_at?->toISOString(),
            'unit_types' => $template->unitTypes->map(fn ($ut) => [
                'id' => (int) $ut->id,
                'name' => $ut->name,
                'code' => $ut->code,
            ])->values()->all(),
            'unit_type_ids' => $template->unitTypes->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'items' => $items->all(),
            'items_count' => $items->count(),
            'materials_count' => $materialsCount,
            'hand_tools_count' => $handToolsCount,
            'power_tools_count' => $powerToolsCount,
            'unavailable_items_count' => $unavailableCount,
        ];
    }
}
