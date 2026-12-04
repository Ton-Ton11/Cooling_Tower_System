<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ServiceForecast;
use App\Models\TechnicianCertification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class NotificationCenterService
{
    public const CATEGORY_APPOINTMENTS = 'Appointments';
    public const CATEGORY_SERVICE_JOBS = 'Service Jobs';
    public const CATEGORY_TOOLS_INVENTORY = 'Tools and Inventory';
    public const CATEGORY_PAYMENTS_QUOTATIONS = 'Payments and Quotations';
    public const CATEGORY_ANNOUNCEMENTS = 'Announcements';
    public const CATEGORY_MAINTENANCE_REMINDERS = 'Maintenance Reminders';
    public const CATEGORY_WARRANTY_ALERTS = 'Warranty Alerts';
    public const CATEGORY_USER_ACTIVITIES = 'User Activities';
    public const CATEGORY_IMPORTANT_ALERTS = 'Important Alerts';

    public const ROLE_LABELS = [
        1 => 'Super Admin',
        2 => 'Manager',
        3 => 'Admin Assistant',
        4 => 'Tools Man',
        5 => 'Technician',
        6 => 'Customer',
        7 => 'Head Technician',
    ];

    public function __construct(
        protected ForecastingService $forecastingService
    ) {}

    public function buildForUser(User $user): array
    {
        $userId = (int) $user->user_id;
        $roleId = (int) $user->role_id;

        $readRow = Schema::hasTable('user_notification_reads')
            ? DB::table('user_notification_reads')->where('user_id', $userId)->first()
            : null;
        $lastReadAt = $readRow?->last_read_at ? Carbon::parse($readRow->last_read_at) : null;

        $states = Schema::hasTable('user_notification_states')
            ? DB::table('user_notification_states')
                ->where('user_id', $userId)
                ->get()
                ->keyBy('notification_key')
            : collect();

        $items = match ($roleId) {
            6 => $this->buildForCustomer($userId),
            7 => $this->buildForHeadTechnician($userId),
            5 => $this->buildForTechnician($userId),
            4 => $this->buildForToolsMan($userId),
            3 => $this->buildForAdminAssistant($userId),
            2 => $this->buildForManager($userId),
            1 => $this->buildForSuperAdmin($userId),
            default => [],
        };

        $this->appendDatabaseNotifications($userId, $roleId, $items);
        $this->appendAnnouncements($userId, $roleId, $items);

        $normalized = [];
        $seenIds = [];

        foreach ($items as $raw) {
            $id = (string) ($raw['id'] ?? '');
            if ($id === '' || isset($seenIds[$id])) {
                continue;
            }
            $seenIds[$id] = true;

            $state = $states->get($id);
            if ($state && ! empty($state->deleted_at)) {
                continue;
            }

            $createdAt = $raw['created_at'] instanceof Carbon
                ? $raw['created_at']->copy()
                : Carbon::parse($raw['created_at'] ?? now());

            if ($state && ! empty($state->read_at)) {
                $isUnread = false;
            } elseif (! empty($raw['explicit_read'])) {
                $isUnread = false;
            } elseif ($lastReadAt && $createdAt->lte($lastReadAt)) {
                $isUnread = false;
            } else {
                $isUnread = (bool) ($raw['unread'] ?? true);
            }

            $senderName = $raw['sender_name'] ?? null;
            $normalized[] = [
                'id'                => $id,
                'category'          => $raw['category'] ?? self::CATEGORY_IMPORTANT_ALERTS,
                'title'             => $raw['title'] ?? 'Notification',
                'message'           => $raw['message'] ?? '',
                'sender_name'       => $senderName,
                'sender_role'       => $raw['sender_role'] ?? null,
                'sender_avatar_url' => $raw['sender_avatar_url'] ?? null,
                'sender_initials'   => $raw['sender_initials'] ?? ($senderName ? $this->initials($senderName) : null),
                'is_user_generated' => (bool) ($raw['is_user_generated'] ?? false),
                'created_at'        => $createdAt->toIso8601String(),
                'time_ago'          => $raw['time_label'] ?? $this->formatFriendlyTime($createdAt),
                'date_group'        => $this->resolveDateGroup($createdAt),
                'target_page'       => $raw['target_page'] ?? null,
                'unread'            => $isUnread,
                'is_reminder'       => (bool) ($raw['is_reminder'] ?? false),
                '_sort_ts'          => $createdAt->getTimestamp(),
            ];
        }

        usort($normalized, fn ($a, $b) => $b['_sort_ts'] <=> $a['_sort_ts']);

        return array_map(function ($item) {
            unset($item['_sort_ts']);
            return $item;
        }, array_slice($normalized, 0, 40));
    }

    /**
     * Role 6: Customer
     */
    protected function buildForCustomer(int $userId): array
    {
        $items = [];

        // 1. Preventive Maintenance Reminders
        $forecasts = $this->forecastingService->getCustomerForecasts($userId);
        foreach (array_slice($forecasts, 0, 5) as $f) {
            $isAlertActive = ! empty($f['is_alert_active']);
            $isDueWeek = ($f['urgency_level'] === 'Due This Week') || $isAlertActive;
            $eventTime = ! empty($f['reminder_sent_at'])
                ? Carbon::parse($f['reminder_sent_at'])
                : now()->subHours(6);
            $cycleNumber = (int) ($f['cycle_number'] ?? 1);

            $items[] = [
                'id'          => 'cust_forecast_' . ($f['forecast_id'] ?? 0) . '_c' . $cycleNumber,
                'category'    => self::CATEGORY_MAINTENANCE_REMINDERS,
                'title'       => ($isAlertActive ? 'Maintenance Due: ' : 'Upcoming Maintenance: ') . $f['recommended_service_name'],
                'message'     => $isAlertActive
                    ? "Your 3-month maintenance cycle is due for {$f['unit_summary']} (due {$f['predicted_due_date']})."
                    : "Recommended by {$f['predicted_due_date']} for {$f['unit_summary']}.",
                'created_at'  => $eventTime,
                'target_page' => 'book',
                'is_reminder' => true,
                'unread'      => ! empty($f['reminder_sent_at']) || $isDueWeek,
            ];
        }

        // 2. Booking Confirmation, Schedule Updates, Technician Assignment, Service Progress, Quotations
        $bookings = Booking::with(['service', 'feedback', 'leadTechnician'])
            ->where('client_id', $userId)
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get();

        foreach ($bookings as $b) {
            $updated = $b->updated_at ? Carbon::parse($b->updated_at) : now()->subDay();
            $srvName = $b->service?->service_name ?? 'AC Service';
            $status = (string) $b->booking_status;
            $sDetails = is_array($b->service_details)
                ? $b->service_details
                : (is_string($b->service_details) ? (json_decode($b->service_details, true) ?: []) : []);
            $isOcularSubmitted = ($sDetails['inspection_status'] ?? null) === 'Submitted';

            $category = self::CATEGORY_APPOINTMENTS;
            $title = "Appointment #{$b->booking_id} Update";
            $msg = 'Scheduled for ' . ($b->scheduled_date ? $b->scheduled_date->format('M d, Y h:i A') : 'TBD');

            if ($status === 'Payment Incomplete') {
                $category = self::CATEGORY_PAYMENTS_QUOTATIONS;
                $title = 'Complete Your Reservation Payment';
                $msg = "Please complete your GCash payment for {$srvName} within 10 minutes to confirm your booking.";
            } elseif ($status === 'Reschedule Notice') {
                $title = 'Appointment Schedule Update';
                $msg = "Your selected slot for {$srvName} is unavailable. Please choose a new date at no extra cost.";
            } elseif ($isOcularSubmitted) {
                $category = self::CATEGORY_SERVICE_JOBS;
                $title = 'Inspection Results Ready';
                $msg = "Your site inspection results and recommended AC units for {$srvName} are ready to review.";
            } elseif ($status === 'Completed') {
                $category = self::CATEGORY_SERVICE_JOBS;
                $title = 'Service Completed';
                $msg = ! $b->feedback
                    ? "Your {$srvName} service is complete. You can now rate your experience."
                    : "Your {$srvName} service has been completed.";
            } elseif ($b->quotation_status === 'Quotation Issued') {
                $category = self::CATEGORY_PAYMENTS_QUOTATIONS;
                $title = 'Quotation Ready for Review';
                $msg = "Your quotation for {$srvName} is ready to view and accept.";
            } elseif ($b->quotation_status === 'waiting for customer to sign') {
                $category = self::CATEGORY_PAYMENTS_QUOTATIONS;
                $title = 'Quotation Awaiting Signature';
                $msg = "Service for {$srvName} is in progress. Please sign the quotation in person.";
            } elseif ($status === 'Dispatched' || $status === 'In-Progress') {
                $category = self::CATEGORY_SERVICE_JOBS;
                $techName = $b->leadTechnician?->name;
                $title = $status === 'Dispatched' ? 'Technician Assigned & On the Way' : 'Service In Progress';
                $msg = $techName
                    ? "{$techName} is assigned to your {$srvName} appointment."
                    : "Your {$srvName} service is currently {$status}.";
            } elseif ($status === 'Approved') {
                $title = 'Booking Confirmed';
                $msg = "Your {$srvName} appointment is confirmed for " . ($b->scheduled_date ? $b->scheduled_date->format('M d, Y h:i A') : 'TBD') . '.';
            }

            $items[] = [
                'id'          => 'cust_booking_' . $b->booking_id,
                'category'    => $category,
                'title'       => $title,
                'message'     => $msg,
                'created_at'  => $updated,
                'target_page' => 'bookings',
            ];
        }

        // 3. AC Unit Orders & Warranty Expiration Reminders
        if (Schema::hasTable('ac_unit_orders')) {
            $orders = DB::table('ac_unit_orders')
                ->leftJoin('ac_units_inventory', 'ac_units_inventory.ac_unit_id', '=', 'ac_unit_orders.ac_unit_id')
                ->where('ac_unit_orders.client_id', $userId)
                ->select([
                    'ac_unit_orders.*',
                    'ac_units_inventory.brand',
                    'ac_units_inventory.model',
                    'ac_units_inventory.expected_arrival',
                    'ac_units_inventory.warranty_expiry_date',
                ])
                ->orderByDesc('ac_unit_orders.updated_at')
                ->limit(5)
                ->get();

            foreach ($orders as $ord) {
                $created = $ord->updated_at ? Carbon::parse($ord->updated_at) : ($ord->created_at ? Carbon::parse($ord->created_at) : now());
                $unitName = trim("{$ord->brand} {$ord->model}") ?: 'AC Unit';
                $items[] = [
                    'id'          => 'cust_ac_order_' . $ord->order_id,
                    'category'    => self::CATEGORY_APPOINTMENTS,
                    'title'       => "AC Unit Order #{$ord->order_id} • {$ord->order_status}",
                    'message'     => "Your order for {$unitName} is currently {$ord->order_status}.",
                    'created_at'  => $created,
                    'target_page' => 'warranty',
                ];

                if (! empty($ord->warranty_expiry_date)) {
                    $exp = Carbon::parse($ord->warranty_expiry_date);
                    $daysLeft = (int) now()->startOfDay()->diffInDays($exp->copy()->startOfDay(), false);
                    if ($daysLeft >= 0 && $daysLeft <= 30) {
                        $items[] = [
                            'id'          => 'cust_warranty_' . $ord->order_id,
                            'category'    => self::CATEGORY_WARRANTY_ALERTS,
                            'title'       => 'Warranty Expiring Soon',
                            'message'     => "Warranty for {$unitName} expires on {$exp->format('M d, Y')} ({$daysLeft} days left).",
                            'created_at'  => now()->subHours(2),
                            'target_page' => 'warranty',
                            'is_reminder' => true,
                        ];
                    }
                }
            }
        }

        // 4. Receipts & Payments
        if (Schema::hasTable('receipts')) {
            $receipts = DB::table('receipts')
                ->where('client_id', $userId)
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get();

            foreach ($receipts as $rcp) {
                $eventTime = ($rcp->status === 'Voided' && $rcp->voided_at)
                    ? Carbon::parse($rcp->voided_at)
                    : ($rcp->issued_at ? Carbon::parse($rcp->issued_at) : Carbon::parse($rcp->created_at));
                $isVoided = $rcp->status === 'Voided';
                $targetPage = $rcp->source_type === 'item_order'
                    ? 'buy_items'
                    : ($rcp->source_type === 'ac_unit_order' ? 'warranty' : 'bookings');

                $items[] = [
                    'id'          => 'cust_receipt_' . $rcp->receipt_id . '_' . strtolower($rcp->status),
                    'category'    => self::CATEGORY_PAYMENTS_QUOTATIONS,
                    'title'       => $isVoided ? "Receipt Voided: {$rcp->receipt_number}" : "Payment Receipt Ready: {$rcp->receipt_number}",
                    'message'     => $isVoided
                        ? "Receipt {$rcp->receipt_number} was voided."
                        : 'Payment of ₱' . number_format((float) $rcp->amount_paid_now, 2) . " via {$rcp->payment_method} is recorded.",
                    'created_at'  => $eventTime,
                    'target_page' => $targetPage,
                ];
            }
        }

        // 5. Manager Support Replies & Issue Updates
        if (Schema::hasTable('customer_support_messages')) {
            $replies = DB::table('customer_support_messages as m')
                ->leftJoin('users as u', 'u.user_id', '=', 'm.sender_id')
                ->where('m.customer_id', $userId)
                ->whereIn('m.sender_role', ['manager', 'super_admin'])
                ->where('m.is_read_by_customer', false)
                ->orderByDesc('m.created_at')
                ->limit(3)
                ->select(['m.*', 'u.given_name', 'u.last_name', 'u.profile_photo_path'])
                ->get();

            foreach ($replies as $reply) {
                $senderName = trim("{$reply->given_name} {$reply->last_name}") ?: 'Support Team';
                $items[] = [
                    'id'                => 'cust_mgr_reply_' . $reply->message_id,
                    'category'          => self::CATEGORY_USER_ACTIVITIES,
                    'title'             => 'New Support Reply',
                    'message'           => Str::limit($reply->message, 130),
                    'sender_name'       => $senderName,
                    'sender_role'       => 'Support',
                    'sender_avatar_url' => $this->resolveUserAvatar($reply->profile_photo_path ?? null),
                    'is_user_generated' => true,
                    'created_at'        => $reply->created_at ? Carbon::parse($reply->created_at) : now(),
                    'target_page'       => 'open_support_chat',
                    'unread'            => true,
                ];
            }
        }

        if (Schema::hasTable('customer_complaints')) {
            $complaints = DB::table('customer_complaints')
                ->where('customer_id', $userId)
                ->where('status', '!=', 'Pending')
                ->orderByDesc('updated_at')
                ->limit(3)
                ->get();

            foreach ($complaints as $uc) {
                $items[] = [
                    'id'          => 'cust_report_status_' . $uc->complaint_id,
                    'category'    => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'       => $uc->status === 'Resolved' ? 'Issue Resolved' : "Report Update: {$uc->status}",
                    'message'     => ! empty($uc->management_response)
                        ? Str::limit($uc->management_response, 120)
                        : Str::limit($uc->complaint_details, 110),
                    'created_at'  => $uc->updated_at ? Carbon::parse($uc->updated_at) : now(),
                    'target_page' => 'complaints',
                ];
            }
        }

        return $items;
    }

    /**
     * Role 7: Head Technician
     */
    protected function buildForHeadTechnician(int $userId): array
    {
        $items = [];

        $techUsers = User::whereIn('role_id', [5, 7])->get();
        foreach ($techUsers as $tUser) {
            $this->forecastingService->getTechnicianCertifications((int) $tUser->user_id);
        }

        // Personal & Crew Certification Updates
        $certs = TechnicianCertification::with('technician')
            ->orderBy('expiry_date', 'asc')
            ->limit(6)
            ->get();

        foreach ($certs as $cc) {
            $techName = $cc->technician?->name ?? 'Technician';
            $exp = Carbon::parse($cc->expiry_date)->startOfDay();
            $daysLeft = (int) now()->startOfDay()->diffInDays($exp, false);
            $isOwn = (int) $cc->user_id === $userId;

            if ($isOwn && $daysLeft > 7 && $cc->status !== 'Renewal Submitted') {
                continue;
            }

            $items[] = [
                'id'          => ($isOwn ? 'head_own_cert_' : 'head_crew_cert_') . $cc->certification_id,
                'category'    => self::CATEGORY_MAINTENANCE_REMINDERS,
                'title'       => $cc->status === 'Renewal Submitted'
                    ? "Certification Update: {$techName}"
                    : ($daysLeft <= 7 ? "Certification Expiring Soon: {$techName}" : "Certification Update: {$techName}"),
                'message'     => $cc->status === 'Renewal Submitted'
                    ? "{$techName} submitted a renewed {$cc->certification_name} for verification."
                    : "{$cc->certification_name} expires on {$exp->format('M d, Y')} ({$daysLeft} days left).",
                'created_at'  => $cc->updated_at ? Carbon::parse($cc->updated_at) : now()->subHours(2),
                'target_page' => 'certificates',
                'is_reminder' => true,
            ];
        }

        // Technician Availability / Schedule Updates
        if (Schema::hasTable('technician_status_schedules')) {
            $schedules = DB::table('technician_status_schedules as ts')
                ->join('users as u', 'u.user_id', '=', 'ts.technician_id')
                ->orderByDesc('ts.updated_at')
                ->limit(4)
                ->select(['ts.*', 'u.given_name', 'u.last_name'])
                ->get();

            foreach ($schedules as $sch) {
                $techName = trim("{$sch->given_name} {$sch->last_name}") ?: 'Technician';
                $items[] = [
                    'id'          => 'head_sched_' . ($sch->schedule_id ?? $sch->id ?? $sch->technician_id),
                    'category'    => self::CATEGORY_APPOINTMENTS,
                    'title'       => 'Technician Schedule Update',
                    'message'     => "{$techName} status updated to {$sch->status}" . (! empty($sch->schedule_date) ? ' on ' . Carbon::parse($sch->schedule_date)->format('M d, Y') : '') . '.',
                    'created_at'  => $sch->updated_at ? Carbon::parse($sch->updated_at) : now(),
                    'target_page' => 'bookings',
                ];
            }
        }

        // Tool Checklists
        if (Schema::hasTable('tool_checklists')) {
            $checklists = DB::table('tool_checklists')
                ->leftJoin('technician_teams', 'technician_teams.team_id', '=', 'tool_checklists.team_id')
                ->whereIn('tool_checklists.status', ['Pending', 'Approved', 'Completed'])
                ->orderByDesc('tool_checklists.updated_at')
                ->limit(4)
                ->get([
                    'tool_checklists.checklist_id',
                    'tool_checklists.booking_id',
                    'tool_checklists.status',
                    'tool_checklists.updated_at',
                    'technician_teams.team_name',
                ]);

            foreach ($checklists as $chk) {
                $squadName = $chk->team_name ?: 'Field Team';
                $items[] = [
                    'id'          => 'head_chk_' . $chk->checklist_id,
                    'category'    => self::CATEGORY_TOOLS_INVENTORY,
                    'title'       => "Tool Checklist #{$chk->checklist_id} ({$chk->status})",
                    'message'     => "{$squadName} equipment checklist for Booking #{$chk->booking_id} is {$chk->status}.",
                    'created_at'  => $chk->updated_at ? Carbon::parse($chk->updated_at) : now()->subHours(2),
                    'target_page' => 'tools',
                ];
            }
        }

        // Team Service Assignments, Progress & Completed Reports
        $teamBookings = Booking::with(['service', 'client'])
            ->whereIn('booking_status', ['Pending', 'Approved', 'Dispatched', 'In-Progress', 'Completed'])
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        foreach ($teamBookings as $tb) {
            $updated = $tb->updated_at ? Carbon::parse($tb->updated_at) : now()->subHours(3);
            $clientName = $tb->client?->name ?? 'Customer';
            $srvName = $tb->service?->service_name ?? 'AC Service';
            $items[] = [
                'id'          => 'head_booking_' . $tb->booking_id,
                'category'    => $tb->booking_status === 'Completed' ? self::CATEGORY_SERVICE_JOBS : self::CATEGORY_APPOINTMENTS,
                'title'       => $tb->booking_status === 'Completed'
                    ? "Service Completed: #{$tb->booking_id}"
                    : "Service Assignment: {$srvName}",
                'message'     => "{$clientName} • Status: {$tb->booking_status} • " . ($tb->scheduled_date ? $tb->scheduled_date->format('M d, Y h:i A') : 'TBD'),
                'created_at'  => $updated,
                'target_page' => 'bookings',
            ];
        }

        return $items;
    }

    /**
     * Role 5: Technician (Only their own / team assignments and certifications)
     */
    protected function buildForTechnician(int $userId): array
    {
        $items = [];

        // 1. Personal Certifications
        $certs = $this->forecastingService->getTechnicianCertifications($userId);
        foreach ($certs as $c) {
            $isUrgent = ($c['days_until_expiry'] ?? 99) <= 7;
            $items[] = [
                'id'          => 'tech_cert_' . $c['certification_id'],
                'category'    => self::CATEGORY_MAINTENANCE_REMINDERS,
                'title'       => $isUrgent ? 'Certification Expiring Soon' : 'Certification Update',
                'message'     => "{$c['certification_name']} — {$c['action_notice']}",
                'created_at'  => now()->subHours(1),
                'target_page' => 'certificates',
                'is_reminder' => true,
            ];
        }

        // 2. Only Jobs Assigned to This Technician or Their Team
        $myTeamIds = Schema::hasTable('technician_team_members')
            ? DB::table('technician_team_members')
                ->where('technician_id', $userId)
                ->pluck('team_id')
                ->all()
            : [];

        $myBookings = Booking::with(['service', 'client'])
            ->where(function ($q) use ($userId, $myTeamIds) {
                $q->where('lead_technician_id', $userId)
                    ->orWhere('assistant_technician_id', $userId)
                    ->orWhere('assigned_tech_id', $userId);
                if (! empty($myTeamIds)) {
                    $q->orWhereIn('assigned_team_id', $myTeamIds);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get();

        foreach ($myBookings as $tb) {
            $updated = $tb->updated_at ? Carbon::parse($tb->updated_at) : now()->subHours(2);
            $clientName = $tb->client?->name ?? 'Customer';
            $srvName = $tb->service?->service_name ?? 'AC Service';
            $details = is_array($tb->service_details)
                ? $tb->service_details
                : (is_string($tb->service_details) ? (json_decode($tb->service_details, true) ?: []) : []);
            $fb = $details['failed_booking'] ?? null;

            if (($fb['status'] ?? '') === 'Invalid') {
                $items[] = [
                    'id'          => 'tech_invalid_failed_' . $tb->booking_id,
                    'category'    => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'       => "Action Needed on Job #{$tb->booking_id}",
                    'message'     => 'Manager asked to review your failed booking report: ' . ($fb['invalid_reason'] ?? 'Please follow up.'),
                    'created_at'  => ! empty($fb['reviewed_at']) ? Carbon::parse($fb['reviewed_at']) : $updated,
                    'target_page' => 'bookings',
                ];
                continue;
            }

            $isReminder = in_array($tb->booking_status, ['Approved', 'Dispatched'], true)
                && $tb->scheduled_date
                && Carbon::parse($tb->scheduled_date)->isBetween(now(), now()->addDays(2));

            $items[] = [
                'id'          => 'tech_booking_' . $tb->booking_id,
                'category'    => $tb->booking_status === 'Reschedule Notice' ? self::CATEGORY_APPOINTMENTS : self::CATEGORY_SERVICE_JOBS,
                'title'       => $tb->booking_status === 'Reschedule Notice'
                    ? "Schedule Changed: {$srvName}"
                    : ($isReminder ? "Upcoming Job Reminder: {$srvName}" : "Job Assignment: {$srvName}"),
                'message'     => "Client: {$clientName} • " . ($tb->scheduled_date ? $tb->scheduled_date->format('M d, Y h:i A') : 'TBD') . " ({$tb->booking_status})",
                'created_at'  => $updated,
                'target_page' => 'bookings',
                'is_reminder' => $isReminder,
            ];
        }

        // 3. Tool Checklists for This Technician
        if (Schema::hasTable('tool_checklists')) {
            $myChecklists = DB::table('tool_checklists')
                ->where('technician_id', $userId)
                ->orderByDesc('updated_at')
                ->limit(4)
                ->get();

            foreach ($myChecklists as $chk) {
                $items[] = [
                    'id'          => 'tech_chk_' . $chk->checklist_id,
                    'category'    => self::CATEGORY_TOOLS_INVENTORY,
                    'title'       => "Tool Checklist #{$chk->checklist_id} ({$chk->status})",
                    'message'     => "Equipment checklist for Booking #{$chk->booking_id} is {$chk->status}.",
                    'created_at'  => $chk->updated_at ? Carbon::parse($chk->updated_at) : now(),
                    'target_page' => 'tools',
                ];
            }
        }

        return $items;
    }

    /**
     * Role 4: Tools Man
     */
    protected function buildForToolsMan(int $userId): array
    {
        $items = [];

        // 1. New Tool Requests, Releases & Returns
        if (Schema::hasTable('tool_checklists')) {
            $checklists = DB::table('tool_checklists as tc')
                ->leftJoin('users as u', 'u.user_id', '=', 'tc.technician_id')
                ->orderByDesc('tc.updated_at')
                ->limit(8)
                ->select(['tc.*', 'u.given_name', 'u.last_name'])
                ->get();

            foreach ($checklists as $chk) {
                $techName = trim("{$chk->given_name} {$chk->last_name}") ?: 'Technician';
                $updated = $chk->updated_at ? Carbon::parse($chk->updated_at) : now();
                $title = match ($chk->status) {
                    'Pending', 'Approved' => 'New Tool Request',
                    'Released', 'In-Use'  => 'Tools Released to Technician',
                    'Completed', 'Returned' => 'Tools Returned',
                    default => "Tool Checklist #{$chk->checklist_id}",
                };

                $items[] = [
                    'id'          => 'tools_chk_' . $chk->checklist_id . '_' . strtolower((string) $chk->status),
                    'category'    => self::CATEGORY_TOOLS_INVENTORY,
                    'title'       => $title,
                    'message'     => "{$techName} — Checklist #{$chk->checklist_id} for Booking #{$chk->booking_id} ({$chk->status}).",
                    'created_at'  => $updated,
                    'target_page' => 'checklists',
                ];
            }
        }

        // 2. Missing or Damaged Tools & Low Stock Alerts
        if (Schema::hasTable('inventory_items')) {
            $damagedItems = DB::table('inventory_items')
                ->where('is_archived', false)
                ->where('status', 'Lost/Damaged')
                ->orderByDesc('last_updated')
                ->limit(5)
                ->get();

            foreach ($damagedItems as $di) {
                $items[] = [
                    'id'          => 'tools_damaged_' . $di->item_id,
                    'category'    => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'       => 'Missing or Damaged Tool Reported',
                    'message'     => "{$di->item_name}" . ($di->serial_number ? " (#{$di->serial_number})" : '') . ' is marked as Lost/Damaged.',
                    'created_at'  => $di->last_updated ? Carbon::parse($di->last_updated) : now(),
                    'target_page' => 'dashboard',
                ];
            }

            $lowStockItems = DB::table('inventory_items')
                ->where('is_archived', false)
                ->whereColumn('quantity_on_hand', '<=', 'reorder_level')
                ->orderBy('quantity_on_hand', 'asc')
                ->limit(5)
                ->get();

            foreach ($lowStockItems as $ls) {
                $items[] = [
                    'id'          => 'tools_low_stock_' . $ls->item_id,
                    'category'    => self::CATEGORY_TOOLS_INVENTORY,
                    'title'       => 'Low Stock Alert',
                    'message'     => "{$ls->item_name} has only {$ls->quantity_on_hand} {$ls->unit} remaining (reorder level: {$ls->reorder_level}).",
                    'created_at'  => $ls->last_updated ? Carbon::parse($ls->last_updated) : now(),
                    'target_page' => 'dashboard',
                    'is_reminder' => true,
                ];
            }
        }

        return $items;
    }

    /**
     * Role 3: Admin Assistant
     */
    protected function buildForAdminAssistant(int $userId): array
    {
        $items = [];

        // 1. New Customer Bookings, Confirmations, Schedule Changes, Quotation Updates
        $bookings = Booking::with(['service', 'client'])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get();

        foreach ($bookings as $b) {
            $updated = $b->updated_at ? Carbon::parse($b->updated_at) : now();
            $clientName = $b->client?->name ?? 'Customer';
            $srvName = $b->service?->service_name ?? 'AC Service';
            $dateText = $b->scheduled_date ? $b->scheduled_date->format('F j') : 'TBD';

            $category = self::CATEGORY_APPOINTMENTS;
            $title = "Booking Update: #{$b->booking_id}";
            $msg = "{$clientName} • {$srvName} on {$dateText} ({$b->booking_status}).";

            if ($b->booking_status === 'Pending') {
                $title = 'New Appointment Request';
                $msg = "{$clientName} requested {$srvName} for {$dateText}.";
            } elseif ($b->booking_status === 'Approved') {
                $title = 'Appointment Confirmed';
                $msg = "{$clientName}'s {$srvName} appointment on {$dateText} is confirmed.";
            } elseif ($b->booking_status === 'Reschedule Notice') {
                $title = 'Schedule Change Notice';
                $msg = "{$clientName}'s {$srvName} appointment requires rescheduling.";
            } elseif (! empty($b->quotation_status)) {
                $category = self::CATEGORY_PAYMENTS_QUOTATIONS;
                $title = 'Quotation Update';
                $msg = "Quotation for {$clientName} ({$srvName}): {$b->quotation_status}.";
            }

            $items[] = [
                'id'          => 'admin_booking_' . $b->booking_id,
                'category'    => $category,
                'title'       => $title,
                'message'     => $msg,
                'created_at'  => $updated,
                'target_page' => 'bookings',
            ];
        }

        // 2. Statement of Account & Quotation Documents
        if (Schema::hasTable('documents')) {
            $docs = DB::table('documents')
                ->orderByDesc('updated_at')
                ->limit(4)
                ->get();

            foreach ($docs as $doc) {
                $isSoa = stripos((string) $doc->form_name, 'statement') !== false
                    || stripos((string) $doc->form_name, 'soa') !== false;
                $items[] = [
                    'id'          => 'admin_doc_' . $doc->doc_id,
                    'category'    => self::CATEGORY_PAYMENTS_QUOTATIONS,
                    'title'       => $isSoa ? 'Statement of Account Updated' : "Document Updated: {$doc->form_name}",
                    'message'     => "{$doc->form_name} for {$doc->client_name} is {$doc->status}.",
                    'created_at'  => $doc->updated_at ? Carbon::parse($doc->updated_at) : now(),
                    'target_page' => 'sales',
                ];
            }
        }

        // 3. Confirmed AC Unit Orders
        if (Schema::hasTable('ac_unit_orders')) {
            $orders = DB::table('ac_unit_orders')
                ->leftJoin('ac_units_inventory', 'ac_units_inventory.ac_unit_id', '=', 'ac_unit_orders.ac_unit_id')
                ->leftJoin('users as clients', 'clients.user_id', '=', 'ac_unit_orders.client_id')
                ->orderByDesc('ac_unit_orders.updated_at')
                ->limit(3)
                ->select([
                    'ac_unit_orders.*',
                    'ac_units_inventory.brand',
                    'ac_units_inventory.model',
                    'clients.given_name',
                    'clients.last_name',
                ])
                ->get();

            foreach ($orders as $co) {
                $buyerName = trim("{$co->given_name} {$co->last_name}") ?: 'Customer';
                $items[] = [
                    'id'          => 'admin_unit_order_' . $co->order_id,
                    'category'    => self::CATEGORY_PAYMENTS_QUOTATIONS,
                    'title'       => "AC Unit Order: {$co->brand} {$co->model}",
                    'message'     => "{$buyerName} • Status: {$co->order_status} (₱" . number_format((float) $co->total_unit_price, 2) . ').',
                    'created_at'  => $co->updated_at ? Carbon::parse($co->updated_at) : now(),
                    'target_page' => 'sales',
                ];
            }
        }

        return $items;
    }

    /**
     * Role 2: Manager
     */
    protected function buildForManager(int $userId): array
    {
        $items = [];

        // 1. New Appointment Requests & Service Completion Reports
        $bookings = Booking::with(['service', 'client', 'leadTechnician'])
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        foreach ($bookings as $b) {
            $updated = $b->updated_at ? Carbon::parse($b->updated_at) : now();
            $clientName = $b->client?->name ?? 'Customer';
            $srvName = $b->service?->service_name ?? 'AC Service';
            $details = is_array($b->service_details)
                ? $b->service_details
                : (is_string($b->service_details) ? (json_decode($b->service_details, true) ?: []) : []);
            $fb = $details['failed_booking'] ?? null;

            if (($fb['status'] ?? '') === 'Pending Manager Review') {
                $items[] = [
                    'id'          => 'mgr_failed_review_' . $b->booking_id,
                    'category'    => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'       => "Failed Booking Review Needed (#{$b->booking_id})",
                    'message'     => ($fb['submitted_by_name'] ?? 'Technician') . ': ' . Str::limit((string) ($fb['reason'] ?? ''), 110),
                    'created_at'  => ! empty($fb['submitted_at']) ? Carbon::parse($fb['submitted_at']) : $updated,
                    'target_page' => 'bookings',
                ];
                continue;
            }

            $items[] = [
                'id'          => 'mgr_booking_' . $b->booking_id,
                'category'    => $b->booking_status === 'Completed' ? self::CATEGORY_SERVICE_JOBS : self::CATEGORY_APPOINTMENTS,
                'title'       => $b->booking_status === 'Pending'
                    ? 'New Appointment Request'
                    : ($b->booking_status === 'Completed' ? 'Service Completion Report' : "Technician Assignment (#{$b->booking_id})"),
                'message'     => "{$clientName} • {$srvName} ({$b->booking_status})" . ($b->leadTechnician ? " • Tech: {$b->leadTechnician->name}" : ''),
                'created_at'  => $updated,
                'target_page' => 'bookings',
            ];
        }

        // 2. Customer Concerns & Support Messages
        $this->appendCustomerConcerns($items, 'reports');

        // 3. Inventory Low Stock / Damaged Alerts
        if (Schema::hasTable('inventory_items')) {
            $lowStock = DB::table('inventory_items')
                ->where('is_archived', false)
                ->where(function ($q) {
                    $q->whereColumn('quantity_on_hand', '<=', 'reorder_level')
                        ->orWhere('status', 'Lost/Damaged');
                })
                ->orderByDesc('last_updated')
                ->limit(4)
                ->get();

            foreach ($lowStock as $ls) {
                $isDamaged = $ls->status === 'Lost/Damaged';
                $items[] = [
                    'id'          => 'mgr_inv_' . $ls->item_id,
                    'category'    => $isDamaged ? self::CATEGORY_IMPORTANT_ALERTS : self::CATEGORY_TOOLS_INVENTORY,
                    'title'       => $isDamaged ? 'Damaged or Missing Tool' : 'Low Stock Alert',
                    'message'     => $isDamaged
                        ? "{$ls->item_name} was reported as Lost/Damaged."
                        : "{$ls->item_name} is low on stock ({$ls->quantity_on_hand} {$ls->unit} left).",
                    'created_at'  => $ls->last_updated ? Carbon::parse($ls->last_updated) : now(),
                    'target_page' => 'checklists',
                ];
            }
        }

        // 4. Pending Void Requests
        $this->appendVoidRequests($items);

        // 5. Technician Certification Updates
        $this->appendStaffCertificationAlerts($items);

        return $items;
    }

    /**
     * Role 1: Super Admin
     */
    protected function buildForSuperAdmin(int $userId): array
    {
        $items = [];

        // 1. Important System Activities (activity_logs)
        if (Schema::hasTable('activity_logs')) {
            $logs = DB::table('activity_logs as al')
                ->leftJoin('users as u', 'u.user_id', '=', 'al.user_id')
                ->leftJoin('roles as r', 'r.role_id', '=', 'u.role_id')
                ->orderByDesc('al.created_at')
                ->limit(5)
                ->select(['al.*', 'u.given_name', 'u.last_name', 'u.profile_photo_path', 'r.role_name'])
                ->get();

            foreach ($logs as $log) {
                $actorName = trim("{$log->given_name} {$log->last_name}") ?: 'System User';
                $items[] = [
                    'id'                => 'sa_log_' . ($log->log_id ?? $log->id ?? uniqid()),
                    'category'          => self::CATEGORY_USER_ACTIVITIES,
                    'title'             => 'System Activity',
                    'message'           => "{$actorName}: " . Str::limit((string) $log->description, 120),
                    'sender_name'       => $actorName,
                    'sender_role'       => $log->role_name ?? 'Staff',
                    'sender_avatar_url' => $this->resolveUserAvatar($log->profile_photo_path ?? null),
                    'is_user_generated' => true,
                    'created_at'        => $log->created_at ? Carbon::parse($log->created_at) : now(),
                    'target_page'       => 'logs',
                ];
            }
        }

        // 2. Pending Business Account Verifications (User Account Updates)
        $pendingB2b = User::where('account_type', 'business')
            ->where('verification_status', 'pending')
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        foreach ($pendingB2b as $bu) {
            $items[] = [
                'id'                => 'sa_b2b_' . $bu->user_id,
                'category'          => self::CATEGORY_USER_ACTIVITIES,
                'title'             => 'Business Account Verification Needed',
                'message'           => ($bu->company_name ?: $bu->name) . ' submitted business verification documents for review.',
                'sender_name'       => $bu->name,
                'sender_role'       => 'Customer',
                'sender_avatar_url' => $bu->profile_photo_url,
                'is_user_generated' => true,
                'created_at'        => $bu->updated_at ? Carbon::parse($bu->updated_at) : now(),
                'target_page'       => 'business_customer',
            ];
        }

        // 3. Manager Reports to Super Admin
        if (Schema::hasTable('staff_messages')) {
            $mgrReports = DB::table('staff_messages as sm')
                ->join('users as sender', 'sender.user_id', '=', 'sm.sender_id')
                ->where('sm.recipient_id', $userId)
                ->where('sm.subject', 'like', 'Booking #% Report:%')
                ->orderByDesc('sm.created_at')
                ->limit(4)
                ->select(['sm.*', 'sender.given_name', 'sender.last_name', 'sender.profile_photo_path'])
                ->get();

            foreach ($mgrReports as $mr) {
                $senderName = trim("{$mr->given_name} {$mr->last_name}") ?: 'Manager';
                $items[] = [
                    'id'                => 'mgr_report_' . $mr->message_id,
                    'category'          => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'             => $mr->subject,
                    'message'           => Str::limit($mr->body, 130),
                    'sender_name'       => $senderName,
                    'sender_role'       => 'Manager',
                    'sender_avatar_url' => $this->resolveUserAvatar($mr->profile_photo_path ?? null),
                    'is_user_generated' => true,
                    'created_at'        => $mr->created_at ? Carbon::parse($mr->created_at) : now(),
                    'target_page'       => 'bookings',
                    'explicit_read'     => (bool) $mr->is_read,
                ];
            }
        }

        // 4. Critical Business Alerts: Customer Concerns, Void Requests, Certifications
        $this->appendCustomerConcerns($items, 'reports');
        $this->appendVoidRequests($items);
        $this->appendStaffCertificationAlerts($items);

        return $items;
    }

    protected function appendCustomerConcerns(array &$items, string $targetPage): void
    {
        if (Schema::hasTable('customer_complaints')) {
            $complaints = DB::table('customer_complaints as cc')
                ->join('users as c', 'c.user_id', '=', 'cc.customer_id')
                ->leftJoin('bookings as b', 'b.booking_id', '=', 'cc.booking_id')
                ->leftJoin('services as s', 's.service_id', '=', 'b.service_id')
                ->orderByRaw("CASE WHEN cc.status = 'Pending' THEN 0 ELSE 1 END")
                ->orderByDesc('cc.complaint_date')
                ->limit(4)
                ->select(['cc.*', 'c.given_name', 'c.last_name', 'c.profile_photo_path', 's.service_name'])
                ->get();

            foreach ($complaints as $rc) {
                $cName = trim("{$rc->given_name} {$rc->last_name}") ?: 'Customer';
                $isPending = ($rc->status ?? 'Pending') === 'Pending';
                $items[] = [
                    'id'                => 'cust_problem_report_' . $rc->complaint_id,
                    'category'          => self::CATEGORY_IMPORTANT_ALERTS,
                    'title'             => $isPending ? "Customer Concern from {$cName}" : 'Issue Resolved',
                    'message'           => Str::limit($rc->complaint_details, 130),
                    'sender_name'       => $cName,
                    'sender_role'       => 'Customer',
                    'sender_avatar_url' => $this->resolveUserAvatar($rc->profile_photo_path ?? null),
                    'is_user_generated' => true,
                    'created_at'        => $rc->complaint_date ? Carbon::parse($rc->complaint_date) : now(),
                    'target_page'       => $targetPage,
                    'unread'            => $isPending,
                ];
            }
        }

        if (Schema::hasTable('customer_support_messages')) {
            $chats = DB::table('customer_support_messages as m')
                ->join('users as c', 'c.user_id', '=', 'm.customer_id')
                ->where('m.sender_role', 'customer')
                ->where('m.is_read_by_manager', false)
                ->orderByDesc('m.created_at')
                ->limit(3)
                ->select(['m.*', 'c.given_name', 'c.last_name', 'c.profile_photo_path'])
                ->get();

            foreach ($chats as $uc) {
                $cName = trim("{$uc->given_name} {$uc->last_name}") ?: 'Customer';
                $items[] = [
                    'id'                => 'cust_chat_' . $uc->message_id,
                    'category'          => self::CATEGORY_USER_ACTIVITIES,
                    'title'             => "New Message from {$cName}",
                    'message'           => Str::limit($uc->message, 120),
                    'sender_name'       => $cName,
                    'sender_role'       => 'Customer',
                    'sender_avatar_url' => $this->resolveUserAvatar($uc->profile_photo_path ?? null),
                    'is_user_generated' => true,
                    'created_at'        => $uc->created_at ? Carbon::parse($uc->created_at) : now(),
                    'target_page'       => $targetPage,
                    'unread'            => true,
                ];
            }
        }
    }

    protected function appendVoidRequests(array &$items): void
    {
        if (! Schema::hasTable('receipts')) {
            return;
        }

        $voids = DB::table('receipts')
            ->where('status', 'Void Requested')
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        foreach ($voids as $vr) {
            $items[] = [
                'id'          => 'void_req_' . $vr->receipt_id,
                'category'    => self::CATEGORY_PAYMENTS_QUOTATIONS,
                'title'       => "Receipt Void Request: {$vr->receipt_number}",
                'message'     => "Customer: {$vr->customer_name} • ₱" . number_format((float) $vr->amount_paid_now, 2),
                'created_at'  => $vr->updated_at ? Carbon::parse($vr->updated_at) : now(),
                'target_page' => 'sales',
            ];
        }
    }

    protected function appendStaffCertificationAlerts(array &$items): void
    {
        $certs = TechnicianCertification::with('technician')
            ->orderByRaw("CASE WHEN status = 'Renewal Submitted' THEN 0 ELSE 1 END")
            ->orderBy('expiry_date')
            ->limit(4)
            ->get();

        foreach ($certs as $ec) {
            $techName = $ec->technician?->name ?? 'Technician';
            $exp = Carbon::parse($ec->expiry_date);
            $daysLeft = (int) now()->startOfDay()->diffInDays($exp->copy()->startOfDay(), false);
            $isSubmitted = $ec->status === 'Renewal Submitted';

            $items[] = [
                'id'          => 'mgr_cert_' . $ec->certification_id,
                'category'    => self::CATEGORY_MAINTENANCE_REMINDERS,
                'title'       => $isSubmitted
                    ? "Certification Update: {$techName}"
                    : ($daysLeft <= 14 ? "Certification Expiring Soon: {$techName}" : "Certification Update: {$techName}"),
                'message'     => $isSubmitted
                    ? "{$techName} submitted a renewed {$ec->certification_name} for verification."
                    : "{$ec->certification_name} expires on {$exp->format('M d, Y')} ({$daysLeft} days left).",
                'created_at'  => $ec->updated_at ? Carbon::parse($ec->updated_at) : now()->subHours(2),
                'target_page' => 'certificates',
                'is_reminder' => true,
            ];
        }
    }

    protected function appendDatabaseNotifications(int $userId, int $roleId, array &$items): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $rows = DB::table('notifications')
            ->where('notifiable_id', $userId)
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        foreach ($rows as $row) {
            $data = json_decode((string) $row->data, true) ?: [];
            $title = $data['title'] ?? 'Notification';
            $message = $data['message'] ?? '';
            if ($title === '' && $message === '') {
                continue;
            }

            $typeLower = strtolower((string) $row->type);
            $category = self::CATEGORY_IMPORTANT_ALERTS;
            $targetPage = 'dashboard';

            if (str_contains($typeLower, 'forecast') || str_contains($typeLower, 'reminder')) {
                $category = self::CATEGORY_MAINTENANCE_REMINDERS;
                $targetPage = $roleId === 6 ? 'book' : 'dashboard';
            } elseif (str_contains($typeLower, 'ocular') || str_contains($typeLower, 'booking')) {
                $category = self::CATEGORY_APPOINTMENTS;
                $targetPage = 'bookings';
            } elseif (str_contains($typeLower, 'payment') || str_contains($typeLower, 'quotation')) {
                $category = self::CATEGORY_PAYMENTS_QUOTATIONS;
                $targetPage = $roleId === 6 ? 'bookings' : 'sales';
            }

            $items[] = [
                'id'            => 'db_notif_' . $row->id,
                'category'      => $data['category'] ?? $category,
                'title'         => $title,
                'message'       => $message,
                'created_at'    => $row->created_at ? Carbon::parse($row->created_at) : now(),
                'target_page'   => $data['target_page'] ?? $targetPage,
                'explicit_read' => ! is_null($row->read_at),
                'is_reminder'   => $category === self::CATEGORY_MAINTENANCE_REMINDERS,
            ];
        }
    }

    protected function appendAnnouncements(int $userId, int $roleId, array &$items): void
    {
        if (! Schema::hasTable('announcements')) {
            return;
        }

        $hasAudienceCols = Schema::hasColumn('announcements', 'audience_type');

        $rows = DB::table('announcements as a')
            ->leftJoin('users as u', 'u.user_id', '=', 'a.created_by')
            ->leftJoin('roles as r', 'r.role_id', '=', 'u.role_id')
            ->orderByDesc('a.created_at')
            ->limit(25)
            ->select([
                'a.*',
                'u.given_name',
                'u.last_name',
                'u.profile_photo_path',
                'u.role_id as creator_role_id',
                'r.role_name as creator_role_name',
            ])
            ->get();

        $readIds = Schema::hasTable('announcement_reads')
            ? DB::table('announcement_reads')
                ->where('user_id', $userId)
                ->pluck('announcement_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];
        $readLookup = array_flip($readIds);

        $count = 0;
        foreach ($rows as $a) {
            if (! $this->isAnnouncementVisibleToUser($a, $userId, $roleId, $hasAudienceCols)) {
                continue;
            }

            $senderName = trim("{$a->given_name} {$a->last_name}") ?: 'Management';
            $senderRole = ((int) $a->creator_role_id === 7)
                ? 'Head Technician'
                : ($a->creator_role_name ?: (self::ROLE_LABELS[(int) $a->creator_role_id] ?? 'Staff'));

            $items[] = [
                'id'                => 'ann_' . $a->id,
                'category'          => self::CATEGORY_ANNOUNCEMENTS,
                'title'             => $a->title,
                'message'           => Str::limit((string) $a->message, 150),
                'sender_name'       => $senderName,
                'sender_role'       => $senderRole,
                'sender_avatar_url' => $this->resolveUserAvatar($a->profile_photo_path ?? null),
                'is_user_generated' => true,
                'created_at'        => $a->created_at ? Carbon::parse($a->created_at) : now(),
                'target_page'       => 'announcements',
                'explicit_read'     => isset($readLookup[(int) $a->id]),
            ];

            $count++;
            if ($count >= 8) {
                break;
            }
        }
    }

    public function isAnnouncementVisibleToUser(object $announcement, int $userId, int $roleId, bool $hasAudienceCols = true): bool
    {
        if ((int) ($announcement->created_by ?? 0) === $userId) {
            return true;
        }

        if ($hasAudienceCols) {
            $audienceType = $announcement->audience_type ?? null;
            $roleIds = is_string($announcement->target_role_ids ?? null)
                ? json_decode($announcement->target_role_ids, true)
                : ($announcement->target_role_ids ?? null);
            $userIds = is_string($announcement->target_user_ids ?? null)
                ? json_decode($announcement->target_user_ids, true)
                : ($announcement->target_user_ids ?? null);

            if ($audienceType === 'users' && is_array($userIds)) {
                return in_array($userId, array_map('intval', $userIds), true);
            }

            if ($audienceType === 'roles' && is_array($roleIds)) {
                return in_array($roleId, array_map('intval', $roleIds), true);
            }

            if ($audienceType === 'all') {
                return true;
            }
        }

        if (is_null($announcement->target_role_id)) {
            return true;
        }

        $targetRoleId = (int) $announcement->target_role_id;
        if ($roleId === 7 && in_array($targetRoleId, [5, 7], true)) {
            return true;
        }

        return $targetRoleId === $roleId;
    }

    protected function resolveUserAvatar(?string $profilePhotoPath): ?string
    {
        if (empty($profilePhotoPath)) {
            return null;
        }

        if (str_starts_with($profilePhotoPath, 'http://') || str_starts_with($profilePhotoPath, 'https://')) {
            return $profilePhotoPath;
        }

        $relativePath = ltrim($profilePhotoPath, '/');
        if (! File::exists(public_path($relativePath))) {
            return null;
        }

        return '/profile/avatar/' . basename($relativePath);
    }

    protected function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) === 0) {
            return 'U';
        }
        if (count($parts) === 1) {
            return strtoupper(substr($parts[0], 0, 2));
        }

        return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
    }

    protected function formatFriendlyTime(Carbon $dt): string
    {
        $now = now();
        if ($dt->gt($now)) {
            return $dt->diffForHumans();
        }

        $diffSeconds = (int) $dt->diffInSeconds($now);
        if ($diffSeconds < 60) {
            return 'Just now';
        }

        $diffMinutes = (int) $dt->diffInMinutes($now);
        if ($diffMinutes < 60) {
            return $diffMinutes === 1 ? '1 minute ago' : "{$diffMinutes} minutes ago";
        }

        if ($dt->isToday()) {
            $diffHours = (int) $dt->diffInHours($now);
            return $diffHours === 1 ? '1 hour ago' : "{$diffHours} hours ago";
        }

        if ($dt->isYesterday()) {
            return 'Yesterday';
        }

        return $dt->format('F j, Y');
    }

    protected function resolveDateGroup(Carbon $dt): string
    {
        if ($dt->isToday()) {
            return 'Today';
        }
        if ($dt->isYesterday()) {
            return 'Yesterday';
        }
        if ($dt->greaterThanOrEqualTo(now()->startOfWeek())) {
            return 'Earlier This Week';
        }

        return 'Previous Notifications';
    }
}
