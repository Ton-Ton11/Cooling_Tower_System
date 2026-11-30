<?php

namespace App\Http\Controllers\Technician;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianAnnouncementController extends TechnicianBaseController
{
    public function announcementsIndex(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        $rows = $this->announcementsBaseQuery()->orderByDesc('announcements.created_at')->get();
        \App\Services\AnnouncementReadService::markAsRead((int) $request->user()->user_id, $rows->pluck('id'));

        return response()->json([
            'data' => $this->mapAnnouncements($rows),
        ]);
    }
}
