<?php

namespace App\Http\Controllers\AdminAssistant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAssistantBookingController extends AdminAssistantBaseController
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
            'data' => $this->mapBookings($query->get()),
            'technicians' => $this->techniciansCollection(),
            'admin_assistants' => $this->adminAssistantsCollection(),
            'teams' => $this->teamsCollection(),
            'unit_orders' => $this->unitOrdersCollection(),
            'schedule_config' => \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig(),
        ]);
    }

    public function confirmUnitOrder(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleConfirmUnitOrderAction($request, $orderId));
    }

    public function scheduleUnitOrderInstallation(Request $request, int $orderId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleScheduleUnitOrderInstallationAction($request, $orderId));
    }

    public function approveBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleManageBookingAction($request, $bookingId));
    }

    public function rescheduleBooking(Request $request, int $bookingId): JsonResponse
    {
        $this->authorizeRole($request);

        return response()->json($this->handleRescheduleBookingAction($request, $bookingId));
    }
}
