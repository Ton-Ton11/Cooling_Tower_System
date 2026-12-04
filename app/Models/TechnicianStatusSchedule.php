<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TechnicianStatusSchedule extends Model
{
    use HasFactory;

    public const STATUS_LEAVE = 'Leave';
    public const STATUS_VACATION = 'Vacation';
    public const STATUS_SUSPENDED = 'Suspended';
    public const STATUS_ABSENT = 'Absent';

    public const ALLOWED_STATUSES = [
        self::STATUS_LEAVE,
        self::STATUS_VACATION,
        self::STATUS_SUSPENDED,
        self::STATUS_ABSENT,
    ];

    protected $table = 'technician_status_schedules';

    protected $fillable = [
        'technician_id',
        'status',
        'start_date',
        'end_date',
        'reason',
        'set_by',
        'is_active',
    ];

    protected $casts = [
        'id' => 'integer',
        'technician_id' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'set_by' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id', 'user_id');
    }

    public function setter()
    {
        return $this->belongsTo(User::class, 'set_by', 'user_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCoveringDate(Builder $query, string $dateYmd): Builder
    {
        return $query->active()
            ->whereDate('start_date', '<=', $dateYmd)
            ->where(function (Builder $q) use ($dateYmd) {
                $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $dateYmd);
            });
    }

    public function scopeOverlappingRange(Builder $query, string $rangeStartYmd, ?string $rangeEndYmd): Builder
    {
        return $query->active()
            ->when($rangeEndYmd !== null, function (Builder $q) use ($rangeEndYmd) {
                $q->whereDate('start_date', '<=', $rangeEndYmd);
            })
            ->where(function (Builder $q) use ($rangeStartYmd) {
                $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $rangeStartYmd);
            });
    }

    public function coversDate(string $dateYmd): bool
    {
        if (! $this->is_active || ! $this->start_date) {
            return false;
        }
        $startStr = $this->start_date instanceof Carbon
            ? $this->start_date->toDateString()
            : Carbon::parse($this->start_date)->toDateString();
        if ($dateYmd < $startStr) {
            return false;
        }
        if ($this->end_date === null) {
            return true;
        }
        $endStr = $this->end_date instanceof Carbon
            ? $this->end_date->toDateString()
            : Carbon::parse($this->end_date)->toDateString();

        return $dateYmd <= $endStr;
    }

    public function getDurationDaysAttribute(): ?int
    {
        if (! $this->start_date || ! $this->end_date) {
            return null;
        }
        $start = $this->start_date instanceof Carbon
            ? $this->start_date->copy()->startOfDay()
            : Carbon::parse($this->start_date)->startOfDay();
        $end = $this->end_date instanceof Carbon
            ? $this->end_date->copy()->startOfDay()
            : Carbon::parse($this->end_date)->startOfDay();

        return max(1, (int) $start->diffInDays($end) + 1);
    }

    public function toSummaryArray(): array
    {
        $startStr = $this->start_date ? Carbon::parse($this->start_date)->toDateString() : null;
        $endStr = $this->end_date ? Carbon::parse($this->end_date)->toDateString() : null;

        return [
            'id' => (int) $this->id,
            'technician_id' => (int) $this->technician_id,
            'status' => (string) $this->status,
            'start_date' => $startStr,
            'end_date' => $endStr,
            'duration_days' => $this->duration_days,
            'reason' => $this->reason,
            'set_by' => $this->set_by ? (int) $this->set_by : null,
            'is_active' => (bool) $this->is_active,
        ];
    }

    /**
     * Return [technician_id => summary array] for all technicians with an active status on $dateYmd.
     */
    public static function mapUnavailableOnDate(string $dateYmd): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('technician_status_schedules')) {
            return [];
        }

        $rows = self::query()
            ->coveringDate($dateYmd)
            ->orderByDesc('id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $tid = (int) $row->technician_id;
            if (! isset($map[$tid])) {
                $map[$tid] = $row->toSummaryArray();
            }
        }

        return $map;
    }
}
