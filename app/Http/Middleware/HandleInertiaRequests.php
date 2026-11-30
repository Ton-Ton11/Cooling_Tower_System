<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true)) {
            Inertia::encryptHistory();
        }

        $user = $request->user();

        if ($user) {
            $user->loadMissing('role');
        }

        return [
            ...parent::share($request),
            'csrf_token' => csrf_token(),
            'auth' => [
                'user' => $user,
                'role_id' => $user?->role_id ?? null,
                'role_name' => $user?->role?->role_name ?? null,
                'isSuperAdmin' => $user?->isSuperAdmin() ?? false,
                'isManager' => $user?->isManager() ?? false,
                'isAdminAssistant' => $user?->isAdminAssistant() ?? false,
                'isToolsMan' => $user?->isToolsMan() ?? false,
                'isTechnician' => $user?->isTechnician() ?? false,
                'isHeadTechnician' => $user?->isHeadTechnician() ?? false,
                'isCustomer' => $user?->isCustomer() ?? false,
            ],
        ];
    }
}
