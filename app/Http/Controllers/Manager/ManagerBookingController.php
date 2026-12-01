<?php

namespace App\Http\Controllers\Manager;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManagerBookingController extends ManagerBaseController
{
    public function bookingsIndex(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        \App\Http\Controllers\Customer\CustomerBookingController::autoExpireIncompletePayments();

        $query = $this->bookingsBaseQuery()->orderByDesc('bookings.created_at');

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('bookings.booking_status', $status);
        }

        return response()->json([
            'data'             => $this->mapBookings($query->get()),
            'technicians'      => $this->techniciansCollection(),
            'admin_assistants' => $this->adminAssistantsCollection(),
            'teams'            => $this->teamsCollection(),
            'unit_orders'      => $this->unitOrdersCollection(),
            'schedule_config'  => \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig(),
        ]);
    }

    public function scheduleUnitOrderInstallation(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleScheduleUnitOrderInstallationAction($request, $orderId));
    }

    public function rescheduleBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleRescheduleBookingAction($request, $bookingId));
    }

    public function confirmUnitOrder(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleConfirmUnitOrderAction($request, $orderId));
    }

    public function approveBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleManageBookingAction($request, $bookingId));
    }

    public function completeBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleCompleteBookingAction($request, $bookingId));
    }

    public function invalidateTurnover(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleInvalidateTurnoverAction($request, $bookingId));
    }

    public function reviewFailedBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleReviewFailedBookingAction($request, $bookingId));
    }

    public function reportBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);
        abort_if((int) ($request->user()?->role_id ?? 0) === 1, 403, 'Super Admin cannot submit reports on completed bookings.');

        return response()->json($this->handleReportBookingAction($request, $bookingId));
    }
}
