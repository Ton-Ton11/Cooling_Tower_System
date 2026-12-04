<?php

namespace App\Http\Controllers\ToolsMan;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ToolsManDashboardController extends ToolsManBaseController
{
    public function dashboard(): Response
    {
        return Inertia::render('ToolsMan/Dashboard');
    }

    public function dashboardData(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        $baseQuery = DB::table('inventory_items')
            ->where(function ($q) {
                $q->where('inventory_mode', 'worker')
                  ->orWhereNull('inventory_mode');
            })
            ->where('is_archived', false);

        $lowStockBaseQuery = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(item_type, '')) != 'tool'")
                    ->orWhereRaw("LOWER(COALESCE(tool_subtype, '')) NOT LIKE '%power%'");
            })
            ->whereColumn('quantity_on_hand', '<=', 'reorder_level');

        $stats = [
            'total_items'    => (clone $baseQuery)->count(),
            'low_stock_items' => (clone $lowStockBaseQuery)->count(),
            'total_tools'    => (clone $baseQuery)->where('item_type', 'Tool')->count(),
            'total_materials' => (clone $baseQuery)->where('item_type', 'Material')->count(),
            'announcements'  => \App\Services\AnnouncementReadService::unreadCountForUser((int) $request->user()->user_id, (int) $request->user()->role_id),
        ];

        $recentItems = (clone $baseQuery)
            ->orderByDesc('last_updated')
            ->limit(6)
            ->get();

        $announcements = DB::table('announcements')
            ->join('users as creators', 'creators.user_id', '=', 'announcements.created_by')
            ->select([
                'announcements.id',
                'announcements.title',
                'announcements.message',
                'announcements.created_at',
                DB::raw("TRIM(CONCAT_WS(' ', creators.given_name, creators.middle_name, creators.last_name)) as author_name"),
            ])
            ->orderByDesc('announcements.created_at')
            ->limit(4)
            ->get();

        $lowStockItems = (clone $lowStockBaseQuery)
            ->orderBy('quantity_on_hand')
            ->limit(5)
            ->get();

        $activeStaffUsers = \App\Http\Controllers\UserPresenceController::getStaffPresenceList($request->user());

        return response()->json([
            'stats'        => $stats,
            'recent_items' => $recentItems->map(fn ($item) => [
                'item_id'          => (int) $item->item_id,
                'item_name'        => $item->item_name,
                'item_type'        => $item->item_type,
                'quantity_on_hand' => (int) $item->quantity_on_hand,
                'reorder_level'    => (int) $item->reorder_level,
                'low_stock'        => (int) $item->quantity_on_hand <= (int) $item->reorder_level,
                'unit'             => $item->unit,
                'last_updated'     => $item->last_updated,
            ])->values(),
            'low_stock_items' => $lowStockItems->map(fn ($item) => [
                'item_id'          => (int) $item->item_id,
                'item_name'        => $item->item_name,
                'item_type'        => $item->item_type,
                'quantity_on_hand' => (int) $item->quantity_on_hand,
                'reorder_level'    => (int) $item->reorder_level,
                'unit'             => $item->unit,
            ])->values(),
            'announcements' => $announcements,
            'active_staff_users' => $activeStaffUsers->values(),
        ]);
    }
}
