<?php

namespace App\Http\Controllers;

use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SystemHouseholdController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->is_system_admin, 403);

        $households = Household::query()->select('households.id', 'households.name')
            ->addSelect(['owner' => DB::table('users')
                ->join('household_user', 'household_user.user_id', '=', 'users.id')
                ->whereColumn('household_user.household_id', 'households.id')
                ->where('household_user.role', 'owner')
                ->select('users.name')->limit(1)])
            ->orderBy('households.name')->orderBy('households.id')->paginate(20);

        return Inertia::render('admin/Households', ['households' => $households]);
    }
}
