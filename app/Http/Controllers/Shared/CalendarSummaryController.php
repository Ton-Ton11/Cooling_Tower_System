<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\DisabledBookingDate;
use App\Models\Schedule;
use App\Models\ServiceForecast;
use App\Models\TechnicianCertification;
use App\Models\TechnicianTeam;
use App\Models\User;
use App\Services\ForecastingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CalendarSummaryController extends Controller
{
    /**
     * Allowed roles: Super Admin (1), Manager (2), Admin Assistant (3),
     * Technician (5), Head Technician (7).
     * Strictly excluded: Tools Man (4) and Customer (6).
     */
    public const ALLOWED_ROLES = [1, 2, 3, 5, 7];

    protected function authorizeViewer(Request $request): User
    {
        $user = $request->user();
        if (! $user || ! in_array((int) $user->role_id, self::ALLOWED_ROLES, true)) {
            abort(403, 'Unauthorized access to Calendar Summary.');
        }

        return $user;
    }

    /**
     * GET .../{role}/calendar-summary?month=YYYY-MM&search=...
     * Unified monthly operational calendar:
     * 1. PMS Forecasts (service_forecasts)
     * 2. Technician Availability per day (schedule, bookings, technician_teams, disabled_booking_dates)
     * 3. Certificate Monitoring (technician_certifications)
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeViewer($request);
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        $monthParam = trim((string) $request->query('month', $today->format('Y-m')));
        if (! preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = $today->format('Y-m');
        }

        try {
            $monthStart = Carbon::createFromFormat('Y-m-d', $monthParam . '-01', $tz)->startOfDay();
        } catch (\Throwable $e) {
            $monthStart = $today->copy()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $monthKey = $monthStart->format('Y-m');

        $search = trim((string) $request->query('search', ''));
        $searchLower = mb_strtolower($search);

        // ── 1. PMS Forecasts ────────────────────────────────────────────────
        $pmsByDate = [];
        $pmsTotal = 0;
        $pmsOverdue = 0;
        $pmsDueSoon = 0;
        $pmsUpcoming = 0;

        if (Schema::hasTable('service_forecasts')) {
            $forecasts = ServiceForecast::with([
                'customer',
                'sourceBooking.service',
                'recommendedService',
                'adjustedBy',
            ])
                ->where(function ($q) {
                    $q->whereNull('urgency_level')
                        ->orWhere('urgency_level', '!=', 'Dismissed');
                })
                ->whereNotNull('predicted_due_date')
                ->whereBetween('predicted_due_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->orderBy('predicted_due_date')
                ->orderBy('forecast_id')
                ->get();

            foreach ($forecasts as $f) {
                $customerName = $f->customer?->company_name && strtolower((string) $f->customer?->account_type) === 'business'
                    ? $f->customer->company_name
                    : ($f->customer?->name ?? 'Customer #' . $f->user_id);

                $dueDate = Carbon::parse($f->predicted_due_date, $tz)->startOfDay();
                $dateKey = $dueDate->toDateString();
                $daysLeft = (int) $today->diffInDays($dueDate, false);

                if ($daysLeft < 0) {
                    $pmsStatus = 'Overdue';
                } elseif ($daysLeft <= 7) {
                    $pmsStatus = 'Due Soon';
                } else {
                    $pmsStatus = 'Upcoming';
                }

                $item = [
                    'forecast_id' => (int) $f->forecast_id,
                    'user_id' => (int) $f->user_id,
                    'customer_name' => $customerName,
                    'customer_contact' => $f->customer?->contact_number,
                    'source_booking_id' => $f->source_booking_id ? (int) $f->source_booking_id : null,
                    'source_service_name' => $f->source_service_name ?: ($f->sourceBooking?->service?->service_name ?? 'HVAC Service'),
                    'recommended_service_name' => $f->recommended_service_name ?: ($f->recommendedService?->service_name ?? 'Preventive Maintenance'),
                    'unit_summary' => $f->unit_summary,
                    'last_service_date' => $f->last_service_date?->toDateString(),
                    'last_service_formatted' => $f->last_service_date?->format('M j, Y'),
                    'predicted_due_date' => $dateKey,
                    'predicted_due_formatted' => $dueDate->format('M j, Y'),
                    'days_left' => $daysLeft,
                    'status' => $pmsStatus,
                    'urgency_level' => $f->urgency_level,
                    'adjustment_note' => $f->adjustment_note ?? null,
                    'manually_adjusted_at' => $f->manually_adjusted_at?->toIso8601String(),
                    'manually_adjusted_by_name' => $f->adjustedBy?->name ?? null,
                ];

                if ($searchLower !== '') {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $item['customer_name'],
                        $f->customer?->name ?? '',
                        $item['source_service_name'],
                        $item['recommended_service_name'],
                        $item['unit_summary'] ?? '',
                    ])));
                    if (! str_contains($haystack, $searchLower)) {
                        continue;
                    }
                }

                $pmsByDate[$dateKey][] = $item;
                $pmsTotal++;
                if ($pmsStatus === 'Overdue') {
                    $pmsOverdue++;
                } elseif ($pmsStatus === 'Due Soon') {
                    $pmsDueSoon++;
                } else {
                    $pmsUpcoming++;
                }
            }
        }

        // ── 2. Technician Availability (Per Day) ────────────────────────────
        $technicians = User::query()
            ->whereIn('role_id', [5, 7])
            ->where(function ($q) {
                $q->whereNull('is_active')->orWhere('is_active', true);
            })
            ->orderBy('given_name')
            ->orderBy('last_name')
            ->get();

        $techList = $technicians->map(fn (User $t) => [
            'user_id' => (int) $t->user_id,
            'name' => $t->name,
            'role_label' => (int) $t->role_id === 7 ? 'Head Tech' : 'Technician',
        ])->values()->all();

        $filteredTechList = $searchLower === ''
            ? $techList
            : array_values(array_filter($techList, fn ($t) => str_contains(mb_strtolower($t['name']), $searchLower)));

        // Team -> member IDs mapping
        $teamMembersMap = [];
        if (Schema::hasTable('technician_teams')) {
            $teams = TechnicianTeam::with('members')->get();
            foreach ($teams as $team) {
                $ids = [];
                if ($team->leader_id) {
                    $ids[] = (int) $team->leader_id;
                }
                foreach ($team->members as $m) {
                    if ($m->technician_id) {
                        $ids[] = (int) $m->technician_id;
                    }
                }
                $teamMembersMap[(int) $team->team_id] = array_values(array_unique($ids));
            }
        }

        // Disabled dates in month
        $disabledByDate = Schema::hasTable('disabled_booking_dates')
            ? DisabledBookingDate::whereBetween('disabled_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->get()
                ->keyBy(fn ($d) => Carbon::parse($d->disabled_date)->toDateString())
            : collect();

        // Active bookings scheduled in month
        $techJobsByDate = []; // [dateStr][techId][bookingId] = job info
        $bookingsInMonth = Booking::with(['client', 'service', 'team'])
            ->whereNotIn('booking_status', ['Cancelled', 'Rejected', 'Failed'])
            ->whereBetween('scheduled_date', [
                $monthStart->copy()->startOfDay()->toDateTimeString(),
                $monthEnd->copy()->endOfDay()->toDateTimeString(),
            ])
            ->orderBy('scheduled_date')
            ->get();

        foreach ($bookingsInMonth as $b) {
            if (! $b->scheduled_date) {
                continue;
            }
            $dateKey = Carbon::parse($b->scheduled_date, $tz)->toDateString();
            $assignedTechIds = [];
            foreach (['assigned_tech_id', 'lead_technician_id', 'assistant_technician_id'] as $col) {
                if (! empty($b->{$col})) {
                    $assignedTechIds[] = (int) $b->{$col};
                }
            }
            if (! empty($b->assigned_team_id) && isset($teamMembersMap[(int) $b->assigned_team_id])) {
                $assignedTechIds = array_merge($assignedTechIds, $teamMembersMap[(int) $b->assigned_team_id]);
            }
            $assignedTechIds = array_values(array_unique($assignedTechIds));

            $jobSummary = [
                'booking_id' => (int) $b->booking_id,
                'booking_ref' => 'BK-' . str_pad((string) $b->booking_id, 4, '0', STR_PAD_LEFT),
                'client_name' => $b->client?->name ?? 'Client',
                'service_name' => $b->service?->service_name ?? 'Service',
                'time_slot' => Carbon::parse($b->scheduled_date, $tz)->format('g:i A'),
                'booking_status' => $b->booking_status,
                'team_name' => $b->team?->team_name,
            ];

            foreach ($assignedTechIds as $tid) {
                $techJobsByDate[$dateKey][$tid][(int) $b->booking_id] = $jobSummary;
            }
        }

        // Also incorporate explicit schedule rows in month
        if (Schema::hasTable('schedule')) {
            $scheduleRows = Schedule::with(['booking.client', 'booking.service'])
                ->whereBetween('start_time', [
                    $monthStart->copy()->startOfDay()->toDateTimeString(),
                    $monthEnd->copy()->endOfDay()->toDateTimeString(),
                ])
                ->get();

            foreach ($scheduleRows as $sr) {
                if (! $sr->technician_id || ! $sr->start_time) {
                    continue;
                }
                $booking = $sr->booking;
                if ($booking && in_array($booking->booking_status, ['Cancelled', 'Rejected', 'Failed'], true)) {
                    continue;
                }
                $dateKey = Carbon::parse($sr->start_time, $tz)->toDateString();
                $tid = (int) $sr->technician_id;
                $bid = $sr->scheduled_booking_id ? (int) $sr->scheduled_booking_id : ('sch_' . $sr->schedule_id);
                if (! isset($techJobsByDate[$dateKey][$tid][$bid])) {
                    $startStr = Carbon::parse($sr->start_time, $tz)->format('g:i A');
                    $endStr = $sr->end_time ? ' – ' . Carbon::parse($sr->end_time, $tz)->format('g:i A') : '';
                    $techJobsByDate[$dateKey][$tid][$bid] = [
                        'booking_id' => $booking ? (int) $booking->booking_id : null,
                        'booking_ref' => $booking ? ('BK-' . str_pad((string) $booking->booking_id, 4, '0', STR_PAD_LEFT)) : 'Scheduled',
                        'client_name' => $booking?->client?->name ?? 'Assigned Slot',
                        'service_name' => $booking?->service?->service_name ?? 'Field Task',
                        'time_slot' => $startStr . $endStr,
                        'booking_status' => $booking?->booking_status ?? 'Scheduled',
                        'team_name' => null,
                    ];
                }
            }
        }

        // ── 3. Certificate Monitoring ───────────────────────────────────────
        $certsByDate = [];
        $certsInMonth = 0;
        $certsExpiredTotal = 0;

        if (Schema::hasTable('technician_certifications')) {
            $certsExpiredTotal = TechnicianCertification::whereNotNull('expiry_date')
                ->where('expiry_date', '<', $today->toDateString())
                ->count();

            $monthCerts = TechnicianCertification::with('technician')
                ->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->orderBy('expiry_date')
                ->orderBy('certification_id')
                ->get();

            foreach ($monthCerts as $cert) {
                $expiry = Carbon::parse($cert->expiry_date, $tz)->startOfDay();
                $dateKey = $expiry->toDateString();
                $daysLeft = (int) $today->diffInDays($expiry, false);
                $leadDays = max(30, (int) ($cert->renewal_lead_days ?? 30));

                if ($daysLeft < 0) {
                    $certStatus = 'Expired';
                } elseif ($daysLeft <= $leadDays) {
                    $certStatus = 'Expiring';
                } else {
                    $certStatus = 'Active';
                }

                $techName = $cert->technician?->name ?? ('Tech #' . $cert->user_id);

                if ($searchLower !== '') {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $techName,
                        $cert->certification_name ?? '',
                        $cert->issuing_body ?? '',
                        $cert->certificate_number ?? '',
                    ])));
                    if (! str_contains($haystack, $searchLower)) {
                        continue;
                    }
                }

                $certsByDate[$dateKey][] = [
                    'certification_id' => (int) $cert->certification_id,
                    'user_id' => (int) $cert->user_id,
                    'technician_name' => $techName,
                    'certification_name' => $cert->certification_name,
                    'issuing_body' => $cert->issuing_body,
                    'certificate_number' => $cert->certificate_number,
                    'expiry_date' => $dateKey,
                    'expiry_formatted' => $expiry->format('M j, Y'),
                    'days_left' => $daysLeft,
                    'status' => $certStatus,
                ];
                $certsInMonth++;
            }
        }

        // ── Assemble Per-Day Map ────────────────────────────────────────────
        $days = [];
        $cursor = $monthStart->copy();
        while ($cursor->lessThanOrEqualTo($monthEnd)) {
            $dateKey = $cursor->toDateString();
            $disabled = $disabledByDate->get($dateKey);
            $isSunday = $cursor->isSunday();
            $isOffDay = ($disabled !== null) || $isSunday;
            $offReason = $disabled?->reason ?: ($isSunday ? 'Sunday Rest Day' : null);

            $available = [];
            $assigned = [];
            $off = [];

            foreach ($filteredTechList as $tech) {
                $tid = $tech['user_id'];
                $jobs = array_values($techJobsByDate[$dateKey][$tid] ?? []);
                if (! empty($jobs)) {
                    $assigned[] = [
                        'user_id' => $tid,
                        'name' => $tech['name'],
                        'role_label' => $tech['role_label'],
                        'job_count' => count($jobs),
                        'jobs' => $jobs,
                    ];
                } elseif ($isOffDay) {
                    $off[] = [
                        'user_id' => $tid,
                        'name' => $tech['name'],
                        'role_label' => $tech['role_label'],
                        'reason' => $offReason,
                    ];
                } else {
                    $available[] = [
                        'user_id' => $tid,
                        'name' => $tech['name'],
                        'role_label' => $tech['role_label'],
                    ];
                }
            }

            $days[$dateKey] = [
                'date' => $dateKey,
                'day' => (int) $cursor->day,
                'is_today' => $cursor->equalTo($today),
                'is_sunday' => $isSunday,
                'is_disabled' => $disabled !== null,
                'disabled_reason' => $offReason,
                'pms' => $pmsByDate[$dateKey] ?? [],
                'availability' => [
                    'available_count' => count($available),
                    'assigned_count' => count($assigned),
                    'off_count' => count($off),
                    'total_count' => count($filteredTechList),
                    'available' => $available,
                    'assigned' => $assigned,
                    'off' => $off,
                ],
                'certificates' => $certsByDate[$dateKey] ?? [],
            ];

            $cursor->addDay();
        }

        return response()->json([
            'month' => $monthKey,
            'month_label' => $monthStart->format('F Y'),
            'today' => $today->toDateString(),
            'days_in_month' => (int) $monthStart->daysInMonth,
            'start_weekday' => (int) $monthStart->dayOfWeek, // 0 = Sun ... 6 = Sat
            'days' => $days,
            'summary' => [
                'pms_total' => $pmsTotal,
                'pms_overdue' => $pmsOverdue,
                'pms_due_soon' => $pmsDueSoon,
                'pms_upcoming' => $pmsUpcoming,
                'total_technicians' => count($techList),
                'certs_in_month' => $certsInMonth,
                'certs_expired_total' => $certsExpiredTotal,
            ],
            'can_edit_pms' => true,
        ]);
    }

    /**
     * PATCH .../{role}/calendar-summary/forecasts/{forecastId}
     * Update a customer's forecasted next PMS service date and sync with ForecastingService.
     */
    public function updateForecastDate(Request $request, int $forecastId): JsonResponse
    {
        $user = $this->authorizeViewer($request);

        $validated = $request->validate([
            'next_service_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $forecast = ServiceForecast::with('customer')->find($forecastId);
        if (! $forecast) {
            abort(404, 'PMS forecast not found.');
        }

        $oldDate = $forecast->predicted_due_date?->toDateString();

        $updated = app(ForecastingService::class)->updateForecastDueDate(
            $forecast,
            $validated['next_service_date'],
            (int) $user->user_id,
            $validated['note'] ?? null
        );

        if (Schema::hasTable('activity_logs')) {
            try {
                DB::table('activity_logs')->insert([
                    'user_id' => (int) $user->user_id,
                    'action_type' => 'UPDATE',
                    'description' => sprintf(
                        'Updated PMS forecast #%d for %s from %s to %s.%s',
                        $updated->forecast_id,
                        $updated->customer?->name ?? ('Customer #' . $updated->user_id),
                        $oldDate ?: 'N/A',
                        $validated['next_service_date'],
                        ! empty($validated['note']) ? ' Note: ' . trim($validated['note']) : ''
                    ),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Non-fatal audit log fallback
            }
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();
        $dueDate = Carbon::parse($updated->predicted_due_date, $tz)->startOfDay();
        $daysLeft = (int) $today->diffInDays($dueDate, false);
        $status = $daysLeft < 0 ? 'Overdue' : ($daysLeft <= 7 ? 'Due Soon' : 'Upcoming');

        return response()->json([
            'message' => 'Next service date updated.',
            'data' => [
                'forecast_id' => (int) $updated->forecast_id,
                'user_id' => (int) $updated->user_id,
                'predicted_due_date' => $dueDate->toDateString(),
                'predicted_due_formatted' => $dueDate->format('M j, Y'),
                'urgency_level' => $updated->urgency_level,
                'status' => $status,
                'adjustment_note' => $updated->adjustment_note,
                'manually_adjusted_by' => $updated->manually_adjusted_by ? (int) $updated->manually_adjusted_by : null,
                'manually_adjusted_at' => $updated->manually_adjusted_at?->toIso8601String(),
                'reminder_sent_at' => $updated->reminder_sent_at,
                'last_reminded_due_date' => $updated->last_reminded_due_date,
            ],
        ]);
    }
}
