<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AnnouncementReadService
{
    /**
     * Count announcements visible to the user that have not yet been marked as read.
     */
    public static function unreadCountForUser(int $userId, int $roleId): int
    {
        if (! Schema::hasTable('announcements')) {
            return 0;
        }

        $query = DB::table('announcements');

        if ($roleId === 6) {
            $query->where(function ($q) {
                $q->whereNull('announcements.target_role_id')
                    ->orWhere('announcements.target_role_id', 6);
            });
        }

        if ($userId > 0 && Schema::hasTable('announcement_reads')) {
            $query->whereNotExists(function ($sub) use ($userId) {
                $sub->select(DB::raw(1))
                    ->from('announcement_reads')
                    ->whereColumn('announcement_reads.announcement_id', 'announcements.id')
                    ->where('announcement_reads.user_id', $userId);
            });
        }

        return (int) $query->count();
    }

    /**
     * Mark the given announcement IDs as read for the specified user.
     */
    public static function markAsRead(int $userId, iterable $announcementIds): void
    {
        if ($userId <= 0 || ! Schema::hasTable('announcement_reads')) {
            return;
        }

        $ids = collect($announcementIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $now = now();
        $rows = $ids->map(fn (int $id) => [
            'announcement_id' => $id,
            'user_id'         => $userId,
            'read_at'         => $now,
        ])->all();

        DB::table('announcement_reads')->upsert(
            $rows,
            ['announcement_id', 'user_id'],
            ['read_at']
        );
    }
}
