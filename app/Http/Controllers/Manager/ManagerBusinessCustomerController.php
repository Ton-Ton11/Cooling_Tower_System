<?php

namespace App\Http\Controllers\Manager;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManagerBusinessCustomerController extends ManagerBaseController
{
    /**
     * List Business / Corporate customers for Manager verification.
     */
    public function businessCustomersIndex(Request $request): JsonResponse
    {
        $this->authorizeRole($request);

        return $this->handleBusinessCustomersIndex($request);
    }

    /**
     * Approve (Valid) or reject (Invalid with reason & invalid fields) a Business Customer.
     */
    public function verifyBusinessCustomer(Request $request, int $userId): JsonResponse
    {
        $this->authorizeRole($request);

        return $this->handleVerifyBusinessCustomer($request, $userId);
    }
}
