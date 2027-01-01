<?php

namespace App\Http\Middleware;

use App\Support\CurrencyCatalog;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'currencies' => fn () => CurrencyCatalog::all(),
            'householdPermissions' => function () use ($request) {
                if (! $request->user()) {
                    return [];
                }
                $household = CurrentHousehold::get($request);
                $modules = HouseholdPermissions::modulesForMember($household, $request->user());

                return array_values(array_filter(HouseholdPermissions::forMember($household, $request->user()), fn ($action) => in_array(HouseholdPermissions::ACTION_MODULES[$action] ?? '', $modules, true)));
            },
            'householdModules' => fn () => $request->user() ? HouseholdPermissions::modulesForMember(CurrentHousehold::get($request), $request->user()) : [],
            'householdAllowedItemIds' => fn () => $request->user() ? HouseholdPermissions::allowedItems(CurrentHousehold::get($request), $request->user()) : [],
            'householdChoices' => fn () => $request->user()?->households()->orderBy('name')->get(['households.id', 'households.name']) ?? [],
            'activeHouseholdId' => fn () => $request->user() ? CurrentHousehold::get($request)?->id : null,
            'hasHousehold' => fn () => $request->user()?->households()->exists() ?? false,
            'isHouseholdOwner' => function () use ($request) {
                if (! $request->user()) {
                    return false;
                }
                $household = CurrentHousehold::get($request);

                return $household?->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists() ?? false;
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
