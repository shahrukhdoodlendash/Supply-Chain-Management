<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Currency;
use App\Models\Item;
use App\Models\ItemParTarget;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_items' => Item::query()->count(),
            'active_warehouses' => Warehouse::query()->active()->count(),
            'total_currencies' => Currency::query()->count(),
            'total_units' => Unit::query()->count(),
            'total_users' => User::query()->count(),
            'active_par_configs' => ItemParTarget::query()->active()->count(),
        ];

        $recentActivities = ActivityLog::query()
            ->with('user')
            ->latest()
            ->limit(10)
            ->get();

        return view('dashboard.index', compact('stats', 'recentActivities'));
    }
}
