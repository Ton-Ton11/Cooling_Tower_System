<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\BusinessVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

abstract class SuperAdminBaseController extends Controller
{
    protected const ROLE_LABELS = [
        1 => 'Super Admin',
        2 => 'Manager',
        3 => 'Admin Assistant',
        4 => 'Tools Man',
        5 => 'Technician',
        6 => 'Customer',
        7 => 'Head Technician',
    ];

    protected const STAFF_ROLE_IDS = [2, 3, 4, 5, 7];

    protected const BOOKING_ASSIGNABLE_STATUSES = [
        'Approved',
        'Payment Incomplete',
        'Reschedule Notice',
    ];

    protected const INVENTORY_ITEM_TYPES = ['Tool', 'Material', 'Spare Part'];

    protected const INVENTORY_MODES = ['worker', 'sale'];

    protected const TOOL_SUBTYPES = ['power', 'hand'];

    protected const AC_TYPES = ['Window', 'Split', 'Cassette', 'Floor Mounted', 'Ceiling Suspended'];

    protected const AC_MOTOR_TYPES = ['Inverter', 'Non-Inverter'];

    protected const AC_STATUSES = ['Available', 'Reserved', 'Sold', 'Order Base', 'Defect', 'Archived'];

    protected const DOCUMENT_STATUSES = ['Draft', 'Exported', 'Finalized'];

    // ─── Authorization ───

