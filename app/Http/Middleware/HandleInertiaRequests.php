<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\NotificationController;
use App\View\Composers\MenuComposer;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),

            'name' => config('app.name'),

            'auth' => [
                'user' => $user,
                'branch' => fn () => $user?->branch?->only(['id', 'name', 'code']),
                'allBranches' => fn () => (bool) $user?->canAccessAllBranches(),
                'roles' => fn () => $user?->getRoleNames() ?? [],
            ],

            'profile' => fn () => $user?->profile,

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',

            'menus' => fn () => app(MenuComposer::class)->getMenus(),

            'notifications' => fn () => $user ? NotificationController::summary($user) : null,
        ];
    }
}