    protected function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user() && (int) $request->user()->role_id === 1, 403);
    }

    // ─── Payload Normalizers ───

    protected function resolveRoleIdFromRequest(Request $request, string $roleIdKey, string $roleLabelKey): ?int
    {
        $roleId = $request->input($roleIdKey);

        if ($roleId !== null && $roleId !== '') {
            return (int) $roleId;
        }

        $roleLabel = $request->input($roleLabelKey);

        if ($roleLabel === null || $roleLabel === '') {
            return null;
        }

        $roleId = array_search($roleLabel, self::ROLE_LABELS, true);

        return $roleId === false ? null : (int) $roleId;
    }

    protected function normalizeStaffPayload(Request $request): array
    {
        $payload = $request->all();

        if (! array_key_exists('role_id', $payload) && ! empty($payload['role'])) {
            $payload['role_id'] = array_search($payload['role'], self::ROLE_LABELS, true) ?: null;
        }

        return $payload;
    }

    protected function normalizeBookingAssignmentPayload(Request $request): array
    {
        $payload = $request->all();

        if (! array_key_exists('assigned_tech_id', $payload) && array_key_exists('technician_id', $payload)) {
            $payload['assigned_tech_id'] = $payload['technician_id'];
        }

        return $payload;
    }

    protected function normalizeDocumentPayload(Request $request): array
    {
        $payload = $request->all();

        if (! array_key_exists('service_name', $payload) && array_key_exists('service', $payload)) {
            $payload['service_name'] = $payload['service'];
        }

        return $payload;
    }

    protected function normalizeAnnouncementPayload(Request $request): array
    {
        $payload = $request->all();

        $audienceType = $payload['audience_type'] ?? null;

        if (! $audienceType) {
            if (! empty($payload['target_user_ids']) && is_array($payload['target_user_ids'])) {
                $audienceType = 'users';
            } elseif (! empty($payload['target_role_ids']) && is_array($payload['target_role_ids'])) {
                $audienceType = 'roles';
            }
        }

        if (! array_key_exists('target_role_id', $payload)) {
            $targetRole = $payload['target_role'] ?? null;

            if ($targetRole === 'All Staff' || $targetRole === 'Everyone' || $targetRole === null || $targetRole === '') {
                $payload['target_role_id'] = null;
            } elseif ($targetRole) {
                $payload['target_role_id'] = array_search($targetRole, self::ROLE_LABELS, true) ?: null;
            }
        }

        if (! $audienceType) {
            $audienceType = ! empty($payload['target_role_id']) ? 'roles' : 'all';
        }

        $payload['audience_type'] = in_array($audienceType, ['all', 'roles', 'users'], true) ? $audienceType : 'all';

        if ($payload['audience_type'] === 'roles') {
            $roleIds = $payload['target_role_ids'] ?? (! empty($payload['target_role_id']) ? [(int) $payload['target_role_id']] : []);
            $roleIds = array_values(array_unique(array_map('intval', is_array($roleIds) ? $roleIds : [])));
            $payload['target_role_ids'] = $roleIds;
            $payload['target_role_id'] = count($roleIds) === 1 ? $roleIds[0] : null;
            $payload['target_user_ids'] = null;
        } elseif ($payload['audience_type'] === 'users') {
            $userIds = array_values(array_unique(array_map('intval', is_array($payload['target_user_ids'] ?? null) ? $payload['target_user_ids'] : [])));
            $payload['target_user_ids'] = $userIds;
            $payload['target_role_ids'] = null;
            $payload['target_role_id'] = null;
        } else {
            $payload['target_role_id'] = null;
            $payload['target_role_ids'] = null;
            $payload['target_user_ids'] = null;
        }

        return $payload;
    }

    protected function validateAndInsertAnnouncement(Request $request): array
    {
        $payload = $this->normalizeAnnouncementPayload($request);

        $validated = validator($payload, [
            'title'             => ['required', 'string', 'max:255'],
            'message'           => ['required', 'string'],
            'audience_type'     => ['required', 'in:all,roles,users'],
            'target_role_id'    => ['nullable', \Illuminate\Validation\Rule::in(array_keys(self::ROLE_LABELS))],
            'target_role_ids'   => ['nullable', 'array'],
            'target_role_ids.*' => ['integer', \Illuminate\Validation\Rule::in(array_keys(self::ROLE_LABELS))],
            'target_user_ids'   => ['nullable', 'array'],
            'target_user_ids.*' => ['integer', 'exists:users,user_id'],
        ])->validate();

        $insert = [
            'created_by'     => (int) $request->user()->user_id,
            'title'          => $validated['title'],
            'message'        => $validated['message'],
            'target_role_id' => $validated['target_role_id'] ?? null,
            'created_at'     => now(),
            'updated_at'     => now(),
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('announcements', 'audience_type')) {
            $insert['audience_type'] = $validated['audience_type'];
            $insert['target_role_ids'] = ! empty($validated['target_role_ids']) ? json_encode($validated['target_role_ids']) : null;
            $insert['target_user_ids'] = ! empty($validated['target_user_ids']) ? json_encode($validated['target_user_ids']) : null;
        }

        $id = DB::table('announcements')->insertGetId($insert);
        \App\Services\AnnouncementReadService::markAsRead((int) $request->user()->user_id, [$id]);

        return [$id, $validated];
    }

    protected function normalizeSparePartPayload(Request $request): array
    {
        $payload = $request->all();

        if (! array_key_exists('item_name', $payload) && array_key_exists('part_name', $payload)) {
            $payload['item_name'] = $payload['part_name'];
        }

        if (! array_key_exists('quantity_on_hand', $payload) && array_key_exists('qty', $payload)) {
            $payload['quantity_on_hand'] = $payload['qty'];
        }

        if (! array_key_exists('supplier_name', $payload) && array_key_exists('supplier', $payload)) {
            $payload['supplier_name'] = $payload['supplier'];
        }

        return $payload;
    }

    // ─── Query Builders ───

    protected function staffBaseQuery()
    {
        return DB::table('users')
            ->leftJoin('roles', 'roles.role_id', '=', 'users.role_id')
            ->leftJoin('technician_details', 'technician_details.user_id', '=', 'users.user_id')
            ->select([
                'users.user_id',
                'users.role_id',
                'users.given_name',
                'users.middle_name',
                'users.last_name',
                'users.birthdate',
                'users.sex',
                'users.address',
                'users.contact_number',
                'users.email',
                'users.created_at',
                'users.updated_at',
                'users.is_active',
                'roles.role_name',
                'technician_details.certificate_expiry',
            ]);
    }

    protected function businessCustomersBaseQuery()
    {
        return DB::table('users')
            ->leftJoin('users as verifiers', 'verifiers.user_id', '=', 'users.verified_by')
            ->where('users.role_id', 6)
            ->where('users.account_type', 'business')
            ->select([
                'users.user_id',
                'users.role_id',
                'users.account_type',
                'users.company_name',
                'users.representative_role',
                'users.tin',
                'users.business_permit_path',
                'users.verification_status',
                'users.verification_rejection_reason',
                'users.verification_invalid_fields',
                'users.resubmission_attempts',
                'users.last_resubmitted_at',
                'users.verified_at',
                'users.verified_by',
                'users.given_name',
                'users.middle_name',
                'users.last_name',
                'users.address',
                'users.contact_number',
                'users.email',
                'users.is_active',
                'users.created_at',
                'users.updated_at',
                'verifiers.given_name as verifier_given_name',
                'verifiers.middle_name as verifier_middle_name',
                'verifiers.last_name as verifier_last_name',
            ]);
    }

    protected function mapBusinessCustomers(Collection $rows): Collection
    {
        return $rows->map(function ($row) {
            $permitPath = $row->business_permit_path ?? null;
            $permitUrl = null;
            if (! empty($permitPath)) {
                $clean = ltrim(preg_replace('#^/?storage/#i', '', $permitPath), '/');
                $permitUrl = \Illuminate\Support\Facades\File::exists(public_path($clean))
                    ? '/' . $clean
                    : '/storage/' . $clean;
            }

            $status = strtolower((string) ($row->verification_status ?? 'pending'));
            $statusLabel = match ($status) {
                'approved' => 'Valid',
                'rejected' => 'Invalid',
                default => 'Pending',
            };
            $invalidFields = BusinessVerificationService::normalizeInvalidFields($row->verification_invalid_fields ?? null);
            $maxDailyAttempts = BusinessVerificationService::MAX_DAILY_ATTEMPTS;
            $tz = config('app.timezone', 'Asia/Manila');
            $attemptsToday = (! empty($row->last_resubmitted_at) && Carbon::parse($row->last_resubmitted_at)->timezone($tz)->isToday())
                ? (int) ($row->resubmission_attempts ?? 0)
                : 0;
            $remainingToday = max(0, $maxDailyAttempts - $attemptsToday);

            return [
                'user_id' => (int) $row->user_id,
                'role_id' => (int) $row->role_id,
                'account_type' => $row->account_type ?? 'business',
                'company_name' => $row->company_name,
                'representative_role' => $row->representative_role,
                'tin' => $row->tin,
                'business_permit_path' => $permitPath,
                'business_permit_url' => $permitUrl,
                'verification_status' => $status,
                'verification_status_label' => $statusLabel,
                'verification_rejection_reason' => $row->verification_rejection_reason,
                'verification_invalid_fields' => $invalidFields,
                'structured_address' => BusinessVerificationService::parseStructuredAddress($row->address ?? null),
                'resubmission_attempts' => (int) ($row->resubmission_attempts ?? 0),
                'attempts_used_today' => $attemptsToday,
                'remaining_daily_attempts' => $remainingToday,
                'max_daily_attempts' => $maxDailyAttempts,
                'last_resubmitted_at' => $row->last_resubmitted_at ?? null,
                'verified_at' => $row->verified_at,
                'verified_by' => $row->verified_by ? (int) $row->verified_by : null,
                'verified_by_name' => ! empty($row->verifier_given_name)
                    ? $this->formatName($row->verifier_given_name, $row->verifier_middle_name ?? null, $row->verifier_last_name ?? '')
                    : null,
                'given_name' => $row->given_name,
                'middle_name' => $row->middle_name,
                'last_name' => $row->last_name,
                'full_name' => $this->formatName($row->given_name, $row->middle_name, $row->last_name),
                'address' => $row->address,
                'contact_number' => $row->contact_number,
                'email' => $row->email,
                'is_active' => $row->is_active === null ? true : (bool) $row->is_active,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->values();
    }

    protected function handleBusinessCustomersIndex(Request $request): JsonResponse
    {
        $query = $this->businessCustomersBaseQuery()
            ->orderByRaw("CASE WHEN users.verification_status = 'pending' THEN 0 WHEN users.verification_status = 'rejected' THEN 1 ELSE 2 END")
            ->orderByDesc('users.created_at');

        if ($status = strtolower(trim((string) $request->input('status', '')))) {
            $normalizedFilter = match ($status) {
                'valid', 'approved' => 'approved',
                'invalid', 'rejected' => 'rejected',
                'pending' => 'pending',
                default => null,
            };
            if ($normalizedFilter) {
                $query->where('users.verification_status', $normalizedFilter);
            }
        }

        $customers = $this->mapBusinessCustomers($query->get());

        return response()->json([
            'data' => $customers,
            'meta' => [
                'pending_count' => $customers->where('verification_status', 'pending')->count(),
                'approved_count' => $customers->where('verification_status', 'approved')->count(),
                'rejected_count' => $customers->where('verification_status', 'rejected')->count(),
                'registration_fields' => BusinessVerificationService::REGISTRATION_FIELDS,
                'max_daily_attempts' => BusinessVerificationService::MAX_DAILY_ATTEMPTS,
            ],
        ]);
    }

    protected function handleVerifyBusinessCustomer(Request $request, int $userId): JsonResponse
    {
        $rawStatus = strtolower(trim((string) ($request->input('status') ?? $request->input('verification_status') ?? $request->input('action') ?? '')));
        $normalizedStatus = match ($rawStatus) {
            'approve', 'approved', 'valid' => 'approved',
            'reject', 'rejected', 'invalid' => 'rejected',
            'pending', 'undo' => 'pending',
            default => $rawStatus,
        };

        $request->merge(['verification_status' => $normalizedStatus]);

        $validated = $request->validate([
            'verification_status' => ['required', Rule::in(['approved', 'rejected', 'pending'])],
            'rejection_reason' => [
                Rule::requiredIf($normalizedStatus === 'rejected'),
                'nullable',
                'string',
                'max:500',
            ],
            'invalid_fields' => [
                Rule::requiredIf($normalizedStatus === 'rejected'),
                'nullable',
                'array',
                'min:1',
            ],
            'invalid_fields.*' => ['string', Rule::in(BusinessVerificationService::validFieldKeys())],
        ], [
            'rejection_reason.required' => 'Please enter a reason why the business customer is invalid.',
            'invalid_fields.required' => 'Please select at least one invalid registration field.',
            'invalid_fields.min' => 'Please select at least one invalid registration field.',
        ]);

        $customer = DB::table('users')
            ->where('user_id', $userId)
            ->where('role_id', 6)
            ->first();

        if (! $customer) {
            throw ValidationException::withMessages([
                'user_id' => ['Customer account not found.'],
            ]);
        }

        $isApproved = $validated['verification_status'] === 'approved';
        $isPending = $validated['verification_status'] === 'pending';
        $rejectionReason = $validated['verification_status'] === 'rejected'
            ? trim((string) ($validated['rejection_reason'] ?? ''))
            : null;
        $invalidFields = $validated['verification_status'] === 'rejected'
            ? BusinessVerificationService::normalizeInvalidFields($validated['invalid_fields'] ?? [])
            : [];

        if ($validated['verification_status'] === 'rejected' && empty($invalidFields)) {
            throw ValidationException::withMessages([
                'invalid_fields' => ['Please select at least one invalid registration field.'],
            ]);
        }

        DB::table('users')
            ->where('user_id', $userId)
            ->update([
                'verification_status' => $validated['verification_status'],
                'verification_rejection_reason' => $rejectionReason ?: null,
                'verification_invalid_fields' => $validated['verification_status'] === 'rejected' ? json_encode($invalidFields) : null,
                'verified_at' => $isPending ? null : now(),
                'verified_by' => $isPending ? null : (int) $request->user()->user_id,
                'updated_at' => now(),
            ]);

        $fieldLabels = array_map(
            fn ($key) => BusinessVerificationService::REGISTRATION_FIELDS[$key] ?? $key,
            $invalidFields
        );

        $this->logActivity(
            (int) $request->user()->user_id,
            $isApproved ? 'APPROVE' : 'UPDATE',
            sprintf(
                '%s Business Customer account for "%s" (TIN: %s, Rep: %s)%s%s.',
                $isApproved ? 'Verified as Valid' : ($isPending ? 'Reverted to Pending' : 'Marked as Invalid'),
                $customer->company_name ?: 'Company',
                $customer->tin ?: 'N/A',
                $this->formatName($customer->given_name, $customer->middle_name, $customer->last_name),
                (! $isApproved && ! $isPending && ! empty($fieldLabels)) ? ' — Invalid Fields: ' . implode(', ', $fieldLabels) : '',
                (! $isApproved && ! $isPending && $rejectionReason) ? " — Reason: {$rejectionReason}" : ''
            )
        );

        $updated = $this->businessCustomersBaseQuery()->where('users.user_id', $userId)->first();

        return response()->json([
            'message' => $isApproved
                ? sprintf('Business account for "%s" has been verified as valid.', $customer->company_name ?: 'Customer')
                : ($isPending
                    ? sprintf('Verification for "%s" reverted to pending.', $customer->company_name ?: 'Customer')
                    : sprintf('Business account for "%s" marked as invalid.', $customer->company_name ?: 'Customer')),
            'data' => $updated ? $this->mapBusinessCustomers(collect([$updated]))->first() : null,
        ]);
    }

    protected function latestPaymentSubquery()
    {
        return DB::table('payment as p1')
            ->select([
                'p1.booking_id',
                'p1.payment_id',
                'p1.payment_status',
                'p1.payment_method',
                'p1.reference_number',
                'p1.payment_date',
                DB::raw('(SELECT COALESCE(MAX(p2.booking_price), 0) FROM payment as p2 WHERE p2.booking_id = p1.booking_id) as booking_price'),
                DB::raw('(SELECT COALESCE(MAX(p2.spare_parts_price), 0) FROM payment as p2 WHERE p2.booking_id = p1.booking_id) as spare_parts_price'),
                DB::raw('(SELECT COALESCE(SUM(p2.amount_paid), 0) FROM payment as p2 WHERE p2.booking_id = p1.booking_id AND p2.payment_status != "Returned") as amount_paid'),
            ])
            ->whereRaw('p1.payment_id = (SELECT MAX(p3.payment_id) FROM payment as p3 WHERE p3.booking_id = p1.booking_id)');
    }

    protected function latestFeedbackSubquery()
    {
        return DB::table('customer_feedback_and_ratings as f1')
            ->select(['f1.booking_id', 'f1.rating', 'f1.feedback'])
            ->whereRaw('f1.feedback_id = (SELECT MAX(f2.feedback_id) FROM customer_feedback_and_ratings as f2 WHERE f2.booking_id = f1.booking_id)');
    }

    protected function bookingsBaseQuery()
    {
        return DB::table('bookings')
            ->join('users as clients', 'clients.user_id', '=', 'bookings.client_id')
            ->join('services', 'services.service_id', '=', 'bookings.service_id')
            ->leftJoin('users as technicians', 'technicians.user_id', '=', 'bookings.assigned_tech_id')
            ->leftJoin('users as lead_tech', 'lead_tech.user_id', '=', 'bookings.lead_technician_id')
            ->leftJoin('users as assistant_tech', 'assistant_tech.user_id', '=', 'bookings.assistant_technician_id')
            ->leftJoin('technician_teams', 'technician_teams.team_id', '=', 'bookings.assigned_team_id')
            ->leftJoin('users as assigners', 'assigners.user_id', '=', 'bookings.assigned_by')
            ->leftJoin('service_reports', 'service_reports.booking_id', '=', 'bookings.booking_id')
            ->leftJoinSub($this->latestPaymentSubquery(), 'payment', function ($join) {
                $join->on('payment.booking_id', '=', 'bookings.booking_id');
            })
            ->leftJoinSub($this->latestFeedbackSubquery(), 'feedback', function ($join) {
                $join->on('feedback.booking_id', '=', 'bookings.booking_id');
            })
            ->select([
                'bookings.booking_id',
                'bookings.client_id',
                'bookings.assigned_tech_id',
                'bookings.lead_technician_id',
                'bookings.assistant_technician_id',
                'bookings.assigned_team_id',
                'bookings.assigned_by',
                'bookings.assigned_at',
                'bookings.scheduled_date',
                'bookings.alternative_schedule',
                'bookings.booking_status',
                'bookings.quotation_status',
                'bookings.service_payment_method',
                'bookings.service_details',
                'bookings.units_data',
                'bookings.quotation_data',
                'bookings.notes',
                'bookings.cancellation_reason',
                'bookings.created_at',
                'services.service_id',
                'services.service_name',
                'services.base_price',
                'payment.payment_status',
                'payment.payment_method',
                'payment.reference_number as payment_reference_number',
                'payment.amount_paid',
                'payment.payment_date',
                'service_reports.report_id as service_report_id',
                'service_reports.status as service_report_status',
                'service_reports.diagnosis as service_report_diagnosis',
                'service_reports.work_done as service_report_work_done',
                'service_reports.parts_replaced as service_report_parts_replaced',
                'service_reports.ac_brand as service_report_ac_brand',
                'service_reports.ac_type as service_report_ac_type',
                'service_reports.recommendations as service_report_remarks',
                'service_reports.job_started_at',
                'service_reports.job_completed_at',
                'feedback.rating',
                'feedback.feedback as feedback_text',
                'clients.given_name as client_given_name',
                'clients.middle_name as client_middle_name',
                'clients.last_name as client_last_name',
                'clients.address as client_address',
                'clients.contact_number as client_contact_number',
                'clients.email as client_email',
                'technicians.user_id as tech_user_id',
                'technicians.given_name as tech_given_name',
                'technicians.middle_name as tech_middle_name',
                'technicians.last_name as tech_last_name',
                'lead_tech.user_id as lead_tech_user_id',
                'lead_tech.given_name as lead_tech_given_name',
                'lead_tech.middle_name as lead_tech_middle_name',
                'lead_tech.last_name as lead_tech_last_name',
                'assistant_tech.user_id as assistant_tech_user_id',
                'assistant_tech.given_name as assistant_tech_given_name',
                'assistant_tech.middle_name as assistant_tech_middle_name',
                'assistant_tech.last_name as assistant_tech_last_name',
                'technician_teams.team_name as assigned_team_name',
                'assigners.given_name as assigner_given_name',
                'assigners.middle_name as assigner_middle_name',
                'assigners.last_name as assigner_last_name',
            ]);
    }

    protected function salesRecordsBaseQuery()
    {
        return DB::table('bookings')
            ->join('users as clients', 'clients.user_id', '=', 'bookings.client_id')
            ->join('services', 'services.service_id', '=', 'bookings.service_id')
            ->leftJoin('users as assigners', 'assigners.user_id', '=', 'bookings.assigned_by')
            ->leftJoinSub($this->latestPaymentSubquery(), 'payment', function ($join) {
                $join->on('payment.booking_id', '=', 'bookings.booking_id');
            })
            ->leftJoinSub($this->latestFeedbackSubquery(), 'feedback', function ($join) {
                $join->on('feedback.booking_id', '=', 'bookings.booking_id');
            })
            ->select([
                'bookings.booking_id',
                'bookings.client_id',
                'bookings.service_id',
                'bookings.assigned_by',
                'bookings.scheduled_date',
                'bookings.booking_status',
                'bookings.quotation_status',
                'bookings.cancellation_reason',
                'bookings.service_payment_method',
                'bookings.service_details',
                'bookings.notes as booking_notes',
                'bookings.created_at',
                'services.service_name',
                'services.category as service_category',
                'services.base_price',
                'payment.amount_paid',
                'payment.booking_price',
                'payment.spare_parts_price',
                'payment.payment_method',
                'payment.payment_status',
                'payment.payment_date',
                'feedback.rating',
                'feedback.feedback',
                'clients.given_name as client_given_name',
                'clients.middle_name as client_middle_name',
                'clients.last_name as client_last_name',
                'clients.contact_number as client_contact_number',
                'clients.address as client_address',
                'assigners.given_name as assigner_given_name',
                'assigners.middle_name as assigner_middle_name',
                'assigners.last_name as assigner_last_name',
                'assigners.role_id as assigner_role_id',
            ]);
    }

    protected function documentsBaseQuery()
    {
        return DB::table('documents')
            ->leftJoin('users as creators', 'creators.user_id', '=', 'documents.created_by')
            ->select([
                'documents.*',
                'creators.given_name as creator_given_name',
                'creators.middle_name as creator_middle_name',
                'creators.last_name as creator_last_name',
            ]);
    }

    protected function announcementsBaseQuery()
    {
        $cols = [
            'announcements.id',
            'announcements.created_by',
            'announcements.title',
            'announcements.message',
            'announcements.target_role_id',
            'announcements.created_at',
            'announcements.updated_at',
            'creators.given_name as creator_given_name',
            'creators.middle_name as creator_middle_name',
            'creators.last_name as creator_last_name',
            'creators.profile_photo_path as creator_profile_photo_path',
            'creators.role_id as creator_role_id',
            'roles.role_name',
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('announcements', 'audience_type')) {
            $cols[] = 'announcements.audience_type';
            $cols[] = 'announcements.target_role_ids';
            $cols[] = 'announcements.target_user_ids';
        }

        return DB::table('announcements')
            ->join('users as creators', 'creators.user_id', '=', 'announcements.created_by')
            ->leftJoin('roles', 'roles.role_id', '=', 'announcements.target_role_id')
            ->select($cols);
    }

    protected function activityLogsBaseQuery()
    {
        return DB::table('activity_logs')
            ->join('users', 'users.user_id', '=', 'activity_logs.user_id')
            ->leftJoin('roles', 'roles.role_id', '=', 'users.role_id')
            ->select([
                'activity_logs.id',
                'activity_logs.user_id',
                'activity_logs.action_type',
                'activity_logs.description',
                'activity_logs.created_at',
                'users.role_id',
                'users.given_name',
                'users.middle_name',
                'users.last_name',
                'roles.role_name',
            ]);
    }

    // ─── Collection Helpers ───

    protected function techniciansCollection(): Collection
    {
        $statusByTech = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('technician_status_schedules')) {
            $statusByTech = \App\Models\TechnicianStatusSchedule::query()
                ->active()
                ->orderByDesc('id')
                ->get()
                ->groupBy('technician_id');
        }

        return $this->staffBaseQuery()
            ->whereIn('users.role_id', [5, 7])
            ->where(function ($query) {
                $query->whereNull('users.is_active')->orWhere('users.is_active', 1);
            })
            ->orderBy('users.last_name')
            ->get()
            ->map(function ($tech) use ($statusByTech) {
                $tid = (int) $tech->user_id;
                $schedules = ($statusByTech->get($tid) ?? collect())
                    ->map(fn ($s) => $s->toSummaryArray())
                    ->values()
                    ->all();

                return [
                    'user_id' => $tid,
                    'role_id' => (int) $tech->role_id,
                    'role_name' => $tech->role_name ?? 'Technician',
                    'given_name' => $tech->given_name,
                    'middle_name' => $tech->middle_name,
                    'last_name' => $tech->last_name,
                    'full_name' => $this->formatName($tech->given_name, $tech->middle_name, $tech->last_name),
                    'certificate_expiry' => $tech->certificate_expiry,
                    'status_schedules' => $schedules,
                ];
            })
            ->values();
    }

    protected function adminAssistantsCollection(): Collection
    {
        return $this->staffBaseQuery()
            ->where('users.role_id', 3)
            ->where(function ($query) {
                $query->whereNull('users.is_active')->orWhere('users.is_active', 1);
            })
            ->orderBy('users.last_name')
            ->get()
            ->map(function ($staff) {
                return [
                    'user_id' => (int) $staff->user_id,
                    'role_id' => (int) $staff->role_id,
                    'role_name' => $staff->role_name ?? 'Admin Assistant',
                    'given_name' => $staff->given_name,
                    'middle_name' => $staff->middle_name,
                    'last_name' => $staff->last_name,
                    'full_name' => $this->formatName($staff->given_name, $staff->middle_name, $staff->last_name),
                ];
            })
            ->values();
    }

    protected function unitOrdersCollection(): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders')) {
            return collect();
        }

        $techNamesById = DB::table('users')
            ->whereIn('role_id', [5, 7])
            ->get(['user_id', 'given_name', 'middle_name', 'last_name'])
            ->mapWithKeys(fn ($t) => [
                (int) $t->user_id => $this->formatName($t->given_name, $t->middle_name, $t->last_name),
            ]);

        return DB::table('ac_unit_orders as o')
            ->join('users as c', 'c.user_id', '=', 'o.client_id')
            ->join('ac_units_inventory as u', 'u.ac_unit_id', '=', 'o.ac_unit_id')
            ->leftJoin('bookings as ob', 'ob.booking_id', '=', 'o.ocular_booking_id')
            ->leftJoin('bookings as ib', 'ib.booking_id', '=', 'o.installation_booking_id')
            ->leftJoin('users as dp_rev', 'dp_rev.user_id', '=', 'o.down_payment_reviewed_by')
            ->select([
                'o.*',
                'c.given_name as client_given_name',
                'c.middle_name as client_middle_name',
                'c.last_name as client_last_name',
                'c.email as client_email',
                'c.contact_number as client_contact_number',
                'c.address as client_address',
                'c.account_type as client_account_type',
                'c.company_name as client_company_name',
                'u.brand as unit_brand',
                'u.model as unit_model',
                'u.serial_number as unit_serial_number',
                'u.horsepower as unit_horsepower',
                'u.ac_type as unit_ac_type',
                'u.motor_type as unit_motor_type',
                'u.status as unit_inventory_status',
                'u.image_path as unit_image_path',
                'u.warranty_period as unit_warranty_period',
                'ob.lead_technician_id as ocular_lead_tech_id',
                'ob.assigned_tech_id as ocular_assigned_tech_id',
                'ob.service_details as ocular_service_details',
                'ib.scheduled_date as installation_scheduled_date',
                'ib.booking_status as installation_booking_status',
                'dp_rev.given_name as dp_rev_given_name',
                'dp_rev.middle_name as dp_rev_middle_name',
                'dp_rev.last_name as dp_rev_last_name',
            ])
            ->orderByDesc('o.order_id')
            ->get()
            ->map(function ($o) use ($techNamesById) {
                $clientName = $this->formatName($o->client_given_name, $o->client_middle_name, $o->client_last_name);
                $reviewerName = ! empty($o->dp_rev_given_name) || ! empty($o->dp_rev_last_name)
                    ? $this->formatName($o->dp_rev_given_name, $o->dp_rev_middle_name, $o->dp_rev_last_name)
                    : null;
                $ocularLeadId = $o->ocular_lead_tech_id ?: ($o->ocular_assigned_tech_id ?: null);
                if (! $ocularLeadId && ! empty($o->ocular_service_details)) {
                    $obDetails = is_string($o->ocular_service_details)
                        ? (json_decode($o->ocular_service_details, true) ?: [])
                        : (array) $o->ocular_service_details;
                    foreach (($obDetails['ocular_personnel'] ?? []) as $p) {
                        $pRole = (int) ($p['role_id'] ?? 0);
                        if (in_array($pRole, [5, 7], true) || ($p['personnel_role'] ?? '') === 'technician') {
                            $ocularLeadId = (int) ($p['user_id'] ?? 0) ?: null;
                            if ($ocularLeadId) {
                                break;
                            }
                        }
                    }
                }
                $ocularLeadId = $ocularLeadId ? (int) $ocularLeadId : null;
                $ocularLeadName = $ocularLeadId ? ($techNamesById->get($ocularLeadId) ?? "Technician #{$ocularLeadId}") : null;

                $dpAmount = (float) ($o->down_payment_amount ?? 0);
                $remBal = (float) ($o->remaining_unit_balance ?? 0);
                $canUndoReview = in_array((string) $o->order_status, ['Pending Fulfillment Selection', 'Down Payment Rejected'], true)
                    && empty($o->fulfillment_type)
                    && empty($o->installation_booking_id);

                return [
                    'order_id' => (int) $o->order_id,
                    'ocular_booking_id' => $o->ocular_booking_id ? (int) $o->ocular_booking_id : null,
                    'installation_booking_id' => $o->installation_booking_id ? (int) $o->installation_booking_id : null,
                    'installation_scheduled_date' => $o->installation_scheduled_date ?? null,
                    'installation_booking_status' => $o->installation_booking_status ?? null,
                    'ocular_lead_technician_id' => $ocularLeadId,
                    'ocular_lead_technician_name' => $ocularLeadName,
                    'client_id' => (int) $o->client_id,
                    'client_name' => $clientName,
                    'customer_name' => $clientName,
                    'client_email' => $o->client_email ?? null,
                    'client_account_type' => $o->client_account_type ?? 'individual',
                    'client_company_name' => $o->client_company_name ?? null,
                    'client_contact_number' => $o->contact_number ?: $o->client_contact_number,
                    'client_address' => $o->client_address ?? null,
                    'delivery_address' => $o->delivery_address ?: $o->client_address,
                    'ac_unit_id' => (int) $o->ac_unit_id,
                    'brand' => $o->unit_brand,
                    'unit_brand' => $o->unit_brand,
                    'model' => $o->unit_model,
                    'unit_model' => $o->unit_model,
                    'serial_number' => $o->unit_serial_number,
                    'horsepower' => (float) ($o->unit_horsepower ?? 0),
                    'unit_horsepower' => (float) ($o->unit_horsepower ?? 0),
                    'ac_type' => $o->unit_ac_type,
                    'unit_ac_type' => $o->unit_ac_type,
                    'motor_type' => $o->unit_motor_type ?? 'Inverter',
                    'unit_inventory_status' => $o->unit_inventory_status ?? null,
                    'unit_image_url' => self::formatStorageUrl($o->unit_image_path),
                    'warranty_period' => (int) ($o->unit_warranty_period ?? 0),
                    'quantity' => (int) ($o->quantity ?? 1),
                    'unit_price' => (float) ($o->unit_price ?? 0),
                    'total_unit_price' => (float) ($o->total_unit_price ?? 0),
                    'down_payment_amount' => $dpAmount,
                    'down_payment' => $dpAmount,
                    'remaining_unit_balance' => $remBal,
                    'remaining_balance' => $remBal,
                    'delivery_fee' => (float) ($o->delivery_fee ?? 0),
                    'installation_fee' => (float) ($o->installation_fee ?? 0),
                    'payment_method' => $o->payment_method,
                    'fulfillment_type' => $o->fulfillment_type,
                    'warranty_waiver_acknowledged' => (bool) ($o->warranty_waiver_acknowledged ?? false),
                    'warranty_waiver_acknowledged_at' => $o->warranty_waiver_acknowledged_at ?? null,
                    'reference_number' => $o->reference_number,
                    'payment_reference' => $o->reference_number,
                    'sender_name' => $o->sender_name ?? null,
                    'payment_sender_name' => $o->sender_name ?? null,
                    'sender_number' => $o->sender_number ?? null,
                    'payment_sender_number' => $o->sender_number ?? null,
                    'down_payment_receipt_url' => self::formatStorageUrl($o->down_payment_receipt_path),
                    'down_payment_status' => $o->down_payment_status ?? 'Pending Review',
                    'down_payment_reviewed_by' => $o->down_payment_reviewed_by ? (int) $o->down_payment_reviewed_by : null,
                    'down_payment_reviewed_by_name' => $reviewerName,
                    'down_payment_reviewed_at' => $o->down_payment_reviewed_at ?? null,
                    'down_payment_review_notes' => $o->down_payment_review_notes ?? null,
                    'can_undo_down_payment_review' => $canUndoReview,
                    'manager_receipt_url' => self::formatStorageUrl($o->manager_receipt_path),
                    'installation_fee_forfeited' => (bool) ($o->installation_fee_forfeited ?? false),
                    'order_status' => $o->order_status,
                    'confirmed_at' => $o->confirmed_at,
                    'notes' => $o->notes,
                    'created_at' => $o->created_at,
                ];
            })
            ->values();
    }

    protected function teamsCollection(): Collection
    {
        return DB::table('technician_teams')
            ->where('status', 'Active')
            ->orderBy('team_name')
            ->get(['team_id', 'team_name', 'leader_id', 'description'])
            ->map(function ($team) {
                $members = DB::table('technician_team_members')
                    ->join('users', 'users.user_id', '=', 'technician_team_members.technician_id')
                    ->where('technician_team_members.team_id', $team->team_id)
                    ->select([
                        'users.user_id',
                        'users.given_name',
                        'users.middle_name',
                        'users.last_name',
                        'technician_team_members.role_in_team',
                    ])
                    ->get()
                    ->map(fn ($m) => [
                        'user_id' => (int) $m->user_id,
                        'full_name' => $this->formatName($m->given_name, $m->middle_name, $m->last_name),
                        'role_in_team' => $m->role_in_team,
                    ]);

                $leader = $members->firstWhere('user_id', $team->leader_id) ?? $members->first();

                return [
                    'team_id' => (int) $team->team_id,
                    'team_name' => $team->team_name,
                    'leader_id' => $team->leader_id ? (int) $team->leader_id : null,
                    'leader_name' => $leader ? $leader['full_name'] : 'Unassigned',
                    'description' => $team->description,
                    'members_count' => $members->count(),
                    'members' => $members->values(),
                ];
            })
            ->values();
    }

    // ─── Data Mappers ───

    protected function mapStaff(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $specialtiesByUser = DB::table('technician_specialty')
            ->join('specialties', 'specialties.specialty_id', '=', 'technician_specialty.specialty_id')
            ->whereIn('technician_specialty.user_id', $rows->pluck('user_id')->all())
            ->orderBy('specialties.specialty_name')
            ->get(['technician_specialty.user_id', 'specialties.specialty_id', 'specialties.specialty_name'])
            ->groupBy('user_id');

        return $rows->map(function ($row) use ($specialtiesByUser) {
            $specialties = collect($specialtiesByUser->get($row->user_id, []))
                ->map(fn ($specialty) => [
                    'specialty_id' => (int) $specialty->specialty_id,
                    'specialty_name' => $specialty->specialty_name,
                ])
                ->values();

            return [
                'user_id' => (int) $row->user_id,
                'role_id' => (int) $row->role_id,
                'role' => $row->role_name ?? (self::ROLE_LABELS[(int) $row->role_id] ?? 'Staff'),
                'given_name' => $row->given_name,
                'middle_name' => $row->middle_name,
                'last_name' => $row->last_name,
                'full_name' => $this->formatName($row->given_name, $row->middle_name, $row->last_name),
                'birthdate' => $row->birthdate,
                'sex' => $row->sex,
                'address' => $row->address,
                'contact_number' => $row->contact_number,
                'email' => $row->email,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'is_active' => $row->is_active === null ? true : (bool) $row->is_active,
                'status' => ((int) $row->is_active === 0) ? 'Deactivated' : 'Active',
                'is_deactivated' => ((int) $row->is_active === 0),
                'can_deactivate' => (int) $row->role_id !== 1,
                'can_edit' => true,
                'certificate_expiry' => $row->certificate_expiry,
                'specialties' => $specialties,
            ];
        })->values();
    }

    public static function normalizeOcularPersonnel($personnel): array
    {
        if (! is_array($personnel)) {
            return [];
        }

        return array_values(array_map(function ($p) {
            $p = (array) $p;
            $roleId = (int) ($p['role_id'] ?? 0);
            $roleName = (string) ($p['role_name'] ?? $p['role'] ?? '');
            $personnelRole = (string) ($p['personnel_role'] ?? '');

            $isAdminAsst = ($roleId === 3)
                || strtolower($personnelRole) === 'admin_assistant'
                || stripos($roleName, 'admin') !== false;

            $fullName = trim((string) ($p['name'] ?? $p['full_name'] ?? 'Staff'));
            $resolvedRoleName = $isAdminAsst ? 'Admin Assistant' : ($roleName ?: 'Technician');
            $shortRole = $isAdminAsst ? 'Admin Asst' : 'Tech';
            $resolvedPersonnelRole = $isAdminAsst ? 'admin_assistant' : 'technician';

            return array_merge($p, [
                'user_id' => (int) ($p['user_id'] ?? 0),
                'name' => $fullName,
                'full_name' => $fullName,
                'role_id' => $roleId ?: ($isAdminAsst ? 3 : 5),
                'role_name' => $resolvedRoleName,
                'role' => $resolvedRoleName,
                'short_role' => $shortRole,
                'personnel_role' => $resolvedPersonnelRole,
            ]);
        }, $personnel));
    }

    public static function formatStorageUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        $trimmed = trim($path);
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'data:') || str_starts_with($trimmed, 'blob:')) {
            if (preg_match('#^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?(/storage/.*)$#i', $trimmed, $matches)) {
                return $matches[1];
            }
            return $trimmed;
        }

        $cleanPath = ltrim(preg_replace('#^/?storage/#i', '', $trimmed), '/');

        return '/storage/' . $cleanPath;
    }

    protected function mapBookings(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $bookingIds = $rows->pluck('booking_id')->filter()->unique()->all();
        $latestChecklistByBooking = collect();
        if (! empty($bookingIds) && \Illuminate\Support\Facades\Schema::hasTable('tool_checklists')) {
            $latestChecklistByBooking = DB::table('tool_checklists as tc')
                ->leftJoin('users as app_u', 'app_u.user_id', '=', 'tc.approved_by')
                ->leftJoin('users as comp_u', 'comp_u.user_id', '=', 'tc.completed_by')
                ->whereIn('tc.booking_id', $bookingIds)
                ->orderByDesc('tc.checklist_id')
                ->get([
                    'tc.checklist_id',
                    'tc.booking_id',
                    'tc.status',
                    'app_u.given_name as app_given',
                    'app_u.middle_name as app_middle',
                    'app_u.last_name as app_last',
                    'comp_u.given_name as comp_given',
                    'comp_u.middle_name as comp_middle',
                    'comp_u.last_name as comp_last',
                ])
                ->groupBy('booking_id')
                ->map(fn ($items) => $items->first());
        }

        $unitOrdersByInstall = collect();
        $unitOrdersById = collect();
        if (! empty($bookingIds) && \Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders')) {
            $allOrders = $this->unitOrdersCollection();
            $unitOrdersByInstall = $allOrders->whereNotNull('installation_booking_id')->keyBy('installation_booking_id');
            $unitOrdersById = $allOrders->keyBy('order_id');
        }

        $itemOrdersByBooking = collect();
        $itemOrdersById = collect();
        if (! empty($bookingIds) && \Illuminate\Support\Facades\Schema::hasTable('item_orders')) {
            $allItemOrders = DB::table('item_orders')
                ->leftJoin('inventory_items', 'inventory_items.item_id', '=', 'item_orders.item_id')
                ->whereNotIn('item_orders.order_status', ['Cancelled'])
                ->select([
                    'item_orders.*',
                    'inventory_items.item_name',
                    'inventory_items.serial_number',
                    'inventory_items.unit',
                    'inventory_items.sub_category',
                ])
                ->get()
                ->map(fn ($o) => [
                    'order_id' => (int) $o->order_id,
                    'linked_booking_id' => $o->linked_booking_id ? (int) $o->linked_booking_id : null,
                    'item_id' => (int) $o->item_id,
                    'item_name' => $o->item_name ?? 'Spare Part',
                    'serial_number' => $o->serial_number,
                    'unit' => $o->unit ?? 'pc',
                    'sub_category' => $o->sub_category,
                    'quantity' => (int) $o->quantity,
                    'unit_price' => (float) $o->unit_price,
                    'total_amount' => (float) $o->total_amount,
                    'down_payment_amount' => (float) $o->down_payment_amount,
                    'amount_paid' => (float) $o->amount_paid,
                    'remaining_balance' => (float) $o->remaining_balance,
                    'payment_method' => $o->payment_method,
                    'fulfillment_type' => $o->fulfillment_type,
                    'order_status' => $o->order_status,
                    'receipt_reference_number' => $o->receipt_reference_number,
                ]);
            $itemOrdersByBooking = $allItemOrders->whereNotNull('linked_booking_id')->keyBy('linked_booking_id');
            $itemOrdersById = $allItemOrders->keyBy('order_id');
        }

        $maintenanceRemindersByBooking = app(\App\Services\ForecastingService::class)->getBookingMaintenanceRemindersMap($rows);

        $paymentsByBooking = collect();
        if (! empty($bookingIds) && \Illuminate\Support\Facades\Schema::hasTable('payment')) {
            $paymentsByBooking = DB::table('payment')
                ->whereIn('booking_id', $bookingIds)
                ->orderByDesc('payment_id')
                ->get([
                    'payment_id',
                    'booking_id',
                    'payment_type',
                    'payment_method',
                    'payment_status',
                    'amount_paid',
                    'reference_number',
                    'sender_name',
                    'sender_number',
                    'receipt_image',
                    'payment_date',
                ])
                ->groupBy('booking_id');
        }

        $turnoverTechIds = collect();
        foreach ($rows as $r) {
            $sd = ! empty($r->service_details)
                ? (is_string($r->service_details) ? (json_decode($r->service_details, true) ?: []) : (is_array($r->service_details) ? $r->service_details : []))
                : [];
            if (! empty($sd['payment_turnover']['collected_by_tech_id'])) {
                $turnoverTechIds->push((int) $sd['payment_turnover']['collected_by_tech_id']);
            }
        }
        $turnoverTechIds = $turnoverTechIds->filter()->unique()->values()->all();
        $turnoverSubmittersById = ! empty($turnoverTechIds)
            ? DB::table('users')
                ->whereIn('user_id', $turnoverTechIds)
                ->get(['user_id', 'given_name', 'middle_name', 'last_name'])
                ->keyBy('user_id')
            : collect();

        return $rows->map(function ($row) use ($latestChecklistByBooking, $unitOrdersByInstall, $unitOrdersById, $itemOrdersByBooking, $itemOrdersById, $maintenanceRemindersByBooking, $paymentsByBooking, $turnoverSubmittersById) {
            $leadId = $row->lead_technician_id ?? $row->assigned_tech_id ?? null;
            $leadName = $row->lead_tech_user_id
                ? $this->formatName($row->lead_tech_given_name, $row->lead_tech_middle_name, $row->lead_tech_last_name)
                : ($row->tech_user_id ? $this->formatName($row->tech_given_name, $row->tech_middle_name, $row->tech_last_name) : null);

            $assistantId = $row->assistant_technician_id ?? null;
            $assistantName = $row->assistant_tech_user_id
                ? $this->formatName($row->assistant_tech_given_name, $row->assistant_tech_middle_name, $row->assistant_tech_last_name)
                : null;

            $serviceDetails = [];
            if (! empty($row->service_details)) {
                $serviceDetails = is_string($row->service_details)
                    ? (json_decode($row->service_details, true) ?: [])
                    : (is_array($row->service_details) ? $row->service_details : []);
            }

            $isOcular = ((int) $row->service_id === 4)
                || stripos((string) ($row->service_name ?? ''), 'ocular') !== false
                || ! empty($serviceDetails['is_ocular_inspection']);
            $ocularPersonnel = self::normalizeOcularPersonnel($serviceDetails['ocular_personnel'] ?? []);

            $assignedTechRoster = is_array($serviceDetails['assigned_technicians'] ?? null)
                ? array_values($serviceDetails['assigned_technicians'])
                : [];
            $additionalTechs = is_array($serviceDetails['additional_technicians'] ?? null)
                ? array_values($serviceDetails['additional_technicians'])
                : [];
            $additionalTeams = is_array($serviceDetails['additional_teams'] ?? null)
                ? array_values($serviceDetails['additional_teams'])
                : [];

            if (empty($assignedTechRoster) && ($leadId || $assistantId)) {
                if ($leadId) {
                    $assignedTechRoster[] = [
                        'user_id' => (int) $leadId,
                        'full_name' => $leadName ?: "Technician #{$leadId}",
                        'role' => 'Lead Technician',
                        'team_id' => $row->assigned_team_id ? (int) $row->assigned_team_id : null,
                        'team_name' => $row->assigned_team_name ?? null,
                    ];
                }
                if ($assistantId) {
                    $assignedTechRoster[] = [
                        'user_id' => (int) $assistantId,
                        'full_name' => $assistantName ?: "Technician #{$assistantId}",
                        'role' => 'Assistant Technician',
                        'team_id' => $row->assigned_team_id ? (int) $row->assigned_team_id : null,
                        'team_name' => $row->assigned_team_name ?? null,
                    ];
                }
            }

            $allAssignedIds = self::extractAssignedTechnicianIdsFromRow($row, $serviceDetails);
            $slotsConsumed = $isOcular
                ? 1
                : (isset($serviceDetails['slots_consumed'])
                    ? max(1, (int) $serviceDetails['slots_consumed'])
                    : max(1, (int) ceil(max(2, count($allAssignedIds)) / 2)));
            $tempTeamDisband = self::bookingTriggersTempTeamDisband($row, $serviceDetails);

            // Generate dynamic team name representing the assigned team(s) or ocular inspection personnel
            $teamName = null;
            if (! empty($ocularPersonnel)) {
                $teamName = collect($ocularPersonnel)
                    ->map(fn ($p) => ($p['full_name'] ?? 'Staff') . (! empty($p['role_name']) ? " ({$p['role_name']})" : ''))
                    ->implode(', ');
            } elseif (! empty($additionalTeams) || ! empty($additionalTechs)) {
                $parts = [];
                if (! empty($row->assigned_team_name)) {
                    $parts[] = $row->assigned_team_name;
                } elseif ($leadName && $assistantName) {
                    $parts[] = "{$leadName} & {$assistantName}";
                } elseif ($leadName) {
                    $parts[] = "{$leadName} (Lead)";
                }
                foreach ($additionalTeams as $at) {
                    if (! empty($at['team_name'])) {
                        $parts[] = $at['team_name'];
                    }
                }
                if (! empty($additionalTechs)) {
                    $extraNames = collect($additionalTechs)
                        ->pluck('full_name')
                        ->filter()
                        ->values()
                        ->all();
                    if (! empty($extraNames)) {
                        $parts[] = implode(', ', $extraNames);
                    }
                }
                $baseSummary = implode(' + ', array_filter($parts));
                $teamName = sprintf('%s (%d techs)', $baseSummary, count($allAssignedIds));
            } elseif ($leadName && $assistantName) {
                $teamName = "{$leadName} & {$assistantName}";
            } elseif ($leadName) {
                $teamName = "{$leadName} (Lead)";
            } elseif (! empty($row->assigned_team_name)) {
                $teamName = $row->assigned_team_name;
            }

            $bookingPayments = $paymentsByBooking->get($row->booking_id, collect());
            $paymentProofs = $bookingPayments
                ->filter(fn ($p) => ! empty($p->receipt_image))
                ->map(fn ($p) => [
                    'payment_id' => (int) $p->payment_id,
                    'payment_type' => $p->payment_type ?: 'Reservation Payment',
                    'payment_method' => $p->payment_method ?: 'GCash',
                    'payment_status' => $p->payment_status,
                    'amount_paid' => (float) ($p->amount_paid ?? 0),
                    'reference_number' => $p->reference_number,
                    'sender_name' => $p->sender_name,
                    'sender_number' => $p->sender_number,
                    'receipt_url' => self::formatStorageUrl($p->receipt_image),
                    'payment_date' => $p->payment_date,
                ])
                ->values()
                ->all();

            $latestSenderPayment = $bookingPayments->first(fn ($p) => ! empty($p->sender_name) || ! empty($p->sender_number))
                ?? $bookingPayments->first();
            $primaryReceiptUrl = $paymentProofs[0]['receipt_url'] ?? null;

            $unitsData = [];
            if (! empty($row->units_data)) {
                $unitsData = is_string($row->units_data)
                    ? (json_decode($row->units_data, true) ?: [])
                    : (is_array($row->units_data) ? $row->units_data : []);
            }

            $quotationData = null;
            if (! empty($row->quotation_data)) {
                $quotationData = is_string($row->quotation_data)
                    ? json_decode($row->quotation_data, true)
                    : $row->quotation_data;
            }

            $latestChecklist = $latestChecklistByBooking->get($row->booking_id);
            $linkedUnitOrder = $unitOrdersByInstall->get((int) $row->booking_id)
                ?? (! empty($serviceDetails['ac_unit_order_id']) ? $unitOrdersById->get((int) $serviceDetails['ac_unit_order_id']) : null);
            $linkedItemOrder = $itemOrdersByBooking->get((int) $row->booking_id)
                ?? (! empty($serviceDetails['item_order_id']) ? $itemOrdersById->get((int) $serviceDetails['item_order_id']) : null);

            if (empty($paymentProofs) && $linkedUnitOrder && ! empty($linkedUnitOrder->down_payment_receipt_path)) {
                $unitProofUrl = self::formatStorageUrl($linkedUnitOrder->down_payment_receipt_path);
                if ($unitProofUrl) {
                    $paymentProofs[] = [
                        'payment_id' => 'unit-' . (int) $linkedUnitOrder->order_id,
                        'payment_type' => 'Down Payment',
                        'payment_method' => 'GCash',
                        'payment_status' => 'Paid',
                        'amount_paid' => (float) ($linkedUnitOrder->down_payment_amount ?? 0),
                        'reference_number' => $linkedUnitOrder->reference_number ?? $row->reference_number,
                        'sender_name' => $linkedUnitOrder->sender_name ?? null,
                        'sender_number' => $linkedUnitOrder->sender_number ?? null,
                        'receipt_url' => $unitProofUrl,
                        'payment_date' => $linkedUnitOrder->created_at ?? null,
                    ];
                    $primaryReceiptUrl = $unitProofUrl;
                }
            }

            $paymentTurnover = $serviceDetails['payment_turnover'] ?? null;
            $turnoverSubmittedByName = null;
            if (is_array($paymentTurnover)) {
                $turnoverSubmittedByName = ! empty($paymentTurnover['collected_by_tech_name'])
                    ? trim((string) $paymentTurnover['collected_by_tech_name'])
                    : null;
                if (! $turnoverSubmittedByName && ! empty($paymentTurnover['collected_by_tech_id'])) {
                    $submitter = $turnoverSubmittersById->get((int) $paymentTurnover['collected_by_tech_id']);
                    if ($submitter) {
                        $turnoverSubmittedByName = $this->formatName(
                            $submitter->given_name,
                            $submitter->middle_name,
                            $submitter->last_name
                        );
                    }
                }
                if ($turnoverSubmittedByName) {
                    $paymentTurnover['collected_by_tech_name'] = $turnoverSubmittedByName;
                }
            }

            $effectiveStatus = $row->booking_status;
            if ($isOcular && $latestChecklist && $latestChecklist->status === 'Completed' && ! in_array($effectiveStatus, ['Completed', 'Cancelled'], true)) {
                $effectiveStatus = 'Completed';
                DB::table('bookings')
                    ->where('booking_id', (int) $row->booking_id)
                    ->whereNotIn('booking_status', ['Completed', 'Cancelled'])
                    ->update([
                        'booking_status' => 'Completed',
                        'service_order_status' => 'Completed',
                        'updated_at' => now(),
                    ]);
            }
            $clApprovedByName = $latestChecklist && (! empty($latestChecklist->app_given) || ! empty($latestChecklist->app_last))
                ? $this->formatName($latestChecklist->app_given, $latestChecklist->app_middle, $latestChecklist->app_last)
                : ($serviceDetails['checklist_approved_by_name'] ?? null);
            $clCompletedByName = $latestChecklist && (! empty($latestChecklist->comp_given) || ! empty($latestChecklist->comp_last))
                ? $this->formatName($latestChecklist->comp_given, $latestChecklist->comp_middle, $latestChecklist->comp_last)
                : ($serviceDetails['checklist_completed_by_name'] ?? null);

            return [
                'booking_id' => (int) $row->booking_id,
                'client_id' => (int) $row->client_id,
                'client_name' => $this->formatName($row->client_given_name, $row->client_middle_name, $row->client_last_name),
                'client_address' => $row->client_address,
                'client_contact_number' => $row->client_contact_number,
                'client_email' => $row->client_email,
                'service_id' => (int) $row->service_id,
                'service' => $row->service_name,
                'service_name' => $row->service_name,
                'service_base_price' => (float) $row->base_price,
                'is_ocular_inspection' => $isOcular,
                'ocular_personnel' => $ocularPersonnel,
                'inspection_status' => $serviceDetails['inspection_status'] ?? ($isOcular ? 'Pending Inspection' : null),
                'ac_unit_order' => $linkedUnitOrder,
                'item_order' => $linkedItemOrder,
                'assigned_tech_id' => $leadId ? (int) $leadId : null,
                'assigned_tech_name' => $leadName ?: (! empty($ocularPersonnel) ? ($ocularPersonnel[0]['full_name'] ?? null) : null),
                'lead_technician_id' => $leadId ? (int) $leadId : null,
                'lead_technician_name' => $leadName,
                'assistant_technician_id' => $assistantId ? (int) $assistantId : null,
                'assistant_technician_name' => $assistantName,
                'assigned_team' => [
                    'lead' => $leadId ? [
                        'user_id' => (int) $leadId,
                        'name' => $leadName,
                        'role' => 'Lead Technician',
                    ] : null,
                    'assistant' => $assistantId ? [
                        'user_id' => (int) $assistantId,
                        'name' => $assistantName,
                        'role' => 'Assistant Technician',
                    ] : null,
                ],
                'assigned_team_id' => $row->assigned_team_id ? (int) $row->assigned_team_id : null,
                'assigned_team_name' => $teamName,
                'assigned_technicians' => $assignedTechRoster,
                'additional_technicians' => $additionalTechs,
                'additional_teams' => $additionalTeams,
                'additional_team_ids' => array_values(array_filter(array_map(fn ($t) => isset($t['team_id']) ? (int) $t['team_id'] : null, $additionalTeams))),
                'slots_consumed' => $slotsConsumed,
                'temp_team_disband' => $tempTeamDisband,
                'assigned_by' => $row->assigned_by ? (int) $row->assigned_by : null,
                'assigned_by_name' => isset($row->assigner_given_name) ? $this->formatName($row->assigner_given_name, $row->assigner_middle_name, $row->assigner_last_name) : null,
                'assigned_at' => $row->assigned_at ?? null,
                'scheduled_date' => $row->scheduled_date,
                'alternative_schedule' => $row->alternative_schedule ?? null,
                'preferred_arrival_time' => $row->scheduled_date ? Carbon::parse($row->scheduled_date)->format('h:i A') : ($serviceDetails['preferred_arrival_time'] ?? null),
                'rate_type' => $serviceDetails['rate_type'] ?? null,
                'is_differential' => (bool) ($serviceDetails['is_differential'] ?? false),
                'booking_status' => $effectiveStatus,
                'quotation_status' => $row->quotation_status ?? ($isOcular ? 'Not Applicable' : 'Pending Assessment'),
                'failed_booking' => $serviceDetails['failed_booking'] ?? null,
                'is_free_booking' => $isOcular || ! empty($serviceDetails['booking_fee_waived']) || ! empty($serviceDetails['item_order_id']),
                'service_payment_method' => ($isOcular && $row->booking_status === 'Cancelled')
                    ? 'Cancelled'
                    : ($row->service_payment_method ?? ($isOcular ? 'Free' : 'Cash')),
                'service_details' => $serviceDetails,
                'units_data' => $unitsData,
                'quotation_data' => $quotationData,
                'notes' => $row->notes ?? null,
                'cancellation_reason' => $row->cancellation_reason ?? null,
                'created_at' => $row->created_at,
                'payment_status' => ($isOcular && $row->booking_status === 'Cancelled')
                    ? 'Cancelled'
                    : ($row->payment_status ?? ($isOcular ? 'Free' : 'Pending')),
                'payment_method' => ($isOcular && $row->booking_status === 'Cancelled')
                    ? 'Cancelled'
                    : ($row->payment_method ?? ($isOcular ? 'Free Service' : null)),
                'reference_number' => $row->payment_reference_number ?? null,
                'amount_paid' => ($isOcular && $row->booking_status === 'Cancelled')
                    ? 0.0
                    : ($row->amount_paid !== null ? (float) $row->amount_paid : ($isOcular ? 0.0 : null)),
                'payment_date' => $row->payment_date,
                'payment_receipt_url' => $primaryReceiptUrl ?: ($linkedUnitOrder['down_payment_receipt_url'] ?? null),
                'payment_sender_name' => $latestSenderPayment->sender_name ?? null,
                'payment_sender_number' => $latestSenderPayment->sender_number ?? null,
                'payment_proofs' => $paymentProofs,
                'checklist_id' => $latestChecklist ? (int) $latestChecklist->checklist_id : null,
                'checklist_status' => $latestChecklist->status ?? null,
                'checklist_approved_by_name' => $clApprovedByName,
                'checklist_completed_by_name' => $clCompletedByName,
                'service_report' => $row->service_report_id ? [
                    'report_id' => (int) $row->service_report_id,
                    'status' => $row->service_report_status,
                    'diagnosis' => $row->service_report_diagnosis,
                    'work_done' => $row->service_report_work_done,
                    'parts_replaced' => $row->service_report_parts_replaced ?? null,
                    'ac_brand' => $row->service_report_ac_brand ?? null,
                    'ac_type' => $row->service_report_ac_type ?? null,
                    'remarks' => $row->service_report_remarks,
                    'job_started_at' => $row->job_started_at,
                    'job_completed_at' => $row->job_completed_at,
                ] : null,
                'payment_turnover' => $paymentTurnover,
                'turnover_submitted_by_name' => $turnoverSubmittedByName,
                'requested_by_name' => $serviceDetails['requested_by_name'] ?? null,
                'rating' => isset($row->rating) && $row->rating !== null ? (int) $row->rating : null,
                'feedback' => $row->feedback_text ?? null,
                'manager_reports' => $serviceDetails['manager_reports'] ?? [],
                'maintenance_reminder' => $maintenanceRemindersByBooking[(int) $row->booking_id] ?? null,
            ];
        })->values();
    }

    protected function mapSalesRecords(Collection $rows): Collection
    {
        $salesByBookingId = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('inventory_sales')) {
            $salesByBookingId = DB::table('inventory_sales')
                ->whereNotNull('booking_id')
                ->get()
                ->keyBy('booking_id');
        }

        $bookingIds = $rows->pluck('booking_id')->filter()->unique();
        $paymentsByBooking = collect();
        if ($bookingIds->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('payment')) {
            $paymentsByBooking = DB::table('payment')
                ->whereIn('booking_id', $bookingIds)
                ->orderBy('payment_id')
                ->get()
                ->groupBy('booking_id');
        }

        $consumedMaterialsByBooking = collect();
        if ($bookingIds->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('booking_materials')) {
            $consumedMaterialsByBooking = DB::table('booking_materials')
                ->join('inventory_items', 'inventory_items.item_id', '=', 'booking_materials.item_id')
                ->whereIn('booking_materials.booking_id', $bookingIds)
                ->select([
                    'booking_materials.booking_id',
                    'booking_materials.quantity_used',
                    'inventory_items.item_id',
                    'inventory_items.item_name',
                    'inventory_items.item_type',
                    'inventory_items.sub_category',
                    'inventory_items.selling_price',
                    'inventory_items.capital',
                ])
                ->get()
                ->groupBy('booking_id');
        }

        $serviceReportsByBooking = collect();
        if ($bookingIds->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('service_reports')) {
            $serviceReportsByBooking = DB::table('service_reports')
                ->whereIn('booking_id', $bookingIds)
                ->get(['booking_id', 'parts_replaced', 'diagnosis', 'work_done', 'technician_id'])
                ->keyBy('booking_id');
        }

        $userIdsToFetch = collect();
        foreach ($rows as $r) {
            if (! empty($r->assigned_by)) {
                $userIdsToFetch->push((int) $r->assigned_by);
            }
            $sDetails = ! empty($r->service_details)
                ? (is_string($r->service_details) ? (json_decode($r->service_details, true) ?: []) : (array) $r->service_details)
                : [];
            if (! empty($sDetails['payment_turnover']['verified_by_user_id'])) {
                $userIdsToFetch->push((int) $sDetails['payment_turnover']['verified_by_user_id']);
            }
        }
        foreach ($salesByBookingId as $is) {
            if (! empty($is->sold_by)) {
                $userIdsToFetch->push((int) $is->sold_by);
            }
        }

        $staffUsers = DB::table('users')
            ->whereIn('role_id', [1, 2, 3])
            ->orWhereIn('user_id', $userIdsToFetch->filter()->unique())
            ->get(['user_id', 'given_name', 'middle_name', 'last_name', 'role_id'])
            ->keyBy('user_id');

        $defaultAdminAssistant = $staffUsers->firstWhere('role_id', 3);
        $defaultManager = $staffUsers->firstWhere('role_id', 2) ?? $staffUsers->firstWhere('role_id', 1);

        $receiptsByBookingId = [];
        $receiptsByItemOrderId = [];
        $receiptsByAcOrderId = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('receipts')) {
            $receiptService = app(\App\Services\ReceiptService::class);
            if ($bookingIds->isNotEmpty()) {
                $receiptsByBookingId = $receiptService->getFormattedReceiptsBySource(
                    \App\Models\Receipt::SOURCE_BOOKING,
                    $bookingIds->all()
                );
            }

            $serviceItemOrderIds = $rows->map(function ($r) {
                if (empty($r->service_details)) {
                    return null;
                }
                $details = is_string($r->service_details)
                    ? (json_decode($r->service_details, true) ?: [])
                    : (array) $r->service_details;
                return ! empty($details['item_order_id']) ? (int) $details['item_order_id'] : null;
            });

            $itemOrderIds = $salesByBookingId
                ->pluck('item_order_id')
                ->concat($serviceItemOrderIds)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            if (! empty($itemOrderIds)) {
                $receiptsByItemOrderId = $receiptService->getFormattedReceiptsBySource(
                    \App\Models\Receipt::SOURCE_ITEM_ORDER,
                    $itemOrderIds
                );
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders') && ($bookingIds->isNotEmpty() || $salesByBookingId->isNotEmpty())) {
                $acUnitIds = $salesByBookingId->pluck('ac_unit_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
                $acOrders = DB::table('ac_unit_orders')
                    ->where(function ($q) use ($bookingIds, $acUnitIds) {
                        if ($bookingIds->isNotEmpty()) {
                            $q->whereIn('ocular_booking_id', $bookingIds)
                                ->orWhereIn('installation_booking_id', $bookingIds);
                        }
                        if (! empty($acUnitIds)) {
                            $q->orWhereIn('ac_unit_id', $acUnitIds);
                        }
                    })
                    ->get([
                        'order_id',
                        'ocular_booking_id',
                        'installation_booking_id',
                        'ac_unit_id',
                        'unit_price',
                        'down_payment_amount',
                        'down_payment_status',
                        'remaining_unit_balance',
                        'delivery_fee',
                        'installation_fee',
                        'fulfillment_type',
                        'order_status',
                    ]);

                $acOrderIds = $acOrders->pluck('order_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                if (! empty($acOrderIds)) {
                    $rawAcOrderReceipts = $receiptService->getFormattedReceiptsBySource(
                        \App\Models\Receipt::SOURCE_AC_UNIT_ORDER,
                        $acOrderIds
                    );
                    foreach ($acOrders as $ao) {
                        $rList = $rawAcOrderReceipts[(int) $ao->order_id] ?? [];
                        if (empty($rList)) {
                            continue;
                        }
                        if ($ao->ocular_booking_id) {
                            $receiptsByAcOrderId['booking_' . (int) $ao->ocular_booking_id] = array_merge(
                                $receiptsByAcOrderId['booking_' . (int) $ao->ocular_booking_id] ?? [],
                                $rList
                            );
                        }
                        if ($ao->installation_booking_id) {
                            $receiptsByAcOrderId['booking_' . (int) $ao->installation_booking_id] = array_merge(
                                $receiptsByAcOrderId['booking_' . (int) $ao->installation_booking_id] ?? [],
                                $rList
                            );
                        }
                        if ($ao->ac_unit_id) {
                            $receiptsByAcOrderId['unit_' . (int) $ao->ac_unit_id] = array_merge(
                                $receiptsByAcOrderId['unit_' . (int) $ao->ac_unit_id] ?? [],
                                $rList
                            );
                        }
                    }
                }
            }
        }

        $acOrdersForSales = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders') && ($bookingIds->isNotEmpty() || $salesByBookingId->isNotEmpty())) {
            $acUnitIdsAll = $salesByBookingId->pluck('ac_unit_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            $acOrdersForSales = DB::table('ac_unit_orders')
                ->whereNotIn('order_status', ['Cancelled'])
                ->where(function ($q) use ($bookingIds, $acUnitIdsAll) {
                    if ($bookingIds->isNotEmpty()) {
                        $q->whereIn('ocular_booking_id', $bookingIds)
                            ->orWhereIn('installation_booking_id', $bookingIds);
                    }
                    if (! empty($acUnitIdsAll)) {
                        $q->orWhereIn('ac_unit_id', $acUnitIdsAll);
                    }
                })
                ->orderByDesc('order_id')
                ->get();
        }
        $acOrdersByInstallBooking = $acOrdersForSales->whereNotNull('installation_booking_id')->keyBy('installation_booking_id');
        $acOrdersByOcularBooking = $acOrdersForSales->whereNotNull('ocular_booking_id')->keyBy('ocular_booking_id');

        return $rows->map(function ($row) use (
            $salesByBookingId,
            $paymentsByBooking,
            $consumedMaterialsByBooking,
            $serviceReportsByBooking,
            $staffUsers,
            $defaultAdminAssistant,
            $defaultManager,
            $receiptsByBookingId,
            $receiptsByItemOrderId,
            $receiptsByAcOrderId,
            $acOrdersByInstallBooking,
            $acOrdersByOcularBooking
        ) {
            $invSale = $salesByBookingId->get($row->booking_id);
            $serviceName = (string) ($row->service_name ?? '');

            $saleCategory = 'Service Booking';
            $saleType = 'service';
            if ($invSale) {
                $saleType = $invSale->sale_type ?: 'tools_materials';
                if ($saleType === 'ac_unit') {
                    $saleCategory = 'AC Unit';
                } elseif ($saleType === 'spare_part') {
                    $saleCategory = 'Spare Part';
                } else {
                    $saleCategory = 'Tools & Materials';
                }
            } elseif (str_starts_with($serviceName, 'Retail Sale:')) {
                $saleCategory = 'Tools & Materials';
                $saleType = 'tools_materials';
            } elseif (str_starts_with($serviceName, 'AC Unit Sale:')) {
                $saleCategory = 'AC Unit';
                $saleType = 'ac_unit';
            } elseif (str_starts_with($serviceName, 'Spare Part Sale:')) {
                $saleCategory = 'Spare Part';
                $saleType = 'spare_part';
            } else {
                $saleCategory = $row->service_category ?: 'HVAC Service';
            }

            $serviceDetails = ! empty($row->service_details)
                ? (is_string($row->service_details) ? (json_decode($row->service_details, true) ?: []) : (array) $row->service_details)
                : [];
            $turnover = $serviceDetails['payment_turnover'] ?? [];
            $amountTurnedOver = isset($turnover['amount_turned_over'])
                ? (float) $turnover['amount_turned_over']
                : (isset($turnover['net_collected']) ? (float) $turnover['net_collected'] : 0.0);
            $downPaymentCredited = (float) ($turnover['reservation_down_payment'] ?? 0.0);
            $turnoverVerified = ! empty($turnover['verified_by_manager']);

            $isRepair = str_contains(strtolower($serviceName), 'repair')
                || strtolower($row->service_category ?? '') === 'repair';

            // Consumed materials and spare parts
            $consumedRows = $consumedMaterialsByBooking->get($row->booking_id) ?? collect();
            $sparePartsItems = $consumedRows->filter(function ($m) {
                return $m->item_type === 'Spare Part' || (float) $m->selling_price > 0;
            });
            $consumedSparePartsTotal = (float) $sparePartsItems->sum(function ($m) {
                return (float) ($m->quantity_used * ($m->selling_price ?: 0));
            });
            $consumedSparePartsCapital = (float) $sparePartsItems->sum(function ($m) {
                return (float) ($m->quantity_used * ($m->capital ?: 0));
            });

            // Spare parts price
            $paySpareParts = (float) ($row->spare_parts_price ?? 0.0);
            $turnoverSpareParts = isset($turnover['spare_parts_price']) ? (float) $turnover['spare_parts_price'] : 0.0;
            $sparePartsPrice = 0.0;
            if ($isRepair || $paySpareParts > 0 || $turnoverSpareParts > 0 || $consumedSparePartsTotal > 0) {
                $sparePartsPrice = max($paySpareParts, $turnoverSpareParts, $consumedSparePartsTotal);
            }

            $failedBookingStatus = $serviceDetails['failed_booking']['status'] ?? null;
            $isCancelledService = ($row->booking_status === 'Cancelled') && $saleType === 'service';
            $isOcular = self::isOcularBookingRow($row, $serviceDetails);
            $reservationPaidAmt = (float) ($paymentsByBooking->get($row->booking_id) ?? collect())
                ->filter(function ($p) {
                    $t = strtolower((string) ($p->payment_type ?? ''));
                    return (str_contains($t, 'reservation') || str_contains($t, 'appointment'))
                        && ($p->payment_status ?? '') !== 'Returned';
                })
                ->sum('amount_paid');

            // Booking Fee
            $isBookingFeeWaived = $isOcular || ! empty($serviceDetails['booking_fee_waived']) || ! empty($serviceDetails['item_order_id']);
            $bookingFee = $saleType === 'service'
                ? ($isBookingFeeWaived ? 0.00 : ($downPaymentCredited > 0 ? $downPaymentCredited : ($reservationPaidAmt > 0 ? $reservationPaidAmt : 50.00)))
                : null;

            // Base Price & Total Cost (for cancelled bookings with forfeited reservation fee, only record the paid booking fee)
            $isCancelledFreeOcular = $isCancelledService && ($isOcular || ($isBookingFeeWaived && $reservationPaidAmt <= 0.0 && (float) ($row->amount_paid ?? 0) <= 0.0));
            $isCancelledForfeited = $isCancelledService && ! $turnoverVerified && ! $isCancelledFreeOcular;
            $rowBookingPrice = (float) ($row->booking_price ?? 0.0);
            $rowBasePrice = (float) ($row->base_price ?? 0.0);
            if ($isCancelledFreeOcular) {
                $sparePartsPrice = 0.0;
                $basePrice = 0.0;
                $bookingFee = 0.00;
                $totalCost = 0.0;
            } elseif ($isCancelledForfeited) {
                $sparePartsPrice = 0.0;
                $basePrice = 0.0;
                $bookingFee = $reservationPaidAmt > 0
                    ? $reservationPaidAmt
                    : ($row->amount_paid !== null && (float) $row->amount_paid > 0 ? (float) $row->amount_paid : ($isBookingFeeWaived ? 0.00 : 50.00));
                $totalCost = $bookingFee;
            } else {
                if ($rowBookingPrice > 0) {
                    $basePrice = $rowBookingPrice;
                } elseif ($rowBasePrice > 0) {
                    $basePrice = $rowBasePrice;
                } elseif (isset($turnover['total_service_price']) && (float) $turnover['total_service_price'] > 0) {
                    $basePrice = max(0.0, (float) $turnover['total_service_price'] - $sparePartsPrice);
                } elseif ($row->amount_paid !== null && (float) $row->amount_paid > 0) {
                    $basePrice = max(0.0, (float) $row->amount_paid - $sparePartsPrice);
                } else {
                    $basePrice = 0.0;
                }
                $totalCost = $basePrice + $sparePartsPrice;
            }

            $amountPaid = $isCancelledFreeOcular
                ? 0.0
                : ($row->amount_paid !== null
                    ? (float) $row->amount_paid
                    : ($invSale ? (float) $invSale->total_amount : 0.0));

            if (! $isCancelledFreeOcular) {
                if ($amountPaid === 0.0 && ($amountTurnedOver > 0 || in_array($row->booking_status, ['Partially Completed', 'Completed'], true))) {
                    $amountPaid = $totalCost > 0 ? $totalCost : ($amountTurnedOver + $downPaymentCredited);
                } elseif ($amountPaid === 0.0 && $invSale) {
                    $amountPaid = (float) $invSale->total_amount;
                } elseif ($isCancelledForfeited && $amountPaid === 0.0 && ($row->payment_status ?? '') === 'Paid') {
                    $amountPaid = (float) $bookingFee;
                }
            }

            $isForfeitedBookingFee = $isCancelledService
                && ! $isCancelledFreeOcular
                && ($row->payment_status === 'Paid')
                && ($amountPaid > 0 || ($bookingFee ?? 0) > 0);
            if ($isForfeitedBookingFee) {
                $saleCategory = $failedBookingStatus === 'Valid' || ! empty($serviceDetails['booking_fee_forfeited'])
                    ? 'Cancelled Booking (Forfeited Fee)'
                    : 'Cancelled Booking Fee';
            } elseif ($isCancelledFreeOcular && $isOcular) {
                $saleCategory = 'Ocular Inspection (Cancelled)';
            }

            // Managed by / Sold by
            $managedUser = null;
            $isForSaleRecord = in_array($saleType, ['tools_materials', 'ac_unit', 'spare_part'], true)
                || $invSale !== null
                || str_starts_with($serviceName, 'Retail Sale:')
                || str_starts_with($serviceName, 'AC Unit Sale:')
                || str_starts_with($serviceName, 'Spare Part Sale:');

            if ($isForSaleRecord) {
                // Admin Assistants are in charge of for-sale tools & materials, spare parts, and AC units
                $soldById = $invSale->sold_by ?? null;
                if ($soldById && isset($staffUsers[$soldById]) && (int) $staffUsers[$soldById]->role_id === 3) {
                    $managedUser = $staffUsers[$soldById];
                } elseif (! empty($row->assigned_by) && isset($staffUsers[$row->assigned_by]) && (int) $staffUsers[$row->assigned_by]->role_id === 3) {
                    $managedUser = $staffUsers[$row->assigned_by];
                } elseif ($defaultAdminAssistant) {
                    $managedUser = $defaultAdminAssistant;
                } elseif ($soldById && isset($staffUsers[$soldById])) {
                    $managedUser = $staffUsers[$soldById];
                } elseif (! empty($row->assigned_by) && isset($staffUsers[$row->assigned_by])) {
                    $managedUser = $staffUsers[$row->assigned_by];
                } elseif (! empty($invSale->sold_by_name)) {
                    $managedUser = (object) [
                        'given_name' => $invSale->sold_by_name,
                        'middle_name' => null,
                        'last_name' => '',
                        'role_id' => 3,
                    ];
                } elseif ($defaultManager) {
                    $managedUser = $defaultManager;
                }
            } else {
                $verifierId = $turnover['verified_by_user_id'] ?? null;
                if ($verifierId && isset($staffUsers[$verifierId])) {
                    $managedUser = $staffUsers[$verifierId];
                } elseif (! empty($row->assigned_by) && isset($staffUsers[$row->assigned_by])) {
                    $managedUser = $staffUsers[$row->assigned_by];
                } elseif (! empty($row->assigner_given_name)) {
                    $managedUser = (object) [
                        'given_name' => $row->assigner_given_name,
                        'middle_name' => $row->assigner_middle_name,
                        'last_name' => $row->assigner_last_name,
                        'role_id' => $row->assigner_role_id ?? 2,
                    ];
                } elseif ($defaultManager) {
                    $managedUser = $defaultManager;
                }
            }

            $managedByName = $managedUser
                ? $this->formatName($managedUser->given_name, $managedUser->middle_name ?? null, $managedUser->last_name)
                : ($invSale->sold_by_name ?? ($isForSaleRecord ? 'Juan Mercado' : 'Super Admin'));
            $managedByRole = $managedUser
                ? (self::ROLE_LABELS[(int) $managedUser->role_id] ?? ($isForSaleRecord ? 'Admin Assistant' : 'Manager'))
                : ($isForSaleRecord ? 'Admin Assistant' : 'Manager');
            $managedByDisplay = "{$managedByName} ({$managedByRole})";

            // Profit & AC Unit Order financial reconciliation (zero double-counting between DP row and Final Settlement row)
            $linkedInstallOrder = $acOrdersByInstallBooking->get((int) $row->booking_id);
            $linkedOcularOrder = $acOrdersByOcularBooking->get((int) $row->booking_id);
            $matchedAcOrder = $linkedInstallOrder ?: $linkedOcularOrder;

            $isDeliverAndInstallRow = $linkedInstallOrder !== null;
            $isStandaloneOrderRow = ! $isDeliverAndInstallRow
                && $linkedOcularOrder !== null
                && in_array((string) ($linkedOcularOrder->fulfillment_type ?? ''), ['pickup', 'delivery'], true);
            $isAcDownPaymentRow = ! $isDeliverAndInstallRow
                && $linkedOcularOrder !== null
                && ! ($isStandaloneOrderRow && $linkedOcularOrder->order_status === 'Completed');

            $orderUnitPrice = $matchedAcOrder ? (float) ($matchedAcOrder->unit_price ?? 0) : ($invSale ? (float) $invSale->unit_price : 0.0);
            $orderDownPayment = $matchedAcOrder ? (float) ($matchedAcOrder->down_payment_amount ?? 0) : $downPaymentCredited;
            $orderDeliveryFee = $matchedAcOrder
                ? (float) ($turnover['delivery_fee'] ?? $matchedAcOrder->delivery_fee ?? 0)
                : (float) ($turnover['delivery_fee'] ?? 0);
            $orderInstallationFee = $isDeliverAndInstallRow
                ? (float) ($turnover['installation_fee'] ?? ($matchedAcOrder->installation_fee > 0 ? $matchedAcOrder->installation_fee : $basePrice))
                : 0.0;
            $orderFinalPayment = 0.0;
            $orderGrandTotal = $amountPaid;

            $costPrice = $invSale ? (float) $invSale->cost_price : 0.0;
            $qty = $invSale ? (int) ($invSale->quantity ?: 1) : 1;

            if ($isDeliverAndInstallRow) {
                $remUnitBal = max(0.0, round($orderUnitPrice - $orderDownPayment, 2));
                $isOrderSettled = $turnoverVerified
                    || in_array($row->booking_status, ['Partially Completed', 'Completed'], true)
                    || ($linkedInstallOrder->order_status === 'Completed');
                $orderFinalPayment = $isOrderSettled
                    ? ($amountTurnedOver > 0 ? $amountTurnedOver : round($remUnitBal + $orderDeliveryFee + $orderInstallationFee, 2))
                    : 0.0;
                // Net cash collected on this final settlement row (DP is already counted on the Ocular DP row!)
                $amountPaid = $isOrderSettled ? $orderFinalPayment : 0.0;
                $downPaymentCredited = $orderDownPayment;
                $orderGrandTotal = round($orderDownPayment + ($orderFinalPayment > 0 ? $orderFinalPayment : ($remUnitBal + $orderDeliveryFee + $orderInstallationFee)), 2);
                $profit = $isOrderSettled
                    ? round(($orderUnitPrice - $costPrice) + $orderDeliveryFee + $orderInstallationFee - $consumedSparePartsCapital, 2)
                    : 0.0;
            } elseif ($isStandaloneOrderRow && $linkedOcularOrder->order_status === 'Completed') {
                // Both DP and final balance were recorded on the same ocular_booking_id — sum Paid rows so DP isn't dropped
                $paidSumOnBooking = (float) ($paymentsByBooking->get($row->booking_id) ?? collect())
                    ->where('payment_status', 'Paid')
                    ->sum('amount_paid');
                $remUnitBal = max(0.0, round($orderUnitPrice - $orderDownPayment, 2));
                $orderFinalPayment = round($remUnitBal + $orderDeliveryFee, 2);
                $orderGrandTotal = round($orderUnitPrice + $orderDeliveryFee, 2);
                $amountPaid = $paidSumOnBooking > 0 ? $paidSumOnBooking : $orderGrandTotal;
                $downPaymentCredited = $orderDownPayment;
                $profit = round(($orderUnitPrice - $costPrice) + $orderDeliveryFee, 2);
            } elseif ($isAcDownPaymentRow) {
                $dpIsApproved = ($linkedOcularOrder->down_payment_status ?? '') === 'Approved'
                    || ! in_array((string) ($linkedOcularOrder->order_status ?? ''), ['Pending Down Payment Review', 'Down Payment Rejected'], true);
                $amountPaid = $dpIsApproved ? $orderDownPayment : 0.0;
                $orderFinalPayment = 0.0;
                $orderGrandTotal = round($orderUnitPrice + $orderDeliveryFee + (float) ($linkedOcularOrder->installation_fee ?? 0), 2);
                $profit = 0.0;
            } elseif ($invSale) {
                $profit = (float) $invSale->profit;
                $orderGrandTotal = $amountPaid;
            } elseif ($saleType === 'service') {
                $profit = max(0.0, round($amountPaid - $consumedSparePartsCapital, 2));
                $orderInstallationFee = str_contains(strtolower($serviceName), 'install') ? $basePrice : 0.0;
                $orderFinalPayment = $amountTurnedOver > 0 ? $amountTurnedOver : $amountPaid;
                $orderGrandTotal = $amountPaid;
            } else {
                $profit = round($amountPaid - ($costPrice * $qty), 2);
                $orderGrandTotal = $amountPaid;
            }

            $clientName = $invSale && ! empty($invSale->customer_name)
                ? $invSale->customer_name
                : $this->formatName($row->client_given_name, $row->client_middle_name, $row->client_last_name);

            $bookingPayments = ($paymentsByBooking->get($row->booking_id) ?? collect())->map(function ($p) {
                return [
                    'payment_id' => (int) $p->payment_id,
                    'payment_type' => $p->payment_type,
                    'amount_paid' => (float) $p->amount_paid,
                    'payment_status' => $p->payment_status,
                    'payment_method' => $p->payment_method,
                    'reference_number' => $p->reference_number,
                    'notes' => $p->notes,
                    'payment_date' => $p->payment_date,
                ];
            })->values()->all();

            $serviceReport = $serviceReportsByBooking->get($row->booking_id);
            $partsReplacedText = $serviceReport ? $serviceReport->parts_replaced : null;

            $consumedPartsList = $sparePartsItems->map(function ($m) {
                return [
                    'item_id' => (int) $m->item_id,
                    'item_name' => $m->item_name,
                    'item_type' => $m->item_type,
                    'quantity' => (int) $m->quantity_used,
                    'price' => (float) ($m->selling_price ?: 0.0),
                    'capital' => (float) ($m->capital ?: 0.0),
                    'total_price' => (float) ($m->quantity_used * ($m->selling_price ?: 0.0)),
                ];
            })->values()->all();

            $mergedReceipts = collect($receiptsByBookingId[(int) $row->booking_id] ?? []);
            if ($invSale && ! empty($invSale->item_order_id)) {
                $mergedReceipts = $mergedReceipts->concat($receiptsByItemOrderId[(int) $invSale->item_order_id] ?? []);
            }
            if (! empty($serviceDetails['item_order_id'])) {
                $mergedReceipts = $mergedReceipts->concat($receiptsByItemOrderId[(int) $serviceDetails['item_order_id']] ?? []);
            }
            $mergedReceipts = $mergedReceipts->concat($receiptsByAcOrderId['booking_' . (int) $row->booking_id] ?? []);
            if ($invSale && ! empty($invSale->ac_unit_id)) {
                $mergedReceipts = $mergedReceipts->concat($receiptsByAcOrderId['unit_' . (int) $invSale->ac_unit_id] ?? []);
            }
            $rowReceipts = $mergedReceipts->unique('receipt_id')->sortBy('receipt_id')->values()->all();
            $primaryReceipt = collect($rowReceipts)
                ->sortByDesc(fn ($r) => ($r['document_kind'] !== 'acknowledgement_receipt' ? 1000000 : 0) + (int) $r['receipt_id'])
                ->first();

            $resolvedPaymentMethod = $isCancelledFreeOcular
                ? 'Cancelled'
                : ($row->payment_method ?: ($invSale->payment_method ?? ($turnover['payment_method'] ?? ($isOcular ? 'Free Service' : 'Cash'))));
            $resolvedPaymentStatus = $isCancelledFreeOcular
                ? 'Cancelled'
                : ($row->payment_status ?? (in_array($row->booking_status, ['Partially Completed', 'Completed'], true)
                    ? 'Paid'
                    : ($invSale->payment_status ?? ($isOcular ? 'Free' : 'Pending'))));

            return [
                'booking_id' => (int) $row->booking_id,
                'sale_id' => $invSale ? (int) $invSale->sale_id : null,
                'sale_type' => $saleType,
                'record_type' => $saleType === 'tools_materials' ? 'for_sale_item' : $saleType,
                'sale_category' => $saleCategory,
                'is_repair' => $isRepair,
                'is_ocular_inspection' => $isOcular,
                'is_free_booking_fee' => ($isBookingFeeWaived && $saleType === 'service'),
                'booking_fee' => $bookingFee,
                'base_price' => $basePrice,
                'spare_parts_price' => $sparePartsPrice,
                'total_cost' => $totalCost,
                'consumed_spare_parts' => $consumedPartsList,
                'parts_replaced' => $partsReplacedText,
                'managed_by' => $managedByDisplay,
                'managed_by_name' => $managedByName,
                'managed_by_role' => $managedByRole,
                'client_name' => $clientName,
                'customer_contact' => $invSale->customer_contact ?? ($row->client_contact_number ?? null),
                'customer_address' => $invSale->customer_address ?? ($row->client_address ?? null),
                'service' => $serviceName,
                'service_category' => $row->service_category ?: ($isRepair ? 'Repair' : 'Service'),
                'item_name' => $invSale->item_name ?? $serviceName,
                'brand' => $invSale->brand ?? null,
                'model' => $invSale->model ?? null,
                'serial_number' => $invSale->serial_number ?? null,
                'sub_category' => $invSale->sub_category ?? ($row->service_category ?? 'HVAC Service'),
                'horsepower' => $invSale->horsepower ?? null,
                'quantity' => $qty,
                'unit' => $invSale->unit ?? ($saleType === 'service' ? 'job' : 'pcs'),
                'cost_price' => $costPrice,
                'unit_price' => $invSale ? (float) $invSale->unit_price : $amountPaid,
                'profit' => $profit,
                'warranty_period' => $invSale->warranty_period ?? null,
                'sold_by_name' => $invSale->sold_by_name ?? null,
                'receipt_reference_number' => $primaryReceipt['receipt_number'] ?? ($invSale->receipt_reference_number ?? null),
                'receipt' => $primaryReceipt,
                'receipts' => $rowReceipts,
                'item_order_id' => $invSale->item_order_id ?? null,
                'transaction_date' => $invSale->sold_at ?? ($row->payment_date ?? $row->created_at),
                'notes' => $invSale->notes ?? ($row->booking_notes ?? null),
                'scheduled_date' => $row->scheduled_date,
                'booking_status' => $row->booking_status,
                'quotation_status' => $row->quotation_status ?? null,
                'cancellation_reason' => $row->cancellation_reason ?? null,
                'is_forfeited_booking_fee' => $isForfeitedBookingFee,
                'failed_booking' => $serviceDetails['failed_booking'] ?? null,
                'amount_paid' => $amountPaid,
                'amount_turned_over' => $amountTurnedOver,
                'down_payment_credited' => $downPaymentCredited,
                'ac_unit_order_id' => $matchedAcOrder ? (int) $matchedAcOrder->order_id : null,
                'fulfillment_type' => $matchedAcOrder->fulfillment_type ?? null,
                'is_deliver_and_install' => $isDeliverAndInstallRow,
                'is_ac_down_payment_row' => $isAcDownPaymentRow,
                'down_payment_amount' => $orderDownPayment,
                'delivery_fee' => $orderDeliveryFee,
                'installation_fee' => $orderInstallationFee,
                'final_payment_amount' => $orderFinalPayment,
                'grand_total' => $orderGrandTotal,
                'turnover_verified' => $turnoverVerified,
                'turnover_payment_method' => $turnover['payment_method'] ?? null,
                'turnover_reference_number' => $turnover['reference_number'] ?? null,
                'turnover_verified_at' => $turnover['verified_at'] ?? null,
                'requested_by_name' => $serviceDetails['requested_by_name'] ?? null,
                'payments' => $bookingPayments,
                'payment_method' => $resolvedPaymentMethod,
                'payment_status' => $resolvedPaymentStatus,
                'payment_date' => $row->payment_date ?? ($invSale->sold_at ?? $row->created_at),
                'rating' => $row->rating ? (int) $row->rating : null,
                'feedback' => $row->feedback,
                'created_at' => $row->created_at,
            ];
        })->values();
    }

    protected function mapDocuments(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $docIds = $rows->pluck('doc_id')->filter()->unique()->all();
        $itemsByDoc = collect();
        if (! empty($docIds) && \Illuminate\Support\Facades\Schema::hasTable('document_items')) {
            $itemsByDoc = DB::table('document_items')
                ->whereIn('document_id', $docIds)
                ->orderBy('item_number')
                ->orderBy('id')
                ->get()
                ->groupBy('document_id');
        }

        return $rows->map(function ($row) use ($itemsByDoc) {
            $docType = $row->document_type ?? null;
            if (! $docType) {
                $formNameLower = strtolower((string) ($row->form_name ?? ''));
                $docType = str_contains($formNameLower, 'statement') ? 'statement_of_account' : 'quotation';
            }

            $docTypeLabel = $docType === 'statement_of_account'
                ? 'Statement of Account'
                : 'Quotation Form';

            $rawItems = $itemsByDoc->get($row->doc_id, collect());
            $items = $rawItems->map(fn ($item, $idx) => [
                'id' => (int) $item->id,
                'document_id' => (int) $item->document_id,
                'item_number' => (int) ($item->item_number ?: ($idx + 1)),
                'description' => (string) $item->description,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) ($item->discount ?? 0),
                'tax_rate' => (float) ($item->tax_rate ?? 0),
                'amount' => (float) $item->amount,
            ])->values()->all();

            $additionalDetails = [];
            if (! empty($row->additional_details)) {
                $additionalDetails = is_string($row->additional_details)
                    ? (json_decode($row->additional_details, true) ?: [])
                    : (is_array($row->additional_details) ? $row->additional_details : []);
            }

            return [
                'id' => (int) $row->doc_id,
                'doc_id' => (int) $row->doc_id,
                'document_number' => $row->document_number ?? sprintf('QU-%02d', $row->doc_id),
                'document_type' => $docType,
                'document_type_label' => $docTypeLabel,
                'booking_id' => $row->booking_id ? (int) $row->booking_id : null,
                'created_by' => (int) $row->created_by,
                'created_by_name' => $row->creator_given_name ? $this->formatName($row->creator_given_name, $row->creator_middle_name, $row->creator_last_name) : 'Georgita K. Apostol',
                'form_name' => $row->form_name ?: $docTypeLabel,
                'client_name' => $row->client_name,
                'client_address' => $row->client_address ?? '',
                'attention_to' => $row->attention_to ?? '',
                'subject' => $row->subject ?? '',
                'service' => $row->service_name,
                'service_name' => $row->service_name,
                'issue_date' => $row->issue_date ?? ($row->created_at ? Carbon::parse($row->created_at)->toDateString() : now()->toDateString()),
                'due_date' => $row->due_date ?? null,
                'expiry_date' => $row->expiry_date ?? null,
                'subtotal' => (float) ($row->subtotal ?? 0),
                'discount_total' => (float) ($row->discount_total ?? 0),
                'vatable_amount' => (float) ($row->vatable_amount ?? 0),
                'tax_rate' => (float) ($row->tax_rate ?? 12),
                'tax_total' => (float) ($row->tax_total ?? 0),
                'grand_total' => (float) ($row->grand_total ?? 0),
                'amount' => (float) ($row->grand_total ?? 0),
                'inclusions' => $row->inclusions ?? '',
                'exclusions' => $row->exclusions ?? '',
                'workmanship' => $row->workmanship ?? '',
                'payment_terms' => $row->payment_terms ?? '',
                'additional_details' => $additionalDetails,
                'prepared_by_name' => $row->prepared_by_name ?? 'Juan Dela Cruz Mercado',
                'prepared_by_title' => $row->prepared_by_title ?? 'Admin Assistant',
                'approved_by_name' => $row->approved_by_name ?: 'Georgita K. Apostol',
                'approved_by_title' => $row->approved_by_title ?: 'Store Manager/Owner',
                'received_by_name' => $row->received_by_name ?? '',
                'received_date' => $row->received_date ?? null,
                'status' => $row->status ?? 'Finalized',
                'file_path' => $row->file_path,
                'notes' => $row->notes,
                'items' => $items,
                'items_count' => count($items),
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        })->values();
    }

    protected function mapAnnouncements(Collection $rows): Collection
    {
        return $rows->map(function ($row) {
            $targetRoleId = $row->target_role_id !== null ? (int) $row->target_role_id : null;
            $audienceType = $row->audience_type ?? ($targetRoleId ? 'roles' : 'all');
            $targetRoleIds = is_string($row->target_role_ids ?? null)
                ? (json_decode($row->target_role_ids, true) ?: [])
                : ($row->target_role_ids ?? ($targetRoleId ? [$targetRoleId] : []));
            $targetUserIds = is_string($row->target_user_ids ?? null)
                ? (json_decode($row->target_user_ids, true) ?: [])
                : ($row->target_user_ids ?? []);

            if ($audienceType === 'users' && ! empty($targetUserIds)) {
                $targetLabel = count($targetUserIds) . ' Specific ' . (count($targetUserIds) === 1 ? 'User' : 'Users');
            } elseif ($audienceType === 'roles' && ! empty($targetRoleIds)) {
                $names = array_filter(array_map(fn ($rid) => self::ROLE_LABELS[(int) $rid] ?? null, $targetRoleIds));
                $targetLabel = ! empty($names) ? implode(', ', $names) : 'Selected Roles';
            } elseif ($targetRoleId) {
                $targetLabel = self::ROLE_LABELS[$targetRoleId] ?? $row->role_name;
            } else {
                $targetLabel = 'Everyone';
            }

            $avatarUrl = null;
            if (! empty($row->creator_profile_photo_path)) {
                $p = $row->creator_profile_photo_path;
                if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://')) {
                    $avatarUrl = $p;
                } elseif (\Illuminate\Support\Facades\File::exists(public_path(ltrim($p, '/')))) {
                    $avatarUrl = '/profile/avatar/' . basename($p);
                }
            }

            return [
                'id'                    => (int) $row->id,
                'created_by'            => (int) $row->created_by,
                'created_by_name'       => $this->formatName($row->creator_given_name, $row->creator_middle_name, $row->creator_last_name),
                'created_by_role'       => self::ROLE_LABELS[(int) ($row->creator_role_id ?? 0)] ?? 'Staff',
                'created_by_avatar_url' => $avatarUrl,
                'title'                 => $row->title,
                'message'               => $row->message,
                'audience_type'         => $audienceType,
                'target_role_id'        => $targetRoleId,
                'target_role_ids'       => array_map('intval', $targetRoleIds),
                'target_user_ids'       => array_map('intval', $targetUserIds),
                'target_role'           => $targetLabel,
                'created_at'            => $row->created_at,
                'updated_at'            => $row->updated_at,
            ];
        })->values();
    }

    protected function mapActivityLogs(Collection $rows): Collection
    {
        return $rows->map(function ($row) {
            $roleId = isset($row->role_id) ? (int) $row->role_id : null;

            return [
                'id' => (int) $row->id,
                'user_id' => (int) $row->user_id,
                'user_name' => $this->formatName($row->given_name, $row->middle_name, $row->last_name),
                'role_id' => $roleId,
                'role' => $roleId ? (self::ROLE_LABELS[$roleId] ?? $row->role_name ?? 'User') : ($row->role_name ?? 'User'),
                'action_type' => $row->action_type,
                'description' => $row->description,
                'created_at' => $row->created_at,
            ];
        })->values();
    }

    // ─── Revenue Series Builders ───

    protected function buildWeeklyRevenueSeries(iterable $records): Collection
    {
        $rows = collect($records);
        $today = now()->startOfDay();

        return collect(range(6, 0))->map(function (int $daysAgo) use ($rows, $today) {
            $date = $today->copy()->subDays($daysAgo);
            $matches = $rows->filter(function ($row) use ($date) {
                $paymentDate = data_get($row, 'payment_date');

                if (! $paymentDate) {
                    return false;
                }

                return Carbon::parse($paymentDate)->isSameDay($date);
            });

            return [
                'day' => $date->format('D'),
                'date' => $date->toDateString(),
                'bookings' => $matches->count(),
                'revenue' => (float) $matches->sum(fn ($row) => (float) data_get($row, 'amount_paid', 0)),
                'profit' => (float) $matches->sum(fn ($row) => (float) data_get($row, 'profit', data_get($row, 'amount_paid', 0))),
                'service_revenue' => (float) $matches->filter(fn ($r) => data_get($r, 'sale_type', 'service') === 'service')->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
                'tools_revenue' => (float) $matches->filter(fn ($r) => data_get($r, 'sale_type') === 'tools_materials')->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
                'ac_revenue' => (float) $matches->filter(fn ($r) => in_array(data_get($r, 'sale_type'), ['ac_unit', 'spare_part'], true))->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
            ];
        })->values();
    }

    protected function buildMonthlyRevenueSeries(iterable $records): Collection
    {
        $rows = collect($records);

        return collect(range(11, 0))->map(function (int $monthsAgo) use ($rows) {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            $matches = $rows->filter(function ($record) use ($month) {
                $paymentDate = data_get($record, 'payment_date');

                if (! $paymentDate) {
                    return false;
                }

                return Carbon::parse($paymentDate)->format('Y-m') === $month->format('Y-m');
            });

            return [
                'month' => $month->format('M'),
                'year_month' => $month->format('Y-m'),
                'revenue' => (float) $matches->sum(fn ($record) => (float) data_get($record, 'amount_paid', 0)),
                'profit' => (float) $matches->sum(fn ($record) => (float) data_get($record, 'profit', data_get($record, 'amount_paid', 0))),
                'service_revenue' => (float) $matches->filter(fn ($r) => data_get($r, 'sale_type', 'service') === 'service')->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
                'tools_revenue' => (float) $matches->filter(fn ($r) => data_get($r, 'sale_type') === 'tools_materials')->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
                'ac_revenue' => (float) $matches->filter(fn ($r) => in_array(data_get($r, 'sale_type'), ['ac_unit', 'spare_part'], true))->sum(fn ($r) => (float) data_get($r, 'amount_paid', 0)),
                'bookings' => $matches->count(),
            ];
        })->values();
    }

    // ─── Inventory Formatters ───

    protected function getInventoryItemById(int $itemId): ?object
    {
        $item = DB::table('inventory_items')->where('item_id', $itemId)->first();

        if (! $item) {
            return null;
        }

        $brands = ! empty($item->compatible_brands)
            ? array_values(array_filter(array_map('trim', explode(',', $item->compatible_brands))))
            : [];

        $capital = $item->capital !== null ? (float) $item->capital : 0.0;
        $profit = $item->profit !== null ? (float) $item->profit : 0.0;
        $sellingPrice = $item->selling_price !== null ? (float) $item->selling_price : ($capital + $profit);

        $isSerialTracked = $this->isSerialTrackedInventoryItem($item->item_type ?? null, $item->tool_subtype ?? null);

        return (object) [
            'item_id' => (int) $item->item_id,
            'item_name' => $item->item_name,
            'item_type' => $item->item_type,
            'inventory_mode' => $item->inventory_mode ?? 'worker',
            'tool_subtype' => $item->tool_subtype ?? null,
            'compatible_brands' => $brands,
            'serial_number' => $item->serial_number ?? null,
            'quantity_on_hand' => (int) $item->quantity_on_hand,
            'initial_stock' => $isSerialTracked ? 1 : ($item->initial_stock !== null ? (int) $item->initial_stock : (int) $item->quantity_on_hand),
            'reorder_level' => $isSerialTracked ? 0 : (int) $item->reorder_level,
            'unit' => $item->unit,
            'capital' => $capital,
            'profit' => $profit,
            'selling_price' => $sellingPrice,
            'supplier_name' => $item->supplier_name ?? null,
            'folder_id' => $item->folder_id !== null ? (int) $item->folder_id : null,
            'sub_category' => $item->sub_category ?? null,
            'status' => $item->status ?? 'Available',
            'reservation_source' => $item->reservation_source ?? null,
            'is_warranty_reserved' => (bool) ($item->is_warranty_reserved ?? false),
            'reserved_for_ac_unit_id' => isset($item->reserved_for_ac_unit_id) && $item->reserved_for_ac_unit_id ? (int) $item->reserved_for_ac_unit_id : null,
            'reserved_for_serial' => $item->reserved_for_serial ?? null,
            'reserved_for_unit_label' => $item->reserved_for_unit_label ?? null,
            'expected_arrival' => $item->expected_arrival ?? null,
            'managed_by' => $item->managed_by ?? (($item->inventory_mode ?? '') === 'sale' ? 'Juan Mercado' : null),
            'is_archived' => (bool) ($item->is_archived ?? false),
            'archived_at' => $item->archived_at ?? null,
            'added_at' => $item->created_at ?? $item->last_updated,
            'last_updated' => $item->last_updated,
            'low_stock' => $isSerialTracked ? false : ((int) $item->quantity_on_hand <= (int) $item->reorder_level),
        ];
    }

    protected function formatInventoryItem($item): array
    {
        $brands = ! empty($item->compatible_brands)
            ? array_values(array_filter(array_map('trim', explode(',', $item->compatible_brands))))
            : [];

        $capital = $item->capital !== null ? (float) $item->capital : 0.0;
        $profit = $item->profit !== null ? (float) $item->profit : 0.0;
        $sellingPrice = $item->selling_price !== null ? (float) $item->selling_price : ($capital + $profit);

        $isTool = strtolower($item->item_type ?? '') === 'tool';
        $rawSubtype = strtolower((string) ($item->tool_subtype ?? ''));
        $normalizedSubtype = $isTool ? (str_contains($rawSubtype, 'power') ? 'power' : 'hand') : ($item->tool_subtype ?? null);
        $isSerialTracked = $this->isSerialTrackedInventoryItem($item->item_type ?? null, $normalizedSubtype);

        return [
            'item_id' => (int) $item->item_id,
            'item_name' => $item->item_name,
            'item_type' => $item->item_type,
            'inventory_mode' => $item->inventory_mode ?? 'worker',
            'tool_subtype' => $normalizedSubtype,
            'folder_id' => $item->folder_id !== null ? (int) $item->folder_id : null,
            'sub_category' => $item->sub_category ?? null,
            'compatible_brands' => $brands,
            'serial_number' => $item->serial_number ?? null,
            'quantity_on_hand' => (int) $item->quantity_on_hand,
            'initial_stock' => $isSerialTracked ? 1 : ($item->initial_stock !== null ? (int) $item->initial_stock : (int) $item->quantity_on_hand),
            'reorder_level' => $isSerialTracked ? 0 : (int) $item->reorder_level,
            'unit' => $item->unit,
            'capital' => $capital,
            'profit' => $profit,
            'selling_price' => $sellingPrice,
            'supplier_name' => $item->supplier_name ?? null,
            'status' => $item->status ?? 'Available',
            'reservation_source' => $item->reservation_source ?? null,
            'is_warranty_reserved' => (bool) ($item->is_warranty_reserved ?? false),
            'reserved_for_ac_unit_id' => isset($item->reserved_for_ac_unit_id) && $item->reserved_for_ac_unit_id ? (int) $item->reserved_for_ac_unit_id : null,
            'reserved_for_serial' => $item->reserved_for_serial ?? null,
            'reserved_for_unit_label' => $item->reserved_for_unit_label ?? null,
            'expected_arrival' => $item->expected_arrival ?? null,
            'managed_by' => $item->managed_by ?? (($item->inventory_mode ?? '') === 'sale' ? 'Juan Mercado' : null),
            'is_archived' => (bool) ($item->is_archived ?? false),
            'archived_at' => $item->archived_at ?? null,
            'added_at' => $item->created_at ?? $item->last_updated,
            'last_updated' => $item->last_updated,
            'low_stock' => $isSerialTracked ? false : ((int) $item->quantity_on_hand <= (int) $item->reorder_level),
        ];
    }

    protected function isPowerToolInventoryItem(?string $itemType, ?string $toolSubtype): bool
    {
        return strtolower((string) ($itemType ?? '')) === 'tool'
            && str_contains(strtolower((string) ($toolSubtype ?? '')), 'power');
    }

    protected function isSparePartInventoryItem(?string $itemType): bool
    {
        return strtolower(trim((string) ($itemType ?? ''))) === 'spare part';
    }

    protected function isSerialTrackedInventoryItem(?string $itemType, ?string $toolSubtype): bool
    {
        return $this->isPowerToolInventoryItem($itemType, $toolSubtype)
            || $this->isSparePartInventoryItem($itemType);
    }

    /**
     * Enforce that Power Tools and Spare Parts are individual serialized items
     * (never stacked by quantity, counted by registered serial numbers, no low-stock reorder thresholds).
     */
    protected function normalizePowerToolInventoryMutation(array &$data, ?object $existingItem = null, bool $hasAddedStock = false): void
    {
        $effectiveType = $data['item_type'] ?? ($existingItem->item_type ?? 'Material');
        $effectiveSubtype = array_key_exists('tool_subtype', $data)
            ? $data['tool_subtype']
            : ($existingItem->tool_subtype ?? null);

        $isPowerTool = $this->isPowerToolInventoryItem($effectiveType, $effectiveSubtype);
        $isSparePart = $this->isSparePartInventoryItem($effectiveType);

        if (! $isPowerTool && ! $isSparePart) {
            return;
        }

        $label = $isSparePart ? 'Spare parts' : 'Power tools';

        if ($hasAddedStock) {
            throw ValidationException::withMessages([
                'added_stock' => ["{$label} are tracked individually by serial number and cannot be stacked by stock quantity."],
            ]);
        }

        if (
            (array_key_exists('quantity_on_hand', $data) && (int) $data['quantity_on_hand'] > 1) ||
            (array_key_exists('initial_stock', $data) && (int) $data['initial_stock'] > 1)
        ) {
            throw ValidationException::withMessages([
                'quantity_on_hand' => ["{$label} cannot be stacked by quantity. Each unit must have its own unique serial number (max quantity: 1)."],
            ]);
        }

        $targetStatus = $data['status'] ?? ($existingItem->status ?? 'Available');
        $targetStatusLower = strtolower(trim((string) $targetStatus));

        // Power tools are strictly on-hand only (never Order Base)
        if ($isPowerTool && $targetStatusLower === 'order base') {
            throw ValidationException::withMessages([
                'status' => ['Power tools cannot use Order Base status and are tracked on-hand only.'],
            ]);
        }

        $serial = array_key_exists('serial_number', $data)
            ? trim((string) ($data['serial_number'] ?? ''))
            : trim((string) ($existingItem->serial_number ?? ''));

        if ($serial === '' && ! in_array($targetStatusLower, ['order base', 'warranty reserved'], true)) {
            throw ValidationException::withMessages([
                'serial_number' => [$isSparePart ? 'Serial number is required for on-hand spare parts.' : 'Serial number is required for power tools.'],
            ]);
        }

        $data['initial_stock'] = 1;
        $data['reorder_level'] = 0;
        if ($targetStatusLower === 'warranty reserved') {
            $data['quantity_on_hand'] = 1;
        } elseif ($targetStatusLower === 'order base') {
            $data['quantity_on_hand'] = 0;
            $data['reservation_source'] = 'order_base';
        } else {
            $data['quantity_on_hand'] = in_array($targetStatusLower, ['available', 'available / on hand'], true) ? 1 : 0;
            if ($isSparePart && array_key_exists('status', $data)) {
                $data['reservation_source'] = null;
            }
        }
    }

    protected function formatSparePart($item): array
    {
        $brands = ! empty($item->compatible_brands)
            ? array_values(array_filter(array_map('trim', explode(',', $item->compatible_brands))))
            : [];

        $capital = $item->capital !== null ? (float) $item->capital : 0.0;
        $profit = $item->profit !== null ? (float) $item->profit : 0.0;
        $sellingPrice = $item->selling_price !== null ? (float) $item->selling_price : ($capital + $profit);

        $qty = (int) $item->quantity_on_hand;
        $reorder = (int) $item->reorder_level;
        $status = $item->status ?? ($qty === 0 ? 'Out of Stock' : ($qty <= $reorder ? 'Low Stock' : 'Available / On Hand'));

        $isWarrantyReserved = (bool) ($item->is_warranty_reserved ?? ($status === 'Warranty Reserved'));
        $warrantyExpiry = ! empty($item->warranty_expiry_date) ? Carbon::parse($item->warranty_expiry_date)->startOfDay() : null;
        $warrantyDaysLeft = $warrantyExpiry ? (int) now()->startOfDay()->diffInDays($warrantyExpiry, false) : null;

        return [
            'part_id'                 => (int) $item->item_id,
            'item_id'                 => (int) $item->item_id,
            'part_name'               => $item->item_name,
            'item_name'               => $item->item_name,
            'item_type'               => $item->item_type,
            'inventory_mode'          => $item->inventory_mode ?? 'spare_part',
            'serial_number'           => $item->serial_number ?? null,
            'expected_arrival'        => $item->expected_arrival ?? null,
            'folder_id'               => $item->folder_id ? (int) $item->folder_id : null,
            'sub_category'            => $item->sub_category ?? null,
            'category'                => $item->sub_category ?? null,
            'compatible_brands'       => $brands,
            'quantity_on_hand'        => $qty,
            'initial_stock'           => 1,
            'reorder_level'           => 0,
            'unit'                    => $item->unit,
            'capital'                 => $capital,
            'selling_price'           => $sellingPrice,
            'profit'                  => $profit,
            'supplier'                => $item->supplier_name,
            'supplier_name'           => $item->supplier_name,
            'status'                  => $status,
            'reservation_source'      => $item->reservation_source ?? ($isWarrantyReserved ? 'on_hand' : null),
            'is_warranty_reserved'    => $isWarrantyReserved,
            'reserved_for_ac_unit_id' => isset($item->reserved_for_ac_unit_id) && $item->reserved_for_ac_unit_id ? (int) $item->reserved_for_ac_unit_id : null,
            'reserved_for_serial'    => $item->reserved_for_serial ?? null,
            'reserved_for_unit_label' => $item->reserved_for_unit_label ?? null,
            'source_item_id'          => isset($item->source_item_id) && $item->source_item_id ? (int) $item->source_item_id : null,
            'warranty_start_date'     => $item->warranty_start_date ?? null,
            'warranty_expiry_date'    => $item->warranty_expiry_date ?? null,
            'warranty_days_left'      => $warrantyDaysLeft,
            'added_at'                => $item->created_at ?? $item->last_updated,
            'last_updated'            => $item->last_updated,
            'low_stock'               => false,
        ];
    }

    // ─── Staff / Technician Helpers ───

    protected function manageableStaffRow(int $userId): object
    {
        $staff = DB::table('users')->where('user_id', $userId)->where('role_id', '!=', 6)->first();

        if (! $staff) {
            abort(404);
        }

        return $staff;
    }

    protected function syncTechnicianRelations(int $userId, int $roleId, ?string $certificateExpiry, ?array $specialtyIds): void
    {
        if (! in_array($roleId, [5, 7], true)) {
            DB::table('technician_specialty')->where('user_id', $userId)->delete();
            DB::table('technician_details')->where('user_id', $userId)->delete();

            return;
        }

        DB::table('technician_details')->updateOrInsert(
            ['user_id' => $userId],
            ['certificate_expiry' => $certificateExpiry]
        );

        if ($specialtyIds === null) {
            return;
        }

        DB::table('technician_specialty')->where('user_id', $userId)->delete();

        if ($specialtyIds === []) {
            return;
        }

        DB::table('technician_specialty')->insert(
            collect($specialtyIds)
                ->unique()
                ->map(fn ($specialtyId) => ['user_id' => $userId, 'specialty_id' => $specialtyId])
                ->values()
                ->all()
        );
    }

    // ─── Utility Helpers ───

    protected function logActivity(int $userId, string $actionType, string $description): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => $userId,
            'action_type' => $actionType,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function pushUserNotification(int $userId, string $type, string $title, string $message, array $extra = []): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('notifications') || $userId <= 0) {
            return;
        }

        try {
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => $type,
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $userId,
                'data' => json_encode(array_merge([
                    'title' => $title,
                    'message' => $message,
                ], $extra)),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Non-fatal notification insert
        }
    }

    protected function syncBookingTechnicianScheduleRows(int $bookingId, array $technicianIds, Carbon $startDateTime): ?int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('schedule')) {
            return null;
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $technicianIds))));
        DB::table('schedule')->where('scheduled_booking_id', $bookingId)->delete();

        $firstScheduleId = null;
        $endDateTime = $startDateTime->copy()->addHours(2);
        foreach ($cleanIds as $tid) {
            $sid = DB::table('schedule')->insertGetId([
                'technician_id' => $tid,
                'scheduled_booking_id' => $bookingId,
                'start_time' => $startDateTime->toDateTimeString(),
                'end_time' => $endDateTime->toDateTimeString(),
            ], 'schedule_id');
            if ($firstScheduleId === null) {
                $firstScheduleId = (int) $sid;
            }
        }

        return $firstScheduleId;
    }

    /**
     * Schedule a Deliver & Install booking for an AC Unit Order in 'Awaiting Installation Schedule'.
     * Shared across Super Admin (1), Manager (2), and Admin Assistant (3).
     */
    protected function handleScheduleUnitOrderInstallationAction(Request $request, int $orderId): array
    {
        \App\Http\Controllers\Customer\CustomerBookingController::ensurePrimaryServicesExist();
        \App\Http\Controllers\Customer\CustomerBookingController::autoExpireIncompletePayments();

        $order = DB::table('ac_unit_orders')->where('order_id', $orderId)->first();
        if (! $order) {
            abort(404, 'AC unit order not found.');
        }

        if (! in_array((string) $order->order_status, ['Awaiting Installation Schedule', 'Pending Installation Schedule'], true)) {
            throw ValidationException::withMessages([
                'order_status' => ["Order #{$orderId} is currently '{$order->order_status}' and is not awaiting an installation schedule."],
            ]);
        }

        if ($order->fulfillment_type !== 'delivery_installation') {
            throw ValidationException::withMessages([
                'fulfillment_type' => ['Only Deliver & Install orders can be scheduled for installation.'],
            ]);
        }

        $techRule = function () {
            return Rule::exists('users', 'user_id')->where(function ($query) {
                $query->whereIn('role_id', [5, 7])
                    ->where(function ($inner) {
                        $inner->whereNull('is_active')->orWhere('is_active', 1);
                    });
            });
        };

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'preferred_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'lead_technician_id' => ['nullable', 'integer', $techRule()],
            'assistant_technician_id' => ['nullable', 'integer', $techRule()],
            'additional_technician_ids' => ['nullable', 'array'],
            'additional_technician_ids.*' => ['integer', $techRule()],
            'override_unavailable' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $tz = config('app.timezone', 'Asia/Manila');
        $dateYmd = $validated['scheduled_date'];
        $time24 = $validated['preferred_time'] ?? '08:00';
        $schedCarbon = Carbon::createFromFormat('Y-m-d H:i', "{$dateYmd} {$time24}", $tz);
        $todayYmd = Carbon::now($tz)->toDateString();

        if ($dateYmd < $todayYmd) {
            throw ValidationException::withMessages([
                'scheduled_date' => ['Scheduled installation date cannot be in the past.'],
            ]);
        }

        if ($schedCarbon->isSunday()) {
            throw ValidationException::withMessages([
                'scheduled_date' => ["{$dateYmd} falls on a Sunday (rest day). Please choose another date."],
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('disabled_booking_dates')) {
            $disabledRow = \App\Models\DisabledBookingDate::whereDate('disabled_date', $dateYmd)->first();
            if ($disabledRow) {
                $reasonTxt = $disabledRow->reason ?: 'No operation / Holiday';
                throw ValidationException::withMessages([
                    'scheduled_date' => ["{$dateYmd} is disabled ({$reasonTxt}). Please select an open date."],
                ]);
            }
        }

        // Resolve original ocular inspecting technician
        $ocularBooking = $order->ocular_booking_id
            ? DB::table('bookings')->where('booking_id', (int) $order->ocular_booking_id)->first()
            : null;
        $ocularLeadId = null;
        if ($ocularBooking) {
            $ocularLeadId = $ocularBooking->lead_technician_id ?: ($ocularBooking->assigned_tech_id ?: null);
            if (! $ocularLeadId && ! empty($ocularBooking->service_details)) {
                $obDetails = is_string($ocularBooking->service_details)
                    ? (json_decode($ocularBooking->service_details, true) ?: [])
                    : (array) $ocularBooking->service_details;
                foreach (($obDetails['ocular_personnel'] ?? []) as $p) {
                    $pRole = (int) ($p['role_id'] ?? 0);
                    if (in_array($pRole, [5, 7], true) || ($p['personnel_role'] ?? '') === 'technician') {
                        $ocularLeadId = (int) ($p['user_id'] ?? 0) ?: null;
                        if ($ocularLeadId) {
                            break;
                        }
                    }
                }
            }
        }

        $overrideUnavailable = filter_var($request->input('override_unavailable', false), FILTER_VALIDATE_BOOLEAN);
        $overrideReason = trim((string) ($validated['override_reason'] ?? ''));

        // Lead Technician defaults to the original ocular inspecting technician, but staff can freely edit/change it.
        $requestedLeadId = ! empty($validated['lead_technician_id']) ? (int) $validated['lead_technician_id'] : null;
        $leadTechId = $requestedLeadId ?: ($ocularLeadId ? (int) $ocularLeadId : null);
        if (! $leadTechId) {
            throw ValidationException::withMessages([
                'lead_technician_id' => ['Please select a Lead Technician for the installation.'],
            ]);
        }

        $assistantTechId = ! empty($validated['assistant_technician_id']) ? (int) $validated['assistant_technician_id'] : null;
        if ($assistantTechId !== null && $assistantTechId === $leadTechId) {
            throw ValidationException::withMessages([
                'assistant_technician_id' => ['Assistant Technician must be different from Lead Technician.'],
            ]);
        }

        $additionalTechIds = collect($validated['additional_technician_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== $leadTechId && $id !== $assistantTechId)
            ->unique()
            ->values()
            ->all();

        $dateSummary = self::getDateScheduleSummary($dateYmd, null, false);
        $maxDailySlots = (int) config('booking_schedule.max_daily_slots', 5);
        $maxJobsPerDay = (int) config('booking_schedule.max_jobs_per_team_per_day', 1);

        $allTechIds = array_values(array_unique(array_filter(array_merge([$leadTechId, $assistantTechId], $additionalTechIds))));
        $slotsNeeded = max(1, (int) ceil(max(2, count($allTechIds)) / 2));
        $projectedDailySlots = $dateSummary['fixed_slots']
            + (int) ceil(($dateSummary['standard_assigned_techs_sum'] + max(2, count($allTechIds))) / 2);

        if ($projectedDailySlots > $maxDailySlots) {
            throw ValidationException::withMessages([
                'scheduled_date' => ["All {$maxDailySlots} daily booking slots on {$dateYmd} are already full. Please select another date."],
            ]);
        }

        $unavailableOnDate = $dateSummary['unavailable_technicians'] ?? \App\Models\TechnicianStatusSchedule::mapUnavailableOnDate($dateYmd);
        $techUsers = DB::table('users')
            ->whereIn('user_id', $allTechIds)
            ->get(['user_id', 'given_name', 'middle_name', 'last_name'])
            ->keyBy('user_id');

        $leadUser = $techUsers->get($leadTechId);
        $leadName = $leadUser ? $this->formatName($leadUser->given_name, $leadUser->middle_name, $leadUser->last_name) : "Technician #{$leadTechId}";

        if (isset($unavailableOnDate[$leadTechId])) {
            $statusLbl = $unavailableOnDate[$leadTechId]['status'];
            if (! ($overrideUnavailable && $overrideReason !== '')) {
                throw ValidationException::withMessages([
                    'lead_technician_id' => ["{$leadName} is marked as {$statusLbl} on {$dateYmd}. Choose another date or confirm an override with reason."],
                ]);
            }
        }

        if (in_array($leadTechId, $dateSummary['assigned_tech_ids'], true)) {
            if (! ($overrideUnavailable && $overrideReason !== '')) {
                throw ValidationException::withMessages([
                    'lead_technician_id' => ["{$leadName} already has a job scheduled on {$dateYmd} (max {$maxJobsPerDay}/day). Choose another date or confirm an override with reason."],
                ]);
            }
        }

        $assistantName = null;
        if ($assistantTechId !== null) {
            $asstUser = $techUsers->get($assistantTechId);
            $assistantName = $asstUser ? $this->formatName($asstUser->given_name, $asstUser->middle_name, $asstUser->last_name) : "Technician #{$assistantTechId}";

            if (isset($unavailableOnDate[$assistantTechId])) {
                $statusLbl = $unavailableOnDate[$assistantTechId]['status'];
                throw ValidationException::withMessages([
                    'assistant_technician_id' => ["{$assistantName} is marked as {$statusLbl} on {$dateYmd} and cannot be assigned."],
                ]);
            }

            if (in_array($assistantTechId, $dateSummary['assigned_tech_ids'], true)) {
                throw ValidationException::withMessages([
                    'assistant_technician_id' => ["{$assistantName} already has a job scheduled on {$dateYmd}."],
                ]);
            }
        }

        $formattedAdditionalTechs = [];
        foreach ($additionalTechIds as $extraId) {
            $extraUser = $techUsers->get($extraId);
            $extraName = $extraUser ? $this->formatName($extraUser->given_name, $extraUser->middle_name, $extraUser->last_name) : "Technician #{$extraId}";

            if (isset($unavailableOnDate[$extraId])) {
                $statusLbl = $unavailableOnDate[$extraId]['status'];
                throw ValidationException::withMessages([
                    'additional_technician_ids' => ["{$extraName} is marked as {$statusLbl} on {$dateYmd} and cannot be assigned."],
                ]);
            }

            if (in_array($extraId, $dateSummary['assigned_tech_ids'], true)) {
                throw ValidationException::withMessages([
                    'additional_technician_ids' => ["{$extraName} already has a job scheduled on {$dateYmd}."],
                ]);
            }

            $formattedAdditionalTechs[] = [
                'user_id' => $extraId,
                'full_name' => $extraName,
                'role' => 'Additional Technician',
            ];
        }

        $acUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $order->ac_unit_id)->first();
        $installServiceId = (int) (DB::table('services')->where('service_id', 1)->value('service_id')
            ?: DB::table('services')->where('service_name', 'like', '%Install%')->value('service_id')
            ?: 1);

        $assignedRoster = [[
            'user_id' => $leadTechId,
            'full_name' => $leadName,
            'role' => 'Lead Technician',
            'team_id' => null,
            'team_name' => null,
        ]];
        if ($assistantTechId !== null && $assistantName !== null) {
            $assignedRoster[] = [
                'user_id' => $assistantTechId,
                'full_name' => $assistantName,
                'role' => 'Assistant Technician',
                'team_id' => null,
                'team_name' => null,
            ];
        }
        foreach ($formattedAdditionalTechs as $extraTech) {
            $assignedRoster[] = [
                'user_id' => $extraTech['user_id'],
                'full_name' => $extraTech['full_name'],
                'role' => 'Additional Technician',
                'team_id' => null,
                'team_name' => null,
            ];
        }

        $hourInt = (int) substr($time24, 0, 2);
        $isDifferential = ($hourInt >= 17 || $hourInt < 8);
        $deliveryFee = isset($validated['delivery_fee']) && $validated['delivery_fee'] !== null
            ? (float) $validated['delivery_fee']
            : (float) ($order->delivery_fee > 0 ? $order->delivery_fee : 500.00);

        $unitsData = [[
            'unit_type' => $acUnit->ac_type ?? 'Wall-Mounted Split Type',
            'motor_type' => $acUnit->motor_type ?? 'Inverter',
            'brand' => $acUnit->brand ?? 'AC Unit',
            'model_number' => $acUnit->model ?? '',
            'serial_number' => $acUnit->serial_number ?? '',
            'capacity_type' => 'hp',
            'capacity' => ($acUnit->horsepower ?? 1.5) . ' HP',
            'quantity' => (int) ($order->quantity ?? 1),
            'unit_notes' => "Deliver & Install — AC Unit Order #{$orderId}",
        ]];

        $serviceDetails = [
            'ac_unit_order_id' => (int) $orderId,
            'ocular_booking_id' => $order->ocular_booking_id ? (int) $order->ocular_booking_id : null,
            'company_supplied_unit' => true,
            'booking_fee_waived' => true,
            'unit_available' => 'Yes',
            'preferred_arrival_time' => $schedCarbon->format('h:i A'),
            'rate_type' => $isDifferential ? 'differential' : 'regular',
            'is_differential' => $isDifferential,
            'assigned_technicians' => $assignedRoster,
            'additional_technicians' => $formattedAdditionalTechs,
            'slots_consumed' => $slotsNeeded,
            'ocular_lead_technician_id' => $ocularLeadId ? (int) $ocularLeadId : null,
            'scheduled_by_staff_id' => (int) $request->user()->user_id,
            'override_unavailable' => $overrideUnavailable,
            'override_reason' => $overrideUnavailable ? $overrideReason : null,
        ];

        $actorId = (int) $request->user()->user_id;
        $newBookingId = 0;

        DB::transaction(function () use (
            &$newBookingId,
            $order,
            $orderId,
            $installServiceId,
            $leadTechId,
            $assistantTechId,
            $additionalTechIds,
            $actorId,
            $schedCarbon,
            $unitsData,
            $serviceDetails,
            $deliveryFee,
            $validated,
            $allTechIds
        ) {
            $newBookingId = DB::table('bookings')->insertGetId([
                'client_id' => (int) $order->client_id,
                'service_id' => $installServiceId,
                'assigned_tech_id' => $leadTechId,
                'lead_technician_id' => $leadTechId,
                'assistant_technician_id' => $assistantTechId,
                'assigned_team_id' => null,
                'assigned_by' => $actorId,
                'assigned_at' => now(),
                'scheduled_date' => $schedCarbon->toDateTimeString(),
                'booking_status' => 'Approved',
                'service_payment_method' => $order->payment_method ?: 'Cash',
                'quotation_status' => 'Accepted',
                'service_order_status' => 'Scheduled',
                'notes' => trim(($validated['notes'] ?? '') ?: "Deliver & Install scheduled for AC Unit Order #{$orderId}."),
                'units_data' => json_encode($unitsData),
                'service_details' => json_encode($serviceDetails),
                'created_at' => now(),
                'updated_at' => now(),
            ], 'booking_id');

            $this->syncBookingTechnicianScheduleRows($newBookingId, $allTechIds, $schedCarbon);

            DB::table('ac_unit_orders')
                ->where('order_id', $orderId)
                ->update([
                    'installation_booking_id' => $newBookingId,
                    'delivery_fee' => $deliveryFee,
                    'order_status' => 'Installation Scheduled',
                    'updated_at' => now(),
                ]);

            $this->logActivity(
                $actorId,
                'DELIVER_INSTALL_SCHEDULED',
                sprintf(
                    'Scheduled Deliver & Install Booking #%d for AC Unit Order #%d on %s (Lead Tech #%d%s%s).',
                    $newBookingId,
                    $orderId,
                    $schedCarbon->format('Y-m-d h:i A'),
                    $leadTechId,
                    $assistantTechId ? ", Assistant Tech #{$assistantTechId}" : '',
                    count($additionalTechIds) > 0 ? ', Additional Techs: #' . implode(', #', $additionalTechIds) : ''
                )
            );
        });

        self::syncAutoStartForTechnicians($allTechIds);

        $formattedWhen = $schedCarbon->format('M j, Y \a\t g:i A');
        $this->pushUserNotification(
            (int) $order->client_id,
            'deliver_install_scheduled',
            'Deliver & Install Schedule Confirmed',
            "Your AC unit delivery & installation (Order #{$orderId}) is scheduled for {$formattedWhen}.",
            ['order_id' => $orderId, 'booking_id' => $newBookingId]
        );
        foreach ($allTechIds as $tid) {
            $this->pushUserNotification(
                (int) $tid,
                'job_assigned',
                'Deliver & Install Assigned',
                "You have been assigned to Deliver & Install Booking #{$newBookingId} on {$formattedWhen}.",
                ['order_id' => $orderId, 'booking_id' => $newBookingId]
            );
        }

        $createdRow = $this->bookingsBaseQuery()->where('bookings.booking_id', $newBookingId)->first();

        return [
            'message' => "Deliver & Install Booking #{$newBookingId} scheduled for {$formattedWhen}.",
            'booking' => $createdRow ? $this->mapBookings(collect([$createdRow]))->first() : null,
            'unit_orders' => $this->unitOrdersCollection(),
        ];
    }

    /**
     * Staff reschedule for active customer or Deliver & Install bookings.
     * Shared across Super Admin (1), Manager (2), and Admin Assistant (3).
     */
    protected function handleRescheduleBookingAction(Request $request, int $bookingId): array
    {
        \App\Http\Controllers\Customer\CustomerBookingController::autoExpireIncompletePayments();

        $booking = DB::table('bookings')->where('booking_id', $bookingId)->first();
        if (! $booking) {
            abort(404, 'Booking not found.');
        }

        if (in_array($booking->booking_status, ['Completed', 'Cancelled'], true)) {
            throw ValidationException::withMessages([
                'booking_id' => ['Completed or cancelled bookings cannot be rescheduled.'],
            ]);
        }

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'preferred_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'override_unavailable' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $tz = config('app.timezone', 'Asia/Manila');
        $prevCarbon = $booking->scheduled_date ? Carbon::parse($booking->scheduled_date, $tz) : Carbon::now($tz);
        $dateYmd = $validated['scheduled_date'];
        $time24 = $validated['preferred_time'] ?? $prevCarbon->format('H:i');
        $newCarbon = Carbon::createFromFormat('Y-m-d H:i', "{$dateYmd} {$time24}", $tz);
        $todayYmd = Carbon::now($tz)->toDateString();

        if ($dateYmd < $todayYmd) {
            throw ValidationException::withMessages([
                'scheduled_date' => ['New scheduled date cannot be in the past.'],
            ]);
        }

        if ($newCarbon->isSunday()) {
            throw ValidationException::withMessages([
                'scheduled_date' => ["{$dateYmd} falls on a Sunday (rest day). Please choose another date."],
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('disabled_booking_dates')) {
            $disabledRow = \App\Models\DisabledBookingDate::whereDate('disabled_date', $dateYmd)->first();
            if ($disabledRow) {
                $reasonTxt = $disabledRow->reason ?: 'No operation / Holiday';
                throw ValidationException::withMessages([
                    'scheduled_date' => ["{$dateYmd} is disabled ({$reasonTxt}). Please select an open date."],
                ]);
            }
        }

        $serviceDetails = ! empty($booking->service_details)
            ? (is_string($booking->service_details) ? (json_decode($booking->service_details, true) ?: []) : (array) $booking->service_details)
            : [];

        $assignedTechIds = self::extractAssignedTechnicianIdsFromRow($booking, $serviceDetails);
        $isOcular = self::isOcularBookingRow($booking, $serviceDetails);

        $dateSummary = self::getDateScheduleSummary($dateYmd, $bookingId, false);
        $maxDailySlots = (int) config('booking_schedule.max_daily_slots', 5);
        $maxJobsPerDay = (int) config('booking_schedule.max_jobs_per_team_per_day', 1);

        $projectedSlots = ($isOcular || empty($assignedTechIds))
            ? ($dateSummary['slots_used'] + 1)
            : ($dateSummary['fixed_slots'] + (int) ceil(($dateSummary['standard_assigned_techs_sum'] + max(2, count($assignedTechIds))) / 2));

        if ($projectedSlots > $maxDailySlots) {
            throw ValidationException::withMessages([
                'scheduled_date' => ["All {$maxDailySlots} daily slots on {$dateYmd} are already full. Please select another date."],
            ]);
        }

        $overrideUnavailable = filter_var($request->input('override_unavailable', false), FILTER_VALIDATE_BOOLEAN);
        $overrideReason = trim((string) ($validated['override_reason'] ?? ''));
        $unavailableOnDate = $dateSummary['unavailable_technicians'] ?? \App\Models\TechnicianStatusSchedule::mapUnavailableOnDate($dateYmd);

        if (! empty($assignedTechIds)) {
            $techUsers = DB::table('users')
                ->whereIn('user_id', $assignedTechIds)
                ->get(['user_id', 'given_name', 'middle_name', 'last_name'])
                ->keyBy('user_id');

            foreach ($assignedTechIds as $tid) {
                $tu = $techUsers->get($tid);
                $tName = $tu ? $this->formatName($tu->given_name, $tu->middle_name, $tu->last_name) : "Technician #{$tid}";

                if (isset($unavailableOnDate[$tid]) && ! ($overrideUnavailable && $overrideReason !== '')) {
                    $stLabel = $unavailableOnDate[$tid]['status'];
                    throw ValidationException::withMessages([
                        'scheduled_date' => ["Assigned technician {$tName} is marked as {$stLabel} on {$dateYmd}. Choose another date or reassign."],
                    ]);
                }

                if (in_array((int) $tid, $dateSummary['assigned_tech_ids'], true) && ! ($overrideUnavailable && $overrideReason !== '')) {
                    throw ValidationException::withMessages([
                        'scheduled_date' => ["Assigned technician {$tName} already has another job on {$dateYmd} (max {$maxJobsPerDay}/day)."],
                    ]);
                }
            }
        }

        $hourInt = (int) substr($time24, 0, 2);
        $isDifferential = ($hourInt >= 17 || $hourInt < 8);
        $serviceDetails['preferred_arrival_time'] = $newCarbon->format('h:i A');
        $serviceDetails['rate_type'] = $isDifferential ? 'differential' : 'regular';
        $serviceDetails['is_differential'] = $isDifferential;
        unset(
            $serviceDetails['reschedule_notice_by_manager'],
            $serviceDetails['reschedule_notice_original_date'],
            $serviceDetails['reschedule_notice_blocked_period']
        );

        $reason = trim((string) ($validated['reason'] ?? 'Rescheduled by staff'));
        $actorId = (int) $request->user()->user_id;
        $nextStatus = $booking->booking_status === 'Reschedule Notice'
            ? (! empty($assignedTechIds) ? 'Approved' : 'Pending')
            : $booking->booking_status;

        DB::transaction(function () use (
            $bookingId,
            $booking,
            $prevCarbon,
            $newCarbon,
            $serviceDetails,
            $reason,
            $actorId,
            $assignedTechIds,
            $nextStatus
        ) {
            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'scheduled_date' => $newCarbon->toDateTimeString(),
                    'booking_status' => $nextStatus,
                    'service_details' => json_encode($serviceDetails),
                    'updated_at' => now(),
                ]);

            $scheduleId = ! empty($assignedTechIds)
                ? $this->syncBookingTechnicianScheduleRows($bookingId, $assignedTechIds, $newCarbon)
                : null;

            if (\Illuminate\Support\Facades\Schema::hasTable('reschedule_bookings')) {
                DB::table('reschedule_bookings')->insert([
                    'booking_id' => $bookingId,
                    'client_id' => (int) $booking->client_id,
                    'schedule_id' => $scheduleId,
                    'previous_scheduled_date' => $prevCarbon->toDateTimeString(),
                    'new_scheduled_date' => $newCarbon->toDateTimeString(),
                    'reschedule_reason' => $reason ?: 'Rescheduled by staff',
                    'reschedule_fee' => 0.00,
                    'payment_id' => null,
                    'status' => 'Approved',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->logActivity(
                $actorId,
                'BOOKING_RESCHEDULED_BY_STAFF',
                sprintf(
                    'Rescheduled Booking #%d from %s to %s (%s).',
                    $bookingId,
                    $prevCarbon->format('Y-m-d h:i A'),
                    $newCarbon->format('Y-m-d h:i A'),
                    $reason ?: 'Staff schedule update'
                )
            );
        });

        if (! empty($assignedTechIds)) {
            self::syncAutoStartForTechnicians($assignedTechIds);
        }

        $formattedWhen = $newCarbon->format('M j, Y \a\t g:i A');
        $this->pushUserNotification(
            (int) $booking->client_id,
            'booking_rescheduled',
            'Booking Schedule Updated',
            "Booking #{$bookingId} has been rescheduled to {$formattedWhen}.",
            ['booking_id' => $bookingId]
        );
        foreach ($assignedTechIds as $tid) {
            $this->pushUserNotification(
                (int) $tid,
                'booking_rescheduled',
                'Job Schedule Updated',
                "Booking #{$bookingId} has been moved to {$formattedWhen}.",
                ['booking_id' => $bookingId]
            );
        }

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => "Booking #{$bookingId} rescheduled to {$formattedWhen}.",
            'data' => $updated ? $this->mapBookings(collect([$updated]))->first() : null,
        ];
    }

    protected function formatName(?string $givenName, ?string $middleName, ?string $lastName): string
    {
        return trim(implode(' ', array_filter([$givenName, $middleName, $lastName])));
    }

    /**
     * Handle Manager / Super Admin management of Pending or Active bookings:
     * - Approved: Assigns 2 technicians (or formed team) with max 4 bookings/day per technician pair/individual.
     * - Payment Incomplete (Return Payment): Gives customer 10 minutes to complete payment, else auto-cancels & returns payment.
     * - Reschedule Notice: Prompts customer to reschedule to a vacant slot for free, blocking morning/noon or afternoon/evening on the original date.
     */
    protected function handleManageBookingAction(Request $request, int $bookingId): array
    {
        \App\Http\Controllers\Customer\CustomerBookingController::autoExpireIncompletePayments();

        $booking = DB::table('bookings')->where('booking_id', $bookingId)->first();

        if (! $booking) {
            abort(404);
        }

        if (in_array($booking->booking_status, ['Completed', 'Cancelled'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_id' => ['Only pending or active bookings can be managed.'],
            ]);
        }

        $payload = $this->normalizeBookingAssignmentPayload($request);
        $targetStatus = $payload['booking_status'] ?? 'Approved';

        if (! in_array($targetStatus, self::BOOKING_ASSIGNABLE_STATUSES, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_status' => ['Invalid booking management status selected.'],
            ]);
        }

        $currentUserId = (int) $request->user()->user_id;
        $serviceDetails = [];
        if (! empty($booking->service_details)) {
            $serviceDetails = is_string($booking->service_details)
                ? (json_decode($booking->service_details, true) ?: [])
                : (is_array($booking->service_details) ? $booking->service_details : []);
        }

        $serviceRow = DB::table('services')->where('service_id', $booking->service_id)->first(['service_name']);
        $isOcularInspection = ((int) $booking->service_id === 4)
            || ($serviceRow && stripos((string) $serviceRow->service_name, 'ocular') !== false)
            || ! empty($serviceDetails['is_ocular_inspection']);

        if ($isOcularInspection && ! in_array($targetStatus, ['Approved', 'Reschedule Notice'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_status' => ['For Ocular Inspection bookings, only Reschedule Notice and Approve can be declared.'],
            ]);
        }

        // CASE 1: Payment Incomplete (Return Payment) — 10-minute timer
        if ($targetStatus === 'Payment Incomplete') {
            $dueAt = now()->addMinutes(10);
            $serviceDetails['payment_incomplete_notified_at'] = now()->toISOString();
            $serviceDetails['payment_due_at'] = $dueAt->toISOString();
            $serviceDetails['payment_incomplete_note'] = $payload['manager_note'] ?? 'Payment was marked incomplete by Manager. Complete payment within 10 minutes to avoid automatic cancellation and payment return.';

            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'booking_status' => 'Payment Incomplete',
                    'service_details' => json_encode($serviceDetails),
                    'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . '[Manager]: Marked as Payment Incomplete. Customer given 10 minutes until ' . $dueAt->format('h:i:s A') . ' to complete payment.'),
                    'updated_at' => now(),
                ]);

            DB::table('payment')
                ->where('booking_id', $bookingId)
                ->update([
                    'payment_status' => 'Incomplete',
                    'updated_at' => now(),
                ]);

            $this->logActivity(
                $currentUserId,
                'BOOKING_PAYMENT_INCOMPLETE',
                sprintf('Marked Booking #%d as Payment Incomplete. Customer notified with 10-minute deadline.', $bookingId)
            );

            $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

            return [
                'message' => 'Booking set to Payment Incomplete. The customer has been notified and given 10 minutes to complete the payment, otherwise it will be automatically cancelled and payment returned.',
                'data' => $this->mapBookings(collect([$updated]))->first(),
            ];
        }

        // CASE 2: Reschedule Notice — Free reschedule for customer, half-day blocked on original date
        if ($targetStatus === 'Reschedule Notice') {
            $schedCarbon = $booking->scheduled_date ? Carbon::parse($booking->scheduled_date) : now();
            $originalDateYmd = $schedCarbon->format('Y-m-d');
            $blockedPeriod = ((int) $schedCarbon->hour < 13) ? 'morning_noon' : 'afternoon_evening';
            $periodLabel = $blockedPeriod === 'morning_noon' ? 'Morning / Noon' : 'Afternoon / Evening';

            $serviceDetails['reschedule_notice_by_manager'] = true;
            $serviceDetails['reschedule_notice_at'] = now()->toISOString();
            $serviceDetails['reschedule_notice_original_date'] = $originalDateYmd;
            $serviceDetails['reschedule_notice_blocked_period'] = $blockedPeriod;
            $serviceDetails['reschedule_notice_message'] = $payload['manager_note']
                ?? "Your preferred {$periodLabel} schedule on {$schedCarbon->format('M d, Y')} is no longer available. Please reschedule to a vacant date/time slot at no cost.";

            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'booking_status' => 'Reschedule Notice',
                    'service_details' => json_encode($serviceDetails),
                    'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . "[Manager]: Issued Reschedule Notice (Free reschedule; {$periodLabel} blocked on {$originalDateYmd})."),
                    'updated_at' => now(),
                ]);

            $this->logActivity(
                $currentUserId,
                'BOOKING_RESCHEDULE_NOTICE',
                sprintf('Issued Reschedule Notice for Booking #%d (%s blocked on %s).', $bookingId, $periodLabel, $originalDateYmd)
            );

            $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

            return [
                'message' => "Reschedule Notice sent to customer (no fee; {$periodLabel} slots on {$originalDateYmd} marked unavailable).",
                'data' => $this->mapBookings(collect([$updated]))->first(),
            ];
        }

        // CASE 2B: Ocular Inspection Approval — Assign 1 to 4 personnel (Technician and/or Admin Assistant)
        if ($isOcularInspection) {
            $rawPersonnelIds = $request->input('ocular_personnel_ids');
            if (is_string($rawPersonnelIds)) {
                $rawPersonnelIds = json_decode($rawPersonnelIds, true) ?: [];
            }
            if (! is_array($rawPersonnelIds) || empty($rawPersonnelIds)) {
                $rawPersonnelIds = array_filter([
                    $payload['lead_technician_id'] ?? null,
                    $payload['assistant_technician_id'] ?? null,
                ]);
            }

            $personnelIds = array_values(array_unique(array_filter(array_map('intval', $rawPersonnelIds))));
            if (count($personnelIds) < 1 || count($personnelIds) > 4) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ocular_personnel_ids' => ['Please assign a minimum of 1 and a maximum of 4 personnel (Technician and/or Admin Assistant) for the Ocular Inspection.'],
                ]);
            }

            $staffRows = DB::table('users')
                ->leftJoin('roles', 'roles.role_id', '=', 'users.role_id')
                ->whereIn('users.user_id', $personnelIds)
                ->whereIn('users.role_id', [3, 5, 7])
                ->where(function ($q) {
                    $q->whereNull('users.is_active')->orWhere('users.is_active', 1);
                })
                ->get([
                    'users.user_id',
                    'users.role_id',
                    'users.given_name',
                    'users.middle_name',
                    'users.last_name',
                    'roles.role_name',
                ])
                ->keyBy('user_id');

            if ($staffRows->count() !== count($personnelIds)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ocular_personnel_ids' => ['One or more selected personnel are invalid or inactive. Only active Technicians and Admin Assistants can be assigned.'],
                ]);
            }

            $schedCarbon = $booking->scheduled_date ? Carbon::parse($booking->scheduled_date) : now();
            $targetDateYmd = $schedCarbon->format('Y-m-d');
            if ($schedCarbon->isSunday()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'booking_status' => ["Booking #{$bookingId} is scheduled on a Sunday ({$targetDateYmd}), which is a worker rest day. Please send a Reschedule Notice instead."],
                ]);
            }

            $unavailableOnDate = \App\Models\TechnicianStatusSchedule::mapUnavailableOnDate($targetDateYmd);
            foreach ($personnelIds as $pid) {
                if (isset($unavailableOnDate[$pid])) {
                    $st = $staffRows->get($pid);
                    $fullName = $st ? $this->formatName($st->given_name, $st->middle_name, $st->last_name) : "Technician #{$pid}";
                    $unavailStatus = $unavailableOnDate[$pid]['status'];
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'ocular_personnel_ids' => ["{$fullName} is marked as {$unavailStatus} on {$targetDateYmd} and cannot be assigned."],
                    ]);
                }
            }

            $ocularPersonnel = [];
            $assignedTechIds = [];
            foreach ($personnelIds as $pid) {
                $st = $staffRows->get($pid);
                $roleId = (int) $st->role_id;
                $isAdminAsst = ($roleId === 3);
                $roleLabel = $isAdminAsst ? 'Admin Assistant' : ($st->role_name ?: 'Technician');
                $fullName = $this->formatName($st->given_name, $st->middle_name, $st->last_name);
                $ocularPersonnel[] = [
                    'user_id' => (int) $st->user_id,
                    'name' => $fullName,
                    'full_name' => $fullName,
                    'role_id' => $roleId,
                    'role_name' => $roleLabel,
                    'role' => $roleLabel,
                    'short_role' => $isAdminAsst ? 'Admin Asst' : 'Tech',
                    'personnel_role' => $isAdminAsst ? 'admin_assistant' : 'technician',
                ];
                if (in_array($roleId, [5, 7], true)) {
                    $assignedTechIds[] = (int) $st->user_id;
                }
            }

            $leadTechId = $assignedTechIds[0] ?? null;
            $assistantTechId = $assignedTechIds[1] ?? null;

            unset(
                $serviceDetails['payment_due_at'],
                $serviceDetails['reschedule_notice_by_manager'],
                $serviceDetails['reschedule_notice_original_date'],
                $serviceDetails['reschedule_notice_blocked_period'],
                $serviceDetails['job_started_by_tech'],
                $serviceDetails['job_started_at']
            );
            $serviceDetails['is_ocular_inspection'] = true;
            $serviceDetails['ocular_personnel'] = $ocularPersonnel;
            if (empty($serviceDetails['inspection_status'])) {
                $serviceDetails['inspection_status'] = 'Pending Inspection';
            }

            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'lead_technician_id' => $leadTechId,
                    'assistant_technician_id' => $assistantTechId,
                    'assigned_tech_id' => $leadTechId,
                    'assigned_team_id' => null,
                    'assigned_by' => $currentUserId,
                    'assigned_at' => now(),
                    'booking_status' => 'Approved',
                    'service_details' => json_encode($serviceDetails),
                    'updated_at' => now(),
                ]);

            if (! empty($assignedTechIds)) {
                self::syncAutoStartForTechnicians($assignedTechIds);
            }

            $personnelSummary = collect($ocularPersonnel)
                ->map(fn ($p) => "{$p['full_name']} ({$p['role_name']})")
                ->implode(', ');

            $this->logActivity(
                $currentUserId,
                'APPROVE_OCULAR_INSPECTION',
                sprintf('Approved Ocular Inspection #%d and assigned %d personnel: %s.', $bookingId, count($ocularPersonnel), $personnelSummary)
            );

            $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

            return [
                'message' => 'Ocular Inspection approved and personnel assigned! Assigned Technician / Admin Assistant can now create a tools-only checklist.',
                'data' => $this->mapBookings(collect([$updated]))->first(),
            ];
        }

        // CASE 3: Approved / Dispatched — Assign Technician Pair, Formed Team, + Optional Additional Teams / Technicians
        $techRule = function () {
            return \Illuminate\Validation\Rule::exists('users', 'user_id')->where(function ($query) {
                $query->whereIn('role_id', [5, 7])
                    ->where(function ($inner) {
                        $inner->whereNull('is_active')->orWhere('is_active', 1);
                    });
            });
        };

        $activeTeamRule = \Illuminate\Validation\Rule::exists('technician_teams', 'team_id')->where('status', 'Active');

        $validated = validator($payload, [
            'lead_technician_id' => ['nullable', 'integer', $techRule()],
            'assistant_technician_id' => ['nullable', 'integer', 'different:lead_technician_id', $techRule()],
            'assigned_tech_id' => ['nullable', 'integer', $techRule()],
            'assigned_team_id' => ['nullable', 'integer', $activeTeamRule],
            'additional_technician_ids' => ['nullable', 'array'],
            'additional_technician_ids.*' => ['integer', $techRule()],
            'additional_team_ids' => ['nullable', 'array'],
            'additional_team_ids.*' => ['integer', $activeTeamRule],
            'booking_status' => ['nullable', \Illuminate\Validation\Rule::in(self::BOOKING_ASSIGNABLE_STATUSES)],
        ])->validate();

        $leadTechId = $validated['lead_technician_id'] ?? $validated['assigned_tech_id'] ?? null;
        $assistantTechId = $validated['assistant_technician_id'] ?? null;
        $teamId = isset($validated['assigned_team_id']) && $validated['assigned_team_id'] !== null
            ? (int) $validated['assigned_team_id']
            : null;
        $rawAdditionalTechIds = array_values(array_unique(array_filter(array_map('intval', $validated['additional_technician_ids'] ?? []))));
        $rawAdditionalTeamIds = array_values(array_unique(array_filter(array_map('intval', $validated['additional_team_ids'] ?? []))));

        if ($teamId) {
            $rawAdditionalTeamIds = array_values(array_filter($rawAdditionalTeamIds, fn ($id) => $id !== $teamId));
        }

        // Enforce Sunday rest day, max daily slots, temporary team disband, and max 1 job/day per technician
        $schedCarbon = $booking->scheduled_date ? Carbon::parse($booking->scheduled_date) : now();
        $targetDateYmd = $schedCarbon->format('Y-m-d');

        if ($schedCarbon->isSunday()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_status' => ["Booking #{$bookingId} is scheduled on a Sunday ({$targetDateYmd}), which is a worker rest day. Please send a Reschedule Notice to the customer instead."],
            ]);
        }

        $dateSummary = self::getDateScheduleSummary($targetDateYmd, $bookingId, false);
        $isDateAlreadyDisbanded = (bool) $dateSummary['teams_disbanded'];

        if ($isDateAlreadyDisbanded && ($teamId || ! empty($rawAdditionalTeamIds))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'assigned_team_id' => ["Teams are temporarily disbanded on {$targetDateYmd} due to an odd technician assignment. Please select available individual technicians instead."],
            ]);
        }

        // Fetch team rows & members for any selected primary/additional teams
        $allRequestedTeamIds = array_values(array_unique(array_filter(array_merge($teamId ? [$teamId] : [], $rawAdditionalTeamIds))));
        $teamsById = collect();
        $membersByTeamId = collect();
        if (! empty($allRequestedTeamIds)) {
            $teamsById = DB::table('technician_teams')
                ->whereIn('team_id', $allRequestedTeamIds)
                ->get(['team_id', 'team_name', 'leader_id'])
                ->keyBy('team_id');
            $membersByTeamId = DB::table('technician_team_members')
                ->whereIn('team_id', $allRequestedTeamIds)
                ->orderBy('role_in_team', 'desc')
                ->get(['team_id', 'technician_id', 'role_in_team'])
                ->groupBy('team_id');
        }

        $isDeliverAndInstallBooking = ! empty($serviceDetails['ac_unit_order_id'])
            || (\Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders')
                && DB::table('ac_unit_orders')
                    ->where('installation_booking_id', $bookingId)
                    ->whereNotIn('order_status', ['Cancelled'])
                    ->exists());

        if ((empty($leadTechId) || empty($assistantTechId)) && $teamId) {
            $team = $teamsById->get($teamId);
            $teamMemberIds = ($membersByTeamId->get($teamId) ?? collect())
                ->pluck('technician_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $leadTechId = $leadTechId ?: ($team->leader_id ?? ($teamMemberIds[0] ?? null));
            $assistantTechId = $assistantTechId ?: collect($teamMemberIds)->first(fn ($id) => (int) $id !== (int) $leadTechId);
        }

        if (empty($leadTechId) || (! $isDeliverAndInstallBooking && empty($assistantTechId))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lead_technician_id' => ['Please assign a two-person technician team (Lead Technician & Assistant Technician) or select an active formed team with at least 2 members.'],
            ]);
        }

        $leadTechId = (int) $leadTechId;
        $assistantTechId = ! empty($assistantTechId) ? (int) $assistantTechId : null;

        if ($assistantTechId !== null && $leadTechId === $assistantTechId) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'assistant_technician_id' => ['The Lead and Assistant must be two different technicians.'],
            ]);
        }

        // Ensure additional individual technicians do not duplicate Lead or Assistant
        $additionalIndividualIds = array_values(array_filter(
            $rawAdditionalTechIds,
            fn ($id) => $id !== $leadTechId && ($assistantTechId === null || $id !== $assistantTechId)
        ));

        // Expand any additional formed teams into their member technician IDs
        $additionalTeamMemberIds = [];
        $additionalTeamsPayload = [];
        foreach ($rawAdditionalTeamIds as $extraTeamId) {
            $extraTeam = $teamsById->get($extraTeamId);
            $extraMemberIds = ($membersByTeamId->get($extraTeamId) ?? collect())
                ->pluck('technician_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! $extraTeam || count($extraMemberIds) < 2) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'additional_team_ids' => ['Each additional formed team must be active and have at least 2 technicians.'],
                ]);
            }

            foreach ($extraMemberIds as $mId) {
                if ($mId === $leadTechId || $mId === $assistantTechId || in_array($mId, $additionalTeamMemberIds, true) || in_array($mId, $additionalIndividualIds, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'additional_team_ids' => ["{$extraTeam->team_name} includes a technician who is already selected for this booking."],
                    ]);
                }
                $additionalTeamMemberIds[] = $mId;
            }

            $additionalTeamsPayload[] = [
                'team_id' => (int) $extraTeam->team_id,
                'team_name' => $extraTeam->team_name,
                'member_ids' => $extraMemberIds,
            ];
        }

        // Also include any 3rd+ members of primary team if primary team has > 2 members (only when not disbanded)
        $primaryExtraMemberIds = [];
        if ($teamId) {
            $primaryMembers = ($membersByTeamId->get($teamId) ?? collect())
                ->pluck('technician_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            foreach ($primaryMembers as $pmId) {
                if ($pmId !== $leadTechId && $pmId !== $assistantTechId && ! in_array($pmId, $additionalTeamMemberIds, true) && ! in_array($pmId, $additionalIndividualIds, true)) {
                    $primaryExtraMemberIds[] = $pmId;
                }
            }
        }

        $allAssignedTechIds = array_values(array_unique(array_filter(array_merge(
            [$leadTechId, $assistantTechId],
            $primaryExtraMemberIds,
            $additionalTeamMemberIds,
            $additionalIndividualIds
        ))));

        // Odd technician addition (e.g. +1, +3, +5, +7, +9) or odd total technicians (>= 3) automatically triggers temporary disband for this day only
        $isOddAdditionalCount = (count($additionalIndividualIds) % 2 === 1)
            || (count($allAssignedTechIds) >= 3 && count($allAssignedTechIds) % 2 === 1);
        if ($isOddAdditionalCount) {
            // Convert any selected primary/additional teams into individual technicians for this day
            $teamId = null;
            if (! empty($additionalTeamMemberIds) || ! empty($primaryExtraMemberIds)) {
                $additionalIndividualIds = array_values(array_unique(array_merge(
                    $primaryExtraMemberIds,
                    $additionalTeamMemberIds,
                    $additionalIndividualIds
                )));
                $additionalTeamMemberIds = [];
                $additionalTeamsPayload = [];
            }
        }

        $maxDailySlots = (int) config('booking_schedule.max_daily_slots', 5);
        $maxJobsPerDay = (int) config('booking_schedule.max_jobs_per_team_per_day', 1);

        $slotsNeededForThisBooking = max(
            1 + count($additionalTeamsPayload),
            (int) ceil(count($allAssignedTechIds) / 2)
        );
        $projectedDailySlots = $dateSummary['fixed_slots']
            + (int) ceil(($dateSummary['standard_assigned_techs_sum'] + count($allAssignedTechIds)) / 2);

        if ($projectedDailySlots > $maxDailySlots) {
            $remainingSlots = max(0, $maxDailySlots - $dateSummary['slots_used']);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_status' => ["This assignment requires {$slotsNeededForThisBooking} slot(s) on {$targetDateYmd}, but only {$remainingSlots} of {$maxDailySlots} daily slot(s) remain available."],
            ]);
        }

        // Verify selected teams are not already booked on targetDateYmd (when teams are active)
        $finalSelectedTeamIds = array_values(array_unique(array_filter(array_merge(
            $teamId ? [$teamId] : [],
            array_column($additionalTeamsPayload, 'team_id')
        ))));
        foreach ($finalSelectedTeamIds as $checkTeamId) {
            if (in_array((int) $checkTeamId, $dateSummary['assigned_team_ids'], true)) {
                $teamRow = $teamsById->get($checkTeamId) ?: DB::table('technician_teams')->where('team_id', $checkTeamId)->first(['team_name']);
                $teamLabel = $teamRow->team_name ?? "Team #{$checkTeamId}";
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'assigned_team_id' => ["{$teamLabel} already has a job assigned on {$targetDateYmd}. Each team can only have {$maxJobsPerDay} job per day."],
                ]);
            }
        }

        // Verify NO assigned technician (Lead, Assistant, extra team member, or extra individual tech) is already booked on targetDateYmd
        $techUsers = DB::table('users')
            ->whereIn('user_id', $allAssignedTechIds)
            ->get(['user_id', 'given_name', 'middle_name', 'last_name'])
            ->keyBy('user_id');

        $unavailableOnTargetDate = \App\Models\TechnicianStatusSchedule::mapUnavailableOnDate($targetDateYmd);
        $overrideUnavailable = filter_var($request->input('override_unavailable', false), FILTER_VALIDATE_BOOLEAN);
        $overrideReason = trim((string) $request->input('override_reason', ''));

        foreach ($allAssignedTechIds as $tId) {
            if (isset($unavailableOnTargetDate[(int) $tId])) {
                $tUser = $techUsers->get($tId);
                $tName = $tUser ? $this->formatName($tUser->given_name, $tUser->middle_name, $tUser->last_name) : "Technician #{$tId}";
                $statusLabel = $unavailableOnTargetDate[(int) $tId]['status'];
                if (! ($isDeliverAndInstallBooking && (int) $tId === $leadTechId && $overrideUnavailable && $overrideReason !== '')) {
                    $fieldKey = ((int) $tId === $assistantTechId) ? 'assistant_technician_id' : 'lead_technician_id';
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $fieldKey => ["{$tName} is marked as {$statusLabel} on {$targetDateYmd} and cannot be assigned."],
                    ]);
                }
            }

            if (in_array((int) $tId, $dateSummary['assigned_tech_ids'], true)) {
                $tUser = $techUsers->get($tId);
                $tName = $tUser ? $this->formatName($tUser->given_name, $tUser->middle_name, $tUser->last_name) : "Technician #{$tId}";
                if (! ($isDeliverAndInstallBooking && (int) $tId === $leadTechId && $overrideUnavailable && $overrideReason !== '')) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'lead_technician_id' => ["{$tName} already has a job assigned on {$targetDateYmd}. Each technician can only be assigned {$maxJobsPerDay} job per day."],
                    ]);
                }
            }
        }

        // Build clean structured roster metadata for service_details
        $formatTechName = function (int $uid) use ($techUsers): string {
            $u = $techUsers->get($uid);
            return $u ? $this->formatName($u->given_name, $u->middle_name, $u->last_name) : "Technician #{$uid}";
        };

        $primaryTeamName = $teamId ? ($teamsById->get($teamId)->team_name ?? null) : null;
        $assignedTechRoster = [
            [
                'user_id' => $leadTechId,
                'full_name' => $formatTechName($leadTechId),
                'role' => 'Lead Technician',
                'team_id' => $teamId,
                'team_name' => $primaryTeamName,
            ],
        ];
        if ($assistantTechId !== null) {
            $assignedTechRoster[] = [
                'user_id' => $assistantTechId,
                'full_name' => $formatTechName($assistantTechId),
                'role' => 'Assistant Technician',
                'team_id' => $teamId,
                'team_name' => $primaryTeamName,
            ];
        }

        $formattedAdditionalTeams = [];
        foreach ($additionalTeamsPayload as $et) {
            $formattedMembers = [];
            foreach ($et['member_ids'] as $mId) {
                $mName = $formatTechName($mId);
                $formattedMembers[] = [
                    'user_id' => $mId,
                    'full_name' => $mName,
                ];
                $assignedTechRoster[] = [
                    'user_id' => $mId,
                    'full_name' => $mName,
                    'role' => 'Additional Team Member',
                    'team_id' => $et['team_id'],
                    'team_name' => $et['team_name'],
                ];
            }
            $formattedAdditionalTeams[] = [
                'team_id' => $et['team_id'],
                'team_name' => $et['team_name'],
                'members' => $formattedMembers,
            ];
        }

        $formattedAdditionalTechs = [];
        foreach ($additionalIndividualIds as $extraId) {
            $eName = $formatTechName($extraId);
            $formattedAdditionalTechs[] = [
                'user_id' => $extraId,
                'full_name' => $eName,
                'role' => 'Additional Technician',
            ];
            $assignedTechRoster[] = [
                'user_id' => $extraId,
                'full_name' => $eName,
                'role' => 'Additional Technician',
                'team_id' => null,
                'team_name' => null,
            ];
        }

        unset(
            $serviceDetails['payment_due_at'],
            $serviceDetails['reschedule_notice_by_manager'],
            $serviceDetails['reschedule_notice_original_date'],
            $serviceDetails['reschedule_notice_blocked_period'],
            $serviceDetails['job_started_by_tech'],
            $serviceDetails['job_started_at']
        );

        $serviceDetails['assigned_technicians'] = $assignedTechRoster;
        $serviceDetails['additional_technicians'] = $formattedAdditionalTechs;
        $serviceDetails['additional_teams'] = $formattedAdditionalTeams;
        $serviceDetails['slots_consumed'] = $slotsNeededForThisBooking;
        $serviceDetails['temp_team_disband'] = $isOddAdditionalCount;

        DB::transaction(function () use ($bookingId, $leadTechId, $assistantTechId, $teamId, $currentUserId, $targetStatus, $serviceDetails, $request, $isOddAdditionalCount, $targetDateYmd) {
            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'lead_technician_id' => $leadTechId,
                    'assistant_technician_id' => $assistantTechId,
                    'assigned_tech_id' => $leadTechId,
                    'assigned_team_id' => $teamId,
                    'assigned_by' => $currentUserId,
                    'assigned_at' => now(),
                    'booking_status' => $targetStatus,
                    'service_details' => json_encode($serviceDetails),
                    'updated_at' => now(),
                ]);

            // If this odd addition triggers temporary disband on targetDateYmd, clear formed team links on other bookings on that date only (keeping all assigned technicians intact)
            if ($isOddAdditionalCount) {
                $sameDayTeamBookings = DB::table('bookings')
                    ->where('booking_id', '!=', $bookingId)
                    ->whereDate('scheduled_date', $targetDateYmd)
                    ->whereNotIn('booking_status', ['Cancelled', 'Pending', 'Payment Incomplete', 'Reschedule Notice'])
                    ->where(function ($q) {
                        $q->whereNotNull('assigned_team_id')
                            ->orWhere('service_details', 'like', '%"additional_teams":[{%');
                    })
                    ->get(['booking_id', 'service_details']);

                foreach ($sameDayTeamBookings as $otherB) {
                    $otherDetails = ! empty($otherB->service_details)
                        ? (is_string($otherB->service_details) ? (json_decode($otherB->service_details, true) ?: []) : (array) $otherB->service_details)
                        : [];

                    if (! empty($otherDetails['additional_teams']) && is_array($otherDetails['additional_teams'])) {
                        $existingExtra = is_array($otherDetails['additional_technicians'] ?? null)
                            ? $otherDetails['additional_technicians']
                            : [];
                        $existingExtraIds = array_map(fn ($e) => (int) ($e['user_id'] ?? 0), $existingExtra);
                        foreach ($otherDetails['additional_teams'] as $at) {
                            foreach (($at['members'] ?? []) as $mem) {
                                $mUid = (int) ($mem['user_id'] ?? 0);
                                if ($mUid && ! in_array($mUid, $existingExtraIds, true)) {
                                    $existingExtra[] = [
                                        'user_id' => $mUid,
                                        'full_name' => $mem['full_name'] ?? "Technician #{$mUid}",
                                        'role' => 'Additional Technician',
                                    ];
                                    $existingExtraIds[] = $mUid;
                                }
                            }
                        }
                        $otherDetails['additional_technicians'] = $existingExtra;
                        $otherDetails['additional_teams'] = [];
                    }

                    if (! empty($otherDetails['assigned_technicians']) && is_array($otherDetails['assigned_technicians'])) {
                        $otherDetails['assigned_technicians'] = array_map(function ($t) {
                            $t['team_id'] = null;
                            $t['team_name'] = null;
                            return $t;
                        }, $otherDetails['assigned_technicians']);
                    }

                    DB::table('bookings')
                        ->where('booking_id', $otherB->booking_id)
                        ->update([
                            'assigned_team_id' => null,
                            'service_details' => json_encode($otherDetails),
                            'updated_at' => now(),
                        ]);
                }
            }

            // Issue Acknowledgement Receipt (AR) for confirmed reservation/reschedule booking fee
            $bookingModel = \App\Models\Booking::find($bookingId);
            if ($bookingModel && $request->user()) {
                $paidFees = \App\Models\Payment::where('booking_id', $bookingId)
                    ->where('payment_status', 'Paid')
                    ->where('amount_paid', '>', 0)
                    ->orderBy('payment_id')
                    ->get();

                $receiptService = app(\App\Services\ReceiptService::class);
                foreach ($paidFees as $feePay) {
                    $receiptService->issueForBookingPayment($bookingModel, $feePay, $request->user());
                }
            }
        });

        if ($targetStatus === 'Approved') {
            self::syncAutoStartForTechnicians($allAssignedTechIds);
        }

        $leadName = $formatTechName($leadTechId);
        $assistantName = $formatTechName($assistantTechId);
        $extraCount = count($allAssignedTechIds) - 2;

        $desc = $extraCount > 0
            ? sprintf(
                'Approved booking #%d and assigned %d technicians (%s, %s + %d additional; %d slot(s)%s).',
                $bookingId,
                count($allAssignedTechIds),
                $leadName,
                $assistantName,
                $extraCount,
                $slotsNeededForThisBooking,
                $isOddAdditionalCount ? '; teams temporarily disbanded for ' . $targetDateYmd : ''
            )
            : sprintf(
                'Approved booking #%d and assigned team: %s (Lead) & %s (Assistant).',
                $bookingId,
                $leadName,
                $assistantName
            );

        $this->logActivity($currentUserId, 'APPROVE', $desc);

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => $isOddAdditionalCount
                ? "Booking approved with {$slotsNeededForThisBooking} slot(s). Teams are temporarily disbanded on {$targetDateYmd} due to odd technician assignment."
                : 'Booking approved and technicians assigned successfully.',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Handle Manager / Super Admin declaration of booking completion after verifying technician payment turnover
     * and recording who requested the service.
     */
    protected function handleCompleteBookingAction(Request $request, int $bookingId): array
    {
        $booking = DB::table('bookings')->where('booking_id', $bookingId)->first();

        if (! $booking) {
            abort(404);
        }

        $latestChecklist = DB::table('tool_checklists')
            ->where('booking_id', $bookingId)
            ->orderByDesc('checklist_id')
            ->first(['checklist_id', 'status']);

        if (! $latestChecklist || $latestChecklist->status !== 'Completed') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'checklist' => ['Please ensure the Tools & Materials Checklist is marked Completed by the Tools Man before completing this booking.'],
            ]);
        }

        $serviceDetails = [];
        if (! empty($booking->service_details)) {
            $serviceDetails = is_string($booking->service_details)
                ? (json_decode($booking->service_details, true) ?: [])
                : (is_array($booking->service_details) ? $booking->service_details : []);
        }

        if (empty($serviceDetails['payment_turnover'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_turnover' => ['The assigned technician must turn over the collected customer payment before this booking can be completed.'],
            ]);
        }

        if (($serviceDetails['payment_turnover']['status'] ?? '') === 'Invalid' || ! empty($serviceDetails['payment_turnover']['is_invalid'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_turnover' => ['This payment turnover was marked Invalid. The technician must edit and resubmit the turnover first.'],
            ]);
        }

        $linkedOrder = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('ac_unit_orders')) {
            $linkedOrder = DB::table('ac_unit_orders')
                ->where('installation_booking_id', $bookingId)
                ->orWhere(function ($q) use ($serviceDetails) {
                    if (! empty($serviceDetails['ac_unit_order_id'])) {
                        $q->where('order_id', (int) $serviceDetails['ac_unit_order_id']);
                    }
                })
                ->first();
        }

        $linkedItemOrderForCalc = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('item_orders')) {
            $linkedItemOrderForCalc = DB::table('item_orders')
                ->where('linked_booking_id', $bookingId)
                ->whereNotIn('order_status', ['Cancelled'])
                ->first();
            if (! $linkedItemOrderForCalc && ! empty($serviceDetails['item_order_id'])) {
                $linkedItemOrderForCalc = DB::table('item_orders')
                    ->where('order_id', (int) $serviceDetails['item_order_id'])
                    ->whereNotIn('order_status', ['Cancelled'])
                    ->first();
            }
        }

        $validated = $request->validate([
            'requested_by_name' => ['nullable', 'string', 'max:255'],
            'payment_verified' => ['nullable'],
            'amount_turned_over' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'installation_fee' => ['nullable', 'numeric', 'min:0'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
            'purchase_receipt_image' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:8192',
            ],
        ]);

        $receiptPath = null;
        if ($request->hasFile('purchase_receipt_image')) {
            $receiptPath = $request->file('purchase_receipt_image')->store('receipts/unit_purchases', 'public');
        }

        $clientUser = DB::table('users')->where('user_id', $booking->client_id)->first(['given_name', 'middle_name', 'last_name', 'contact_number', 'address']);
        $defaultClientName = $clientUser ? $this->formatName($clientUser->given_name, $clientUser->middle_name, $clientUser->last_name) : 'Customer';
        $requestedByName = ! empty(trim((string) ($validated['requested_by_name'] ?? '')))
            ? trim((string) $validated['requested_by_name'])
            : ($serviceDetails['requested_by_name'] ?? $defaultClientName);

        $turnover = $serviceDetails['payment_turnover'] ?? [];
        $turnover['verified_by_manager'] = true;
        $turnover['verified_by_user_id'] = (int) $request->user()->user_id;
        $turnover['verified_at'] = now()->toISOString();
        $turnover['is_invalid'] = false;
        $turnover['invalid_reason'] = null;
        if (isset($validated['amount_turned_over']) && $validated['amount_turned_over'] !== null) {
            $turnover['amount_turned_over'] = (float) $validated['amount_turned_over'];
        }
        if (! empty($validated['verification_notes'])) {
            $turnover['verification_notes'] = $validated['verification_notes'];
        }

        $turnedOverAmount = isset($validated['amount_turned_over']) && $validated['amount_turned_over'] !== null
            ? (float) $validated['amount_turned_over']
            : (isset($turnover['net_collected']) ? (float) $turnover['net_collected'] : null);

        $totalServicePrice = (float) ($validated['installation_fee'] ?? ($turnover['total_service_price'] ?? ($booking->base_price ?? 0.0)));
        if ($linkedOrder && isset($turnover['installation_fee']) && ! isset($validated['installation_fee'])) {
            $totalServicePrice = (float) $turnover['installation_fee'];
        }
        $isFeeWaived = ! empty($serviceDetails['booking_fee_waived'])
            || ($linkedItemOrderForCalc !== null)
            || ($linkedOrder !== null);
        $downPayment = isset($turnover['reservation_down_payment'])
            ? (float) $turnover['reservation_down_payment']
            : ($isFeeWaived ? 0.00 : (float) ($booking->service?->booking_fee ?? 50.00));
        $deliveryFee = (float) ($validated['delivery_fee'] ?? ($turnover['delivery_fee'] ?? ($linkedOrder->delivery_fee ?? 0.0)));
        $sparePartRem = $linkedItemOrderForCalc
            ? (float) ($turnover['spare_part_remaining_balance'] ?? $linkedItemOrderForCalc->remaining_balance ?? 0.0)
            : (float) ($turnover['spare_part_remaining_balance'] ?? 0.0);

        if ($turnedOverAmount === null) {
            $unitRem = $linkedOrder ? (float) ($turnover['unit_remaining_balance'] ?? $linkedOrder->remaining_unit_balance ?? 0.0) : 0.0;
            $baseSvcFee = isset($turnover['installation_fee']) ? (float) $turnover['installation_fee'] : $totalServicePrice;
            $turnedOverAmount = max(0.0, ($baseSvcFee - $downPayment) + $unitRem + $deliveryFee + $sparePartRem);
        }

        $turnover['amount_turned_over'] = $turnedOverAmount;
        $turnover['delivery_fee'] = $deliveryFee;
        $turnover['spare_part_remaining_balance'] = $sparePartRem;
        $turnover['status'] = 'Turnover Verified & Booking Completed';
        $turnoverMethod = $turnover['payment_method'] ?? ($booking->service_payment_method ?? 'Cash');
        $turnoverRef = $turnover['reference_number'] ?? null;
        if ($totalServicePrice <= 0 && $turnedOverAmount > 0 && ! $linkedOrder) {
            $totalServicePrice = $turnedOverAmount + $downPayment;
            $turnover['total_service_price'] = $totalServicePrice;
        }

        if ($receiptPath) {
            $serviceDetails['unit_purchase_receipt_path'] = $receiptPath;
            $serviceDetails['unit_purchase_receipt_url'] = asset('storage/' . $receiptPath);
        }
        if ($linkedOrder) {
            $serviceDetails['company_supplied_unit'] = true;
            $serviceDetails['unit_purchase_confirmed_at'] = now()->toISOString();
        }

        $serviceDetails['payment_turnover'] = $turnover;
        $serviceDetails['requested_by_name'] = $requestedByName;
        $serviceDetails['completed_by_manager_at'] = now()->toISOString();

        $finalBookingStatus = 'Completed';

        DB::transaction(function () use (
            $bookingId,
            $booking,
            $serviceDetails,
            $requestedByName,
            $request,
            $turnedOverAmount,
            $totalServicePrice,
            $downPayment,
            $deliveryFee,
            $turnoverMethod,
            $turnoverRef,
            $linkedOrder,
            $linkedItemOrderForCalc,
            $sparePartRem,
            $receiptPath,
            $finalBookingStatus,
            $clientUser,
            $defaultClientName
        ) {
            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'booking_status' => $finalBookingStatus,
                    'service_order_status' => $linkedOrder ? 'Completed' : ($booking->service_order_status ?? 'Completed'),
                    'service_details' => json_encode($serviceDetails),
                    'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . sprintf(
                        '[Manager Completion]: Payment turnover verified (₱%.2f via %s)%s. Service requested by: %s.',
                        (float) $turnedOverAmount,
                        $turnoverMethod,
                        $linkedOrder ? ' & AC Unit Purchase confirmed with receipt' : '',
                        $requestedByName
                    )),
                    'updated_at' => now(),
                ]);

            DB::table('service_reports')
                ->where('booking_id', $bookingId)
                ->update([
                    'status' => 'Completed',
                    'updated_at' => now(),
                ]);

            $existingPayments = DB::table('payment')
                ->where('booking_id', $bookingId)
                ->get();

            $hasReservationRow = $existingPayments->contains(function ($p) {
                $type = strtolower($p->payment_type ?? '');
                return str_contains($type, 'reservation') || str_contains($type, 'appointment');
            });

            $effectivePaymentAmount = $hasReservationRow ? (float) $turnedOverAmount : (float) max($totalServicePrice, $turnedOverAmount + $downPayment);

            $turnoverPayment = $existingPayments->first(function ($p) {
                $type = strtolower($p->payment_type ?? '');
                return str_contains($type, 'turnover') || str_contains($type, 'balance');
            });

            $paymentBookingPrice = $linkedItemOrderForCalc
                ? max(0.0, (float) ($turnover['installation_fee'] ?? ($totalServicePrice - $sparePartRem)))
                : $totalServicePrice;

            if ($turnoverPayment) {
                DB::table('payment')
                    ->where('payment_id', $turnoverPayment->payment_id)
                    ->update([
                        'amount_paid' => $effectivePaymentAmount,
                        'booking_price' => $paymentBookingPrice,
                        'unit_price' => $linkedOrder ? (float) $linkedOrder->unit_price : (float) ($turnoverPayment->unit_price ?? 0),
                        'spare_parts_price' => $sparePartRem > 0 ? $sparePartRem : (float) ($turnoverPayment->spare_parts_price ?? 0),
                        'payment_status' => 'Paid',
                        'payment_method' => $turnoverMethod,
                        'reference_number' => $turnoverRef ?: $turnoverPayment->reference_number,
                        'receipt_image' => $receiptPath ?: $turnoverPayment->receipt_image,
                        'payment_type' => 'Service Balance Turnover Payment',
                        'notes' => trim(($turnoverPayment->notes ? $turnoverPayment->notes . "\n" : '') . sprintf(
                            '[Manager Verified Turnover]: Verified and received by Manager %s.',
                            $request->user()->given_name ?? 'Manager'
                        )),
                        'payment_date' => now(),
                        'updated_at' => now(),
                    ]);
            } else {
                $zeroOrPendingPayment = $existingPayments->first(function ($p) {
                    return (float) $p->amount_paid <= 0;
                });

                if ($zeroOrPendingPayment) {
                    DB::table('payment')
                        ->where('payment_id', $zeroOrPendingPayment->payment_id)
                        ->update([
                            'amount_paid' => $effectivePaymentAmount,
                            'booking_price' => $paymentBookingPrice,
                            'unit_price' => $linkedOrder ? (float) $linkedOrder->unit_price : 0.00,
                            'spare_parts_price' => $sparePartRem,
                            'payment_status' => 'Paid',
                            'payment_method' => $turnoverMethod,
                            'reference_number' => $turnoverRef ?: $zeroOrPendingPayment->reference_number,
                            'receipt_image' => $receiptPath ?: $zeroOrPendingPayment->receipt_image,
                            'payment_type' => 'Service Balance Turnover Payment',
                            'notes' => 'Post-service payment turnover verified and received by Manager.',
                            'payment_date' => now(),
                            'updated_at' => now(),
                        ]);
                } elseif ($effectivePaymentAmount > 0) {
                    DB::table('payment')->insert([
                        'booking_id' => $bookingId,
                        'booking_price' => $paymentBookingPrice,
                        'unit_price' => $linkedOrder ? (float) $linkedOrder->unit_price : 0.00,
                        'spare_parts_price' => $sparePartRem,
                        'amount_paid' => $effectivePaymentAmount,
                        'payment_status' => 'Paid',
                        'payment_method' => $turnoverMethod,
                        'payment_type' => 'Service Balance Turnover Payment',
                        'reference_number' => $turnoverRef,
                        'receipt_image' => $receiptPath,
                        'notes' => 'Post-service payment turnover verified and received by Manager upon completion.',
                        'payment_date' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } elseif ($existingPayments->isEmpty()) {
                    DB::table('payment')->insert([
                        'booking_id' => $bookingId,
                        'booking_price' => $paymentBookingPrice,
                        'unit_price' => $linkedOrder ? (float) $linkedOrder->unit_price : 0.00,
                        'spare_parts_price' => $sparePartRem,
                        'amount_paid' => $totalServicePrice,
                        'payment_status' => 'Paid',
                        'payment_method' => $turnoverMethod,
                        'payment_type' => 'Service Payment',
                        'reference_number' => $turnoverRef,
                        'receipt_image' => $receiptPath,
                        'notes' => 'Payment recorded upon completion and verified by Manager.',
                        'payment_date' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('payment')
                ->where('booking_id', $bookingId)
                ->whereNotIn('payment_status', ['Returned', 'Non-Refundable'])
                ->update([
                    'payment_status' => 'Paid',
                    'updated_at' => now(),
                ]);

            if ($linkedOrder) {
                $this->finalizeAcUnitPurchaseSale(
                    $linkedOrder,
                    $bookingId,
                    (int) $request->user()->user_id,
                    $this->formatName($request->user()->given_name ?? '', $request->user()->middle_name ?? '', $request->user()->last_name ?? '') ?: 'Manager',
                    $receiptPath ?: $linkedOrder->manager_receipt_path,
                    $deliveryFee,
                    $totalServicePrice,
                    $turnoverMethod,
                    $defaultClientName,
                    $clientUser->contact_number ?? $linkedOrder->contact_number,
                    $linkedOrder->delivery_address ?: ($clientUser->address ?? null)
                );
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('item_orders')) {
                $linkedItemOrder = DB::table('item_orders')
                    ->where('linked_booking_id', $bookingId)
                    ->whereNotIn('order_status', ['Completed', 'Cancelled'])
                    ->lockForUpdate()
                    ->first();

                if ($linkedItemOrder) {
                    $completerName = $this->formatName($request->user()->given_name ?? '', $request->user()->middle_name ?? '', $request->user()->last_name ?? '') ?: 'Staff';
                    $receiptRef = $linkedItemOrder->receipt_reference_number ?: ('CT-RCP-' . now()->format('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)));

                    if (! $linkedItemOrder->stock_deducted && ! $linkedItemOrder->is_order_base) {
                        $spItem = DB::table('inventory_items')->where('item_id', $linkedItemOrder->item_id)->lockForUpdate()->first();
                        if ($spItem && (int) $spItem->quantity_on_hand > 0) {
                            DB::table('inventory_items')->where('item_id', $spItem->item_id)->update([
                                'quantity_on_hand' => max(0, (int) $spItem->quantity_on_hand - (int) $linkedItemOrder->quantity),
                                'last_updated' => now(),
                            ]);
                        }
                    }

                    DB::table('item_orders')
                        ->where('order_id', $linkedItemOrder->order_id)
                        ->update([
                            'amount_paid' => $linkedItemOrder->total_amount,
                            'remaining_balance' => 0.00,
                            'stock_deducted' => true,
                            'order_status' => 'Completed',
                            'confirmed_by' => (int) $request->user()->user_id,
                            'confirmed_by_name' => $completerName,
                            'transaction_date' => now(),
                            'receipt_reference_number' => $receiptRef,
                            'updated_at' => now(),
                        ]);
                }
            }

            // Automatically issue official Service Invoice (INV) inside the completion transaction
            $completedBookingModel = \App\Models\Booking::find($bookingId);
            $finalPaymentModel = \App\Models\Payment::where('booking_id', $bookingId)
                ->orderByDesc('payment_id')
                ->first();
            $issuedInvoice = null;
            if ($completedBookingModel && $finalPaymentModel && $request->user()) {
                $issuedInvoice = app(\App\Services\ReceiptService::class)->issueForBookingPayment(
                    $completedBookingModel,
                    $finalPaymentModel,
                    $request->user()
                );
            }

            if ($issuedInvoice && isset($linkedItemOrder) && $linkedItemOrder) {
                DB::table('item_orders')
                    ->where('order_id', $linkedItemOrder->order_id)
                    ->update(['receipt_reference_number' => $issuedInvoice->receipt_number]);
            }

            $this->logActivity(
                (int) $request->user()->user_id,
                'COMPLETE_BOOKING',
                sprintf(
                    'Verified payment turnover (₱%.2f via %s)%s and declared Booking #%d as Completed (Requested by: %s).',
                    (float) $turnedOverAmount,
                    $turnoverMethod,
                    $linkedOrder ? ' + confirmed AC unit purchase with receipt' : '',
                    $bookingId,
                    $requestedByName
                )
            );
        });

        $forecasting = app(\App\Services\ForecastingService::class);
        if ($linkedOrder) {
            $forecasting->activateAcUnitWarrantyForecast((int) $linkedOrder->ac_unit_id, [
                'warranty_tiers_snapshot' => $linkedOrder->warranty_tiers_snapshot ?? null,
                'customer_name' => $defaultClientName,
                'customer_contact' => $clientUser->contact_number ?? $linkedOrder->contact_number,
                'warranty_start_date' => now()->toDateString(),
            ]);
        }
        $forecasting->generateCustomerForecastForBooking($bookingId);

        // Once this booking is completed (checklist completed + payment turned over + booking completed),
        // automatically start the next eligible present scheduled booking for the assigned technicians.
        self::syncAutoStartForTechnicians(self::getAssignedTechnicianIdsForBooking($booking));

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => $linkedOrder
                ? 'AC unit purchase confirmed with receipt, reflected to Admin Assistant, warranty & spare parts reservation activated, and booking declared Completed!'
                : 'Payment turnover verified, recorded to Sales & Records, and booking declared Completed!',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Finalize an AC Unit Order sale so it marks ac_units_inventory as Sold and inserts/updates inventory_sales
     * (immediately reflecting to Admin Assistant Sold Units & Sales Records).
     */
    protected function finalizeAcUnitPurchaseSale(
        object $order,
        ?int $bookingId,
        int $managerId,
        string $managerName,
        ?string $receiptPath,
        float $deliveryFee,
        float $installationFee,
        string $paymentMethod,
        string $customerName,
        ?string $customerContact,
        ?string $customerAddress
    ): void {
        $acUnit = DB::table('ac_units_inventory')->where('ac_unit_id', $order->ac_unit_id)->first();
        if (! $acUnit) {
            return;
        }

        $unitPrice = (float) ($order->unit_price ?: ($acUnit->selling_price ?: $acUnit->purchase_price));
        $costPrice = (float) ($acUnit->purchase_price ?? 0);
        $profit = round($unitPrice - $costPrice, 2);

        DB::table('ac_unit_orders')
            ->where('order_id', $order->order_id)
            ->update([
                'manager_receipt_path' => $receiptPath,
                'delivery_fee' => $deliveryFee,
                'installation_fee' => $installationFee,
                'remaining_unit_balance' => 0.00,
                'order_status' => 'Completed',
                'confirmed_by' => $managerId,
                'confirmed_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('ac_units_inventory')
            ->where('ac_unit_id', $acUnit->ac_unit_id)
            ->update([
                'status' => 'Sold',
                'selling_price' => $unitPrice,
                'customer_name' => $customerName,
                'customer_contact' => $customerContact,
                'sold_at' => now(),
                'updated_at' => now(),
            ]);

        $warrantyService = app(\App\Services\WarrantyTierService::class);
        $snapshotRaw = $order->warranty_tiers_snapshot ?? ($acUnit->warranty_tiers ?? null);
        $legacyMonths = $snapshotRaw === null ? (int) ($acUnit->warranty_period ?? 0) : null;
        $resolvedTiers = $warrantyService->resolveStoredTiers($snapshotRaw, $legacyMonths);
        $hasUnitWarranty = ! empty($resolvedTiers);
        $resolvedWarrantyMonths = $hasUnitWarranty
            ? max(1, $warrantyService->computeMaxDurationMonths($resolvedTiers))
            : 0;

        if (\Illuminate\Support\Facades\Schema::hasTable('inventory_sales')) {
            $existingSale = DB::table('inventory_sales')
                ->where('sale_type', 'ac_unit')
                ->where('ac_unit_id', $acUnit->ac_unit_id)
                ->first();

            $salePayload = [
                'booking_id' => $bookingId ?: $order->ocular_booking_id,
                'sale_type' => 'ac_unit',
                'ac_unit_id' => $acUnit->ac_unit_id,
                'item_name' => trim("{$acUnit->brand} {$acUnit->model}"),
                'brand' => $acUnit->brand,
                'model' => $acUnit->model,
                'serial_number' => $acUnit->serial_number,
                'sub_category' => $acUnit->ac_type,
                'motor_type' => $acUnit->motor_type ?? 'Inverter',
                'item_type' => 'AC Unit',
                'horsepower' => (string) $acUnit->horsepower,
                'quantity' => 1,
                'unit' => 'unit',
                'cost_price' => $costPrice,
                'unit_price' => $unitPrice,
                'total_amount' => $unitPrice,
                'profit' => $profit,
                'payment_method' => $paymentMethod ?: ($order->payment_method ?: 'Cash'),
                'payment_status' => 'Paid',
                'client_id' => (int) $order->client_id,
                'customer_name' => $customerName,
                'customer_contact' => $customerContact,
                'customer_address' => $customerAddress,
                'warranty_period' => $resolvedWarrantyMonths,
                'warranty_status' => $hasUnitWarranty ? 'Active' : 'Not Applicable',
                'sold_by' => $managerId,
                'sold_by_name' => $managerName,
                'notes' => sprintf(
                    'Confirmed AC Unit Purchase (Order #%d, Fulfillment: %s%s)',
                    $order->order_id,
                    str_replace('_', ' & ', ucfirst((string) $order->fulfillment_type)),
                    $deliveryFee > 0 ? sprintf(', Delivery Fee: ₱%.2f', $deliveryFee) : ''
                ),
                'sold_at' => now(),
                'updated_at' => now(),
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('inventory_sales', 'warranty_tiers_snapshot')) {
                $salePayload['warranty_tiers_snapshot'] = json_encode($resolvedTiers);
            }

            if ($existingSale) {
                DB::table('inventory_sales')->where('sale_id', $existingSale->sale_id)->update($salePayload);
            } else {
                $salePayload['created_at'] = now();
                DB::table('inventory_sales')->insert($salePayload);
            }
        }
    }

    /**
     * Confirm a standalone Pick Up or Delivery AC Unit Order with Manager receipt upload.
     */
    protected function handleConfirmUnitOrderAction(Request $request, int $orderId): array
    {
        $order = DB::table('ac_unit_orders')->where('order_id', $orderId)->first();
        if (! $order) {
            abort(404);
        }

        if ($order->order_status === 'Completed') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'order_id' => ['This AC unit order has already been confirmed and completed.'],
            ]);
        }

        $validated = $request->validate([
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
            'purchase_receipt_image' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:8192'],
        ], [
            'purchase_receipt_image.required' => 'Please upload a picture of the receipt to confirm that the customer successfully bought the AC unit.',
        ]);

        $receiptPath = $request->file('purchase_receipt_image')->store('receipts/unit_purchases', 'public');
        $clientUser = DB::table('users')->where('user_id', $order->client_id)->first(['given_name', 'middle_name', 'last_name', 'contact_number', 'address']);
        $clientName = $clientUser ? $this->formatName($clientUser->given_name, $clientUser->middle_name, $clientUser->last_name) : 'Customer';
        $managerId = (int) $request->user()->user_id;
        $managerName = $this->formatName($request->user()->given_name ?? '', $request->user()->middle_name ?? '', $request->user()->last_name ?? '') ?: 'Manager';
        $deliveryFee = $order->fulfillment_type === 'delivery'
            ? (float) ($validated['delivery_fee'] ?? ($order->delivery_fee ?? 0.0))
            : 0.0;

        DB::transaction(function () use (
            $order,
            $managerId,
            $managerName,
            $receiptPath,
            $deliveryFee,
            $clientName,
            $clientUser,
            $validated,
            $request
        ) {
            $this->finalizeAcUnitPurchaseSale(
                $order,
                $order->ocular_booking_id ? (int) $order->ocular_booking_id : null,
                $managerId,
                $managerName,
                $receiptPath,
                $deliveryFee,
                0.00,
                $order->payment_method ?: 'Cash',
                $clientName,
                $order->contact_number ?: ($clientUser->contact_number ?? null),
                $order->delivery_address ?: ($clientUser->address ?? null)
            );

            $acOrderModel = \App\Models\AcUnitOrder::find($order->order_id);
            $invReceipt = null;
            if ($acOrderModel && $request->user()) {
                $invReceipt = app(\App\Services\ReceiptService::class)->issueForAcUnitOrder(
                    $acOrderModel,
                    'final_settlement',
                    $request->user()
                );
            }

            if ($invReceipt && \Illuminate\Support\Facades\Schema::hasTable('inventory_sales') && \Illuminate\Support\Facades\Schema::hasColumn('inventory_sales', 'receipt_reference_number')) {
                DB::table('inventory_sales')
                    ->where('sale_type', 'ac_unit')
                    ->where('ac_unit_id', $order->ac_unit_id)
                    ->update(['receipt_reference_number' => $invReceipt->receipt_number]);
            }

            if ($order->ocular_booking_id) {
                $remPaid = (float) ($order->remaining_unit_balance ?? 0) + $deliveryFee;
                DB::table('payment')->insert([
                    'booking_id' => (int) $order->ocular_booking_id,
                    'booking_price' => $deliveryFee,
                    'unit_price' => (float) $order->unit_price,
                    'spare_parts_price' => 0.00,
                    'amount_paid' => $remPaid,
                    'payment_status' => 'Paid',
                    'payment_method' => $order->payment_method ?: 'Cash',
                    'payment_type' => $order->fulfillment_type === 'delivery'
                        ? 'AC Unit Full Balance & Delivery Fee'
                        : 'AC Unit Full Balance (Pick Up)',
                    'receipt_image' => $receiptPath,
                    'notes' => trim(($validated['verification_notes'] ?? '') . " Confirmed by {$managerName}."),
                    'payment_date' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('payment')
                    ->where('booking_id', (int) $order->ocular_booking_id)
                    ->whereNotIn('payment_status', ['Returned', 'Non-Refundable'])
                    ->update(['payment_status' => 'Paid', 'updated_at' => now()]);

                DB::table('bookings')
                    ->where('booking_id', (int) $order->ocular_booking_id)
                    ->whereNotIn('booking_status', ['Cancelled'])
                    ->update([
                        'booking_status' => 'Completed',
                        'service_order_status' => 'Completed',
                        'updated_at' => now(),
                    ]);
            }

            $this->logActivity(
                $managerId,
                'CONFIRM_UNIT_ORDER_PURCHASE',
                sprintf(
                    'Confirmed AC Unit Order #%d (%s) for %s with uploaded receipt (Delivery fee: ₱%.2f).',
                    $order->order_id,
                    $order->fulfillment_type,
                    $clientName,
                    $deliveryFee
                )
            );
        });

        $forecasting = app(\App\Services\ForecastingService::class);
        $forecasting->activateAcUnitWarrantyForecast((int) $order->ac_unit_id, [
            'warranty_tiers_snapshot' => $order->warranty_tiers_snapshot ?? null,
            'customer_name' => $clientName,
            'customer_contact' => $order->contact_number ?: ($clientUser->contact_number ?? null),
            'warranty_start_date' => now()->toDateString(),
        ]);
        if ($order->ocular_booking_id) {
            $forecasting->generateCustomerForecastForBooking((int) $order->ocular_booking_id);
        }

        return [
            'message' => 'AC unit purchase confirmed with receipt! Unit reflected as Sold to Admin Assistant, customer notified, and warranty + spare parts reservation activated.',
            'unit_orders' => $this->unitOrdersCollection(),
        ];
    }

    /**
     * Mark technician's submitted turnover payment as Invalid with a reason so the technician can edit and resubmit.
     */
    protected function handleInvalidateTurnoverAction(Request $request, int $bookingId): array
    {
        $booking = DB::table('bookings')->where('booking_id', $bookingId)->first();

        if (! $booking) {
            abort(404);
        }

        $validated = $request->validate([
            'invalid_reason' => ['required', 'string', 'min:2', 'max:1000'],
        ], [
            'invalid_reason.required' => 'Please enter a reason why the turnover payment is invalid.',
        ]);

        $serviceDetails = ! empty($booking->service_details)
            ? (is_string($booking->service_details) ? (json_decode($booking->service_details, true) ?: []) : (array) $booking->service_details)
            : [];

        if (empty($serviceDetails['payment_turnover'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_turnover' => ['No payment turnover has been submitted for this booking yet.'],
            ]);
        }

        $reason = trim($validated['invalid_reason']);
        $serviceDetails['payment_turnover']['status'] = 'Invalid';
        $serviceDetails['payment_turnover']['is_invalid'] = true;
        $serviceDetails['payment_turnover']['invalid_reason'] = $reason;
        $serviceDetails['payment_turnover']['invalidated_at'] = now()->toISOString();
        $serviceDetails['payment_turnover']['invalidated_by_user_id'] = (int) $request->user()->user_id;

        DB::table('bookings')
            ->where('booking_id', $bookingId)
            ->update([
                'service_details' => json_encode($serviceDetails),
                'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . sprintf(
                    '[Manager Invalidated Turnover]: Marked turnover as Invalid. Reason: %s',
                    $reason
                )),
                'updated_at' => now(),
            ]);

        $this->logActivity(
            (int) $request->user()->user_id,
            'INVALIDATE_TURNOVER',
            sprintf('Marked payment turnover for Booking #%d as Invalid. Reason: %s', $bookingId, $reason)
        );

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => 'Turnover marked as Invalid. The technician has been notified to edit and resubmit.',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Manager/Super Admin reviews a technician's Failed Booking report (Valid -> Cancel booking & forfeit fee; Invalid -> Notify technician).
     */
    protected function handleReviewFailedBookingAction(Request $request, int $bookingId): array
    {
        $booking = DB::table('bookings')->where('booking_id', $bookingId)->first();

        if (! $booking) {
            abort(404);
        }

        if (in_array($booking->booking_status, ['Completed', 'Cancelled'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'booking_id' => ['This booking has already been finalized (' . $booking->booking_status . ').'],
            ]);
        }

        $serviceDetails = ! empty($booking->service_details)
            ? (is_string($booking->service_details) ? (json_decode($booking->service_details, true) ?: []) : (array) $booking->service_details)
            : [];

        if (empty($serviceDetails['failed_booking'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'failed_booking' => ['No failed booking report has been submitted for this booking yet.'],
            ]);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', \Illuminate\Validation\Rule::in(['valid', 'invalid'])],
            'reason' => ['nullable', 'string', 'min:3', 'max:1000'],
            'invalid_reason' => ['nullable', 'string', 'min:3', 'max:1000'],
        ]);

        $decision = strtolower($validated['decision']);
        $reviewNote = trim((string) ($validated['invalid_reason'] ?? $validated['reason'] ?? ''));

        if ($decision === 'invalid' && $reviewNote === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'invalid_reason' => ['Please enter a reason why this failed booking report is invalid.'],
            ]);
        }

        $reviewerId = (int) $request->user()->user_id;
        $reviewerName = $request->user()->name ?: $this->formatName(
            $request->user()->given_name,
            $request->user()->middle_name ?? null,
            $request->user()->last_name
        );

        $failedReason = (string) ($serviceDetails['failed_booking']['reason'] ?? 'Customer refused to sign the quotation.');

        if ($decision === 'valid') {
            $serviceDetails['failed_booking']['status'] = 'Valid';
            $serviceDetails['failed_booking']['decision'] = 'valid';
            $serviceDetails['failed_booking']['reviewed_by_user_id'] = $reviewerId;
            $serviceDetails['failed_booking']['reviewed_by_name'] = $reviewerName;
            $serviceDetails['failed_booking']['reviewed_at'] = now()->toISOString();
            $serviceDetails['failed_booking']['review_notes'] = $reviewNote !== '' ? $reviewNote : null;
            $serviceDetails['failed_booking']['invalid_reason'] = null;

            $serviceDetails['booking_fee_forfeited'] = true;
            $serviceDetails['booking_fee_non_refundable'] = true;
            $serviceDetails['failed_booking_cancelled_at'] = now()->toISOString();

            $cancellationReason = $reviewNote !== ''
                ? "Customer refused to sign quotation — {$failedReason} (Verified: {$reviewNote})"
                : "Customer refused to sign quotation — {$failedReason}";

            DB::transaction(function () use ($bookingId, $booking, $reviewerId, $reviewerName, $failedReason, $cancellationReason, $serviceDetails, $request) {
                DB::table('bookings')
                    ->where('booking_id', $bookingId)
                    ->update([
                        'booking_status' => 'Cancelled',
                        'quotation_status' => 'Customer Refused to Sign',
                        'cancellation_reason' => $cancellationReason,
                        'service_details' => json_encode($serviceDetails),
                        'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . sprintf(
                            '[Manager Confirmed Failed Booking]: Valid — Booking cancelled. Customer refused to sign quotation (%s). Reservation booking fee forfeited and recorded in Sales & Records.',
                            $failedReason
                        )),
                        'updated_at' => now(),
                    ]);

                // Remove any unpaid balance payment rows so latestPayment reflects the Paid reservation booking fee in Sales & Records
                DB::table('payment')
                    ->where('booking_id', $bookingId)
                    ->where('payment_status', 'Pending')
                    ->where(function ($q) {
                        $q->where('payment_type', 'like', '%Balance%')
                            ->orWhere('payment_type', 'like', '%Turnover%');
                    })
                    ->delete();

                // Ensure existing reservation payment remains marked Paid & annotated cleanly
                DB::table('payment')
                    ->where('booking_id', $bookingId)
                    ->where(function ($q) {
                        $q->where('payment_type', 'like', '%Reservation%')
                            ->orWhere('payment_type', 'like', '%Appointment%');
                    })
                    ->where('payment_status', '!=', 'Returned')
                    ->update([
                        'payment_status' => 'Paid',
                        'notes' => 'Booking cancelled after quotation refusal — reservation fee forfeited and recorded in Sales & Records.',
                        'updated_at' => now(),
                    ]);

                $forfeitedBookingModel = \App\Models\Booking::find($bookingId);
                $forfeitedPayModel = \App\Models\Payment::where('booking_id', $bookingId)
                    ->where('payment_status', 'Paid')
                    ->where('amount_paid', '>', 0)
                    ->orderBy('payment_id')
                    ->first();
                if ($forfeitedBookingModel && $forfeitedPayModel && $request->user()) {
                    app(\App\Services\ReceiptService::class)->issueForBookingPayment(
                        $forfeitedBookingModel,
                        $forfeitedPayModel,
                        $request->user()
                    );
                }

                if (DB::table('service_reports')->where('booking_id', $bookingId)->exists()) {
                    DB::table('service_reports')
                        ->where('booking_id', $bookingId)
                        ->update([
                            'status' => 'Incomplete',
                            'recommendations' => 'Booking cancelled due to failed quotation signature: ' . $failedReason,
                            'updated_at' => now(),
                        ]);
                }

                $this->logActivity(
                    $reviewerId,
                    'FAILED_BOOKING_VALID',
                    sprintf(
                        'Manager %s confirmed Failed Booking #%d as Valid -> Cancelled booking and recorded booking fee in Sales & Records.',
                        $reviewerName,
                        $bookingId
                    )
                );
            });

            self::syncAutoStartForTechnicians(self::getAssignedTechnicianIdsForBooking($booking));

            $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

            return [
                'message' => 'Failed booking marked Valid. Booking has been Cancelled and the booking fee is recorded in Sales & Records.',
                'data' => $this->mapBookings(collect([$updated]))->first(),
            ];
        }

        // Decision === 'invalid'
        $serviceDetails['failed_booking']['status'] = 'Invalid';
        $serviceDetails['failed_booking']['decision'] = 'invalid';
        $serviceDetails['failed_booking']['reviewed_by_user_id'] = $reviewerId;
        $serviceDetails['failed_booking']['reviewed_by_name'] = $reviewerName;
        $serviceDetails['failed_booking']['reviewed_at'] = now()->toISOString();
        $serviceDetails['failed_booking']['review_notes'] = $reviewNote;
        $serviceDetails['failed_booking']['invalid_reason'] = $reviewNote;

        DB::table('bookings')
            ->where('booking_id', $bookingId)
            ->update([
                'service_details' => json_encode($serviceDetails),
                'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . sprintf(
                    '[Manager Invalidated Failed Booking]: Report marked Invalid by %s. Notice: %s',
                    $reviewerName,
                    $reviewNote
                )),
                'updated_at' => now(),
            ]);

        $this->logActivity(
            $reviewerId,
            'FAILED_BOOKING_INVALID',
            sprintf(
                'Manager %s marked Failed Booking #%d as Invalid and notified technician. Reason: %s',
                $reviewerName,
                $bookingId,
                $reviewNote
            )
        );

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => 'Failed booking report marked as Invalid. The technician has been notified.',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Submit a Manager Report regarding a Completed booking to the Super Admin (creates staff message & notification).
     */
    protected function handleReportBookingAction(Request $request, int $bookingId): array
    {
        $booking = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        if (! $booking) {
            abort(404);
        }

        if (! $request->filled('details') && $request->filled('elaboration')) {
            $request->merge(['details' => $request->input('elaboration')]);
        }

        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:2', 'max:160'],
            'details' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $sender = $request->user();
        $senderId = (int) $sender->user_id;
        $senderName = $this->formatName($sender->given_name ?? '', $sender->middle_name ?? '', $sender->last_name ?? '') ?: 'Manager';

        $mappedBooking = $this->mapBookings(collect([$booking]))->first();
        $clientName = $mappedBooking['client_name'] ?? 'Customer';
        $serviceName = $mappedBooking['service'] ?? 'Service';
        $teamName = $mappedBooking['assigned_team_name'] ?? ($mappedBooking['lead_technician_name'] ?? 'Assigned Team');

        $subjectLine = sprintf('Booking #%d Report: %s', $bookingId, trim($validated['subject']));
        $bodyText = sprintf(
            "Booking #%d (%s — Client: %s | Team: %s)\nReported by %s:\n%s",
            $bookingId,
            $serviceName,
            $clientName,
            $teamName,
            $senderName,
            trim($validated['details'])
        );

        if (! \Illuminate\Support\Facades\Schema::hasTable('staff_messages')) {
            \Illuminate\Support\Facades\Schema::create('staff_messages', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->id('message_id');
                $table->unsignedBigInteger('sender_id')->index();
                $table->unsignedBigInteger('recipient_id')->nullable()->index();
                $table->string('subject', 160)->nullable();
                $table->text('body');
                $table->boolean('is_read')->default(false);
                $table->timestamps();
            });
        }

        $superAdmins = DB::table('users')->where('role_id', 1)->pluck('user_id')->all();
        if (empty($superAdmins)) {
            DB::table('staff_messages')->insert([
                'sender_id' => $senderId,
                'recipient_id' => null,
                'subject' => mb_substr($subjectLine, 0, 160),
                'body' => $bodyText,
                'is_read' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            foreach ($superAdmins as $saId) {
                DB::table('staff_messages')->insert([
                    'sender_id' => $senderId,
                    'recipient_id' => (int) $saId,
                    'subject' => mb_substr($subjectLine, 0, 160),
                    'body' => $bodyText,
                    'is_read' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $rawBooking = DB::table('bookings')->where('booking_id', $bookingId)->first();
        $serviceDetails = ! empty($rawBooking->service_details)
            ? (is_string($rawBooking->service_details) ? (json_decode($rawBooking->service_details, true) ?: []) : (array) $rawBooking->service_details)
            : [];

        $reports = $serviceDetails['manager_reports'] ?? [];
        $reports[] = [
            'subject' => trim($validated['subject']),
            'details' => trim($validated['details']),
            'reported_by_user_id' => $senderId,
            'reported_by_name' => $senderName,
            'reported_at' => now()->toISOString(),
        ];
        $serviceDetails['manager_reports'] = $reports;

        DB::table('bookings')
            ->where('booking_id', $bookingId)
            ->update([
                'service_details' => json_encode($serviceDetails),
                'updated_at' => now(),
            ]);

        $this->logActivity(
            $senderId,
            'MANAGER_REPORT_TO_SUPERADMIN',
            sprintf('Submitted report to Super Admin for Booking #%d (%s): %s', $bookingId, trim($validated['subject']), trim($validated['details']))
        );

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => 'Report submitted! The Super Admin has been notified and received your message.',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Mark manager reports on a booking as reviewed/confirmed by the Super Admin.
     */
    protected function handleConfirmReportReviewAction(Request $request, int $bookingId): array
    {
        $rawBooking = DB::table('bookings')->where('booking_id', $bookingId)->first();
        abort_if(! $rawBooking, 404, 'Booking not found.');

        $reviewer = $request->user();
        $reviewerId = (int) $reviewer->user_id;
        $reviewerName = trim(($reviewer->first_name ?? '') . ' ' . ($reviewer->last_name ?? '')) ?: 'Super Admin';
        $nowIso = now()->toISOString();

        $serviceDetails = ! empty($rawBooking->service_details)
            ? (is_string($rawBooking->service_details) ? (json_decode($rawBooking->service_details, true) ?: []) : (array) $rawBooking->service_details)
            : [];

        $reports = is_array($serviceDetails['manager_reports'] ?? null) ? $serviceDetails['manager_reports'] : [];
        $updatedAny = false;

        foreach ($reports as $idx => $report) {
            if (! is_array($report)) {
                continue;
            }
            if (empty($report['reviewed_at'])) {
                $reports[$idx]['reviewed_at'] = $nowIso;
                $reports[$idx]['reviewed_by_user_id'] = $reviewerId;
                $reports[$idx]['reviewed_by_name'] = $reviewerName;
                $updatedAny = true;
            }
        }

        if ($updatedAny) {
            $serviceDetails['manager_reports'] = $reports;
            DB::table('bookings')
                ->where('booking_id', $bookingId)
                ->update([
                    'service_details' => json_encode($serviceDetails),
                    'updated_at' => now(),
                ]);
        }

        DB::table('staff_messages')
            ->where('recipient_id', $reviewerId)
            ->where('is_read', false)
            ->where('subject', 'like', "[Booking #{$bookingId} Report]%")
            ->update([
                'is_read' => true,
                'updated_at' => now(),
            ]);

        $this->logActivity(
            $reviewerId,
            'SUPERADMIN_CONFIRM_BOOKING_REPORT',
            sprintf('Confirmed review of manager report(s) for Booking #%d', $bookingId)
        );

        $updated = $this->bookingsBaseQuery()->where('bookings.booking_id', $bookingId)->first();

        return [
            'message' => 'Report review confirmed.',
            'data' => $this->mapBookings(collect([$updated]))->first(),
        ];
    }

    /**
     * Return all assigned technician IDs for a booking.
     */
    public static function getAssignedTechnicianIdsForBooking(object $booking): array
    {
        $ids = array_values(array_unique(array_filter([
            ! empty($booking->lead_technician_id) ? (int) $booking->lead_technician_id : null,
            ! empty($booking->assistant_technician_id) ? (int) $booking->assistant_technician_id : null,
            ! empty($booking->assigned_tech_id) ? (int) $booking->assigned_tech_id : null,
        ])));

        if (empty($ids) && ! empty($booking->assigned_team_id)) {
            $ids = DB::table('technician_team_members')
                ->where('team_id', (int) $booking->assigned_team_id)
                ->pluck('technician_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return $ids;
    }

    /**
     * Evaluate whether an Approved/Dispatched booking can automatically start right now:
     * 1) Its scheduled date must be present (today or earlier).
     * 2) Any recent/earlier or currently active booking assigned to its technicians must have:
     *    - Tools & Materials Checklist completed (status = 'Completed')
     *    - Collected payment turned over to Manager
     *    - Booking marked Completed (booking_status = 'Completed')
     */
    public static function evaluateBookingAutoStart(object $booking): array
    {
        $schedCarbon = ! empty($booking->scheduled_date) ? Carbon::parse($booking->scheduled_date) : null;
        $isScheduledDatePresent = $schedCarbon ? $schedCarbon->copy()->startOfDay()->lte(now()->startOfDay()) : false;

        $techIds = self::getAssignedTechnicianIdsForBooking($booking);
        if (empty($techIds)) {
            return [
                'is_scheduled_date_present' => $isScheduledDatePresent,
                'blocking_booking_id' => null,
                'can_auto_start' => false,
            ];
        }

        $teamIds = DB::table('technician_team_members')
            ->whereIn('technician_id', $techIds)
            ->pluck('team_id')
            ->unique()
            ->values()
            ->all();

        $bookingId = (int) $booking->booking_id;

        $otherBookings = DB::table('bookings')
            ->where('booking_id', '!=', $bookingId)
            ->whereIn('booking_status', ['Approved', 'Dispatched', 'In-Progress', 'Partially Completed', 'Completed'])
            ->where(function ($q) use ($techIds, $teamIds) {
                $q->whereIn('lead_technician_id', $techIds)
                    ->orWhereIn('assistant_technician_id', $techIds)
                    ->orWhereIn('assigned_tech_id', $techIds);

                if (! empty($teamIds)) {
                    $q->orWhere(function ($teamQuery) use ($teamIds) {
                        $teamQuery->whereNull('lead_technician_id')
                            ->whereNull('assistant_technician_id')
                            ->whereNull('assigned_tech_id')
                            ->whereIn('assigned_team_id', $teamIds);
                    });
                }
            })
            ->orderBy('scheduled_date')
            ->orderBy('booking_id')
            ->get([
                'booking_id',
                'service_id',
                'booking_status',
                'scheduled_date',
                'service_details',
            ]);

        if ($otherBookings->isEmpty()) {
            return [
                'is_scheduled_date_present' => $isScheduledDatePresent,
                'blocking_booking_id' => null,
                'can_auto_start' => $isScheduledDatePresent,
            ];
        }

        $otherIds = $otherBookings->pluck('booking_id')->all();
        $latestChecklists = DB::table('tool_checklists')
            ->whereIn('booking_id', $otherIds)
            ->orderByDesc('checklist_id')
            ->get(['checklist_id', 'booking_id', 'status'])
            ->groupBy('booking_id')
            ->map(fn ($items) => $items->first());

        $blockingBookingId = null;

        foreach ($otherBookings as $other) {
            $otherDetails = ! empty($other->service_details)
                ? (is_string($other->service_details) ? (json_decode($other->service_details, true) ?: []) : (array) $other->service_details)
                : [];

            $otherSched = ! empty($other->scheduled_date) ? Carbon::parse($other->scheduled_date) : null;

            $isCurrentlyActive = ($other->booking_status === 'In-Progress')
                || (! empty($otherDetails['job_started_by_tech']) && ! in_array($other->booking_status, ['Partially Completed', 'Completed'], true));

            $isPrecedingSchedule = $otherSched && $schedCarbon && (
                $otherSched->lt($schedCarbon)
                || ($otherSched->equalTo($schedCarbon) && (int) $other->booking_id < $bookingId)
            );

            if (! $isCurrentlyActive && ! $isPrecedingSchedule) {
                continue;
            }

            $latestCl = $latestChecklists->get($other->booking_id);
            $wasStartedInWorkflow = ! empty($otherDetails['job_started_by_tech']);
            $isOtherOcular = ((int) ($other->service_id ?? 0) === 4) || ! empty($otherDetails['is_ocular_inspection']);

            $isBookingCompleted = in_array($other->booking_status, ['Partially Completed', 'Completed'], true);
            $isChecklistCompleted = $latestCl
                ? ($latestCl->status === 'Completed')
                : (! $wasStartedInWorkflow && $isBookingCompleted);
            $isPaymentTurnedOver = $isOtherOcular
                || ! empty($otherDetails['payment_turnover'])
                || (! $wasStartedInWorkflow && $isBookingCompleted);

            if (! $isBookingCompleted || ! $isChecklistCompleted || ! $isPaymentTurnedOver) {
                $blockingBookingId = (int) $other->booking_id;
                break;
            }
        }

        return [
            'is_scheduled_date_present' => $isScheduledDatePresent,
            'blocking_booking_id' => $blockingBookingId,
            'can_auto_start' => $isScheduledDatePresent && $blockingBookingId === null,
        ];
    }

    /**
     * Synchronize auto-started state in chronological order for all Approved/Dispatched bookings
     * involving the given technician IDs.
     */
    /**
     * Extract all assigned technician user IDs for a booking (Lead, Assistant, extra teams, extra individuals).
     *
     * @return array<int>
     */
    public static function extractAssignedTechnicianIdsFromRow(object $row, ?array $serviceDetails = null): array
    {
        $details = $serviceDetails;
        if ($details === null) {
            $raw = $row->service_details ?? null;
            $details = ! empty($raw)
                ? (is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []))
                : [];
        }

        $ids = [];
        foreach (['lead_technician_id', 'assistant_technician_id', 'assigned_tech_id'] as $col) {
            if (! empty($row->{$col})) {
                $ids[] = (int) $row->{$col};
            }
        }

        foreach (($details['assigned_technicians'] ?? []) as $t) {
            if (! empty($t['user_id'])) {
                $ids[] = (int) $t['user_id'];
            }
        }
        foreach (($details['additional_technicians'] ?? []) as $t) {
            if (! empty($t['user_id'])) {
                $ids[] = (int) $t['user_id'];
            }
        }
        foreach (($details['additional_teams'] ?? []) as $team) {
            foreach (($team['members'] ?? []) as $m) {
                if (! empty($m['user_id'])) {
                    $ids[] = (int) $m['user_id'];
                }
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Extract all assigned formed team IDs for a booking (primary team + additional teams).
     *
     * @return array<int>
     */
    public static function extractAssignedTeamIdsFromRow(object $row, ?array $serviceDetails = null): array
    {
        $details = $serviceDetails;
        if ($details === null) {
            $raw = $row->service_details ?? null;
            $details = ! empty($raw)
                ? (is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []))
                : [];
        }

        $ids = [];
        if (! empty($row->assigned_team_id)) {
            $ids[] = (int) $row->assigned_team_id;
        }
        foreach (($details['additional_teams'] ?? []) as $team) {
            if (! empty($team['team_id'])) {
                $ids[] = (int) $team['team_id'];
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    public static function isOcularBookingRow(object $row, ?array $serviceDetails = null): bool
    {
        $details = $serviceDetails;
        if ($details === null) {
            $raw = $row->service_details ?? null;
            $details = ! empty($raw)
                ? (is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []))
                : [];
        }

        return ((int) ($row->service_id ?? 0) === 4)
            || stripos((string) ($row->service_name ?? ''), 'ocular') !== false
            || ! empty($details['is_ocular_inspection']);
    }

    /**
     * Determine whether a standard booking has an odd technician assignment triggering temporary disband for that day.
     */
    public static function bookingTriggersTempTeamDisband(object $row, ?array $serviceDetails = null): bool
    {
        $details = $serviceDetails;
        if ($details === null) {
            $raw = $row->service_details ?? null;
            $details = ! empty($raw)
                ? (is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []))
                : [];
        }

        if (self::isOcularBookingRow($row, $details)) {
            return false;
        }

        if (! empty($details['temp_team_disband'])) {
            return true;
        }

        $extraIndividualCount = is_array($details['additional_technicians'] ?? null)
            ? count($details['additional_technicians'])
            : 0;
        if ($extraIndividualCount % 2 === 1) {
            return true;
        }

        $allIds = self::extractAssignedTechnicianIdsFromRow($row, $details);
        return count($allIds) >= 3 && (count($allIds) % 2 === 1);
    }

    /**
     * Completed Ocular Inspections release their daily booking slot and technician assignment
     * once tools are returned and the checklist is completed.
     */
    public static function isCompletedOcularBookingRow(object $row, ?array $serviceDetails = null): bool
    {
        return self::isOcularBookingRow($row, $serviceDetails)
            && strcasecmp((string) ($row->booking_status ?? ''), 'Completed') === 0;
    }

    /**
     * Compute slots used, assigned technician/team IDs, and temporary team disband flag for a single date.
     *
     * @return array{slots_used:int,fixed_slots:int,standard_assigned_techs_sum:int,assigned_tech_ids:array<int>,assigned_team_ids:array<int>,teams_disbanded:bool}
     */
    public static function getDateScheduleSummary(string $dateYmd, ?int $excludeBookingId = null, bool $includePending = false): array
    {
        $excludedStatuses = $includePending
            ? ['Cancelled', 'Reschedule Notice']
            : ['Cancelled', 'Pending', 'Payment Incomplete', 'Reschedule Notice'];

        $query = DB::table('bookings')
            ->whereDate('scheduled_date', $dateYmd)
            ->whereNotIn('booking_status', $excludedStatuses);

        if ($excludeBookingId !== null) {
            $query->where('booking_id', '!=', $excludeBookingId);
        }

        $rows = $query->get([
            'booking_id',
            'service_id',
            'booking_status',
            'lead_technician_id',
            'assistant_technician_id',
            'assigned_tech_id',
            'assigned_team_id',
            'service_details',
        ]);

        $fixedSlots = 0;
        $standardAssignedTechsSum = 0;
        $assignedTechIds = [];
        $assignedTeamIds = [];
        $teamsDisbanded = false;

        foreach ($rows as $r) {
            $details = ! empty($r->service_details)
                ? (is_string($r->service_details) ? (json_decode($r->service_details, true) ?: []) : (array) $r->service_details)
                : [];

            if (self::isCompletedOcularBookingRow($r, $details)) {
                continue;
            }

            $isApprovedActive = ! in_array($r->booking_status, ['Pending', 'Payment Incomplete', 'Cancelled', 'Reschedule Notice'], true);
            $isOcular = self::isOcularBookingRow($r, $details);
            $techIds = self::extractAssignedTechnicianIdsFromRow($r, $details);
            $teamIds = self::extractAssignedTeamIdsFromRow($r, $details);

            if ($isApprovedActive) {
                $assignedTechIds = array_merge($assignedTechIds, $techIds);
                $assignedTeamIds = array_merge($assignedTeamIds, $teamIds);
                if (self::bookingTriggersTempTeamDisband($r, $details)) {
                    $teamsDisbanded = true;
                }
            }

            if ($isOcular || ! $isApprovedActive || empty($techIds)) {
                $fixedSlots += 1;
            } else {
                $standardAssignedTechsSum += max(2, count($techIds));
            }
        }

        $slotsUsed = $fixedSlots + (int) ceil($standardAssignedTechsSum / 2);

        return [
            'slots_used' => $slotsUsed,
            'fixed_slots' => $fixedSlots,
            'standard_assigned_techs_sum' => $standardAssignedTechsSum,
            'assigned_tech_ids' => array_values(array_unique($assignedTechIds)),
            'assigned_team_ids' => array_values(array_unique($assignedTeamIds)),
            'teams_disbanded' => $teamsDisbanded,
            'unavailable_technicians' => \App\Models\TechnicianStatusSchedule::mapUnavailableOnDate($dateYmd),
        ];
    }

    /**
     * Compute active daily slot counts per Y-m-d date (for customer calendar & full_dates calculation).
     *
     * @return array<string, int>
     */
    public static function computeDailySlotCountsFromRows($rows): array
    {
        $fixedByDate = [];
        $techSumByDate = [];

        foreach ($rows as $b) {
            if (empty($b->scheduled_date)) {
                continue;
            }
            $ymd = Carbon::parse($b->scheduled_date)->format('Y-m-d');
            $details = ! empty($b->service_details)
                ? (is_string($b->service_details) ? (json_decode($b->service_details, true) ?: []) : (array) $b->service_details)
                : [];

            if (self::isCompletedOcularBookingRow($b, $details)) {
                continue;
            }

            $isApprovedActive = ! in_array($b->booking_status, ['Pending', 'Payment Incomplete', 'Cancelled', 'Reschedule Notice'], true);
            $isOcular = self::isOcularBookingRow($b, $details);
            $techIds = self::extractAssignedTechnicianIdsFromRow($b, $details);

            if ($isOcular || ! $isApprovedActive || empty($techIds)) {
                $fixedByDate[$ymd] = ($fixedByDate[$ymd] ?? 0) + 1;
            } else {
                $techSumByDate[$ymd] = ($techSumByDate[$ymd] ?? 0) + max(2, count($techIds));
            }
        }

        $allDates = array_unique(array_merge(array_keys($fixedByDate), array_keys($techSumByDate)));
        $counts = [];
        foreach ($allDates as $ymd) {
            $counts[$ymd] = ($fixedByDate[$ymd] ?? 0) + (int) ceil(($techSumByDate[$ymd] ?? 0) / 2);
        }

        return $counts;
    }

    public static function syncAutoStartForTechnicians(array $technicianIds): void
    {
        $techIds = array_values(array_unique(array_filter(array_map('intval', $technicianIds))));
        if (empty($techIds)) {
            return;
        }

        $teamIds = DB::table('technician_team_members')
            ->whereIn('technician_id', $techIds)
            ->pluck('team_id')
            ->unique()
            ->values()
            ->all();

        $candidates = DB::table('bookings')
            ->whereIn('booking_status', ['Approved', 'Dispatched'])
            ->where(function ($q) use ($techIds, $teamIds) {
                $q->whereIn('lead_technician_id', $techIds)
                    ->orWhereIn('assistant_technician_id', $techIds)
                    ->orWhereIn('assigned_tech_id', $techIds);

                foreach ($techIds as $tId) {
                    $q->orWhere('service_details', 'like', '%"user_id":' . $tId . '%')
                        ->orWhere('service_details', 'like', '%"user_id": ' . $tId . '%');
                }

                if (! empty($teamIds)) {
                    $q->orWhere(function ($teamQuery) use ($teamIds) {
                        $teamQuery->whereNull('lead_technician_id')
                            ->whereNull('assistant_technician_id')
                            ->whereNull('assigned_tech_id')
                            ->whereIn('assigned_team_id', $teamIds);
                    });
                }
            })
            ->orderBy('scheduled_date')
            ->orderBy('booking_id')
            ->get();

        foreach ($candidates as $candidate) {
            $eval = self::evaluateBookingAutoStart($candidate);
            $details = ! empty($candidate->service_details)
                ? (is_string($candidate->service_details) ? (json_decode($candidate->service_details, true) ?: []) : (array) $candidate->service_details)
                : [];

            if ($eval['can_auto_start']) {
                if (empty($details['job_started_by_tech'])) {
                    $details['job_started_by_tech'] = true;
                    $details['job_started_at'] = $details['job_started_at'] ?? now()->toISOString();

                    DB::table('bookings')
                        ->where('booking_id', $candidate->booking_id)
                        ->update([
                            'service_details' => json_encode($details),
                            'updated_at' => now(),
                        ]);
                }

                $leadTechId = (int) ($candidate->lead_technician_id ?: ($candidate->assigned_tech_id ?: $techIds[0]));
                $existingReport = DB::table('service_reports')->where('booking_id', $candidate->booking_id)->first();
                if (! $existingReport) {
                    DB::table('service_reports')->insert([
                        'booking_id' => $candidate->booking_id,
                        'technician_id' => $leadTechId,
                        'job_started_at' => now(),
                        'status' => 'In-Progress',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } elseif (! empty($details['job_started_by_tech'])) {
                unset($details['job_started_by_tech'], $details['job_started_at']);
                DB::table('bookings')
                    ->where('booking_id', $candidate->booking_id)
                    ->update([
                        'service_details' => json_encode($details),
                        'updated_at' => now(),
                    ]);
            }
        }
    }
}
