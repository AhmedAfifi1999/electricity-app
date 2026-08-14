<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;

class DashboardController extends Controller
{
    /**
     * الصفحة الرئيسية: قائمة كل الفواتير (الفترات) مع حالتها
     */
    public function index()
    {
        $periods = BillingPeriod::withCount(['subscriberReadings', 'ghattasOperations'])
            ->orderByDesc('period_end')
            ->get()
            ->map(function ($period) {
                $period->main_consumption = (float) $period->main_current_reading - (float) $period->main_previous_reading;
                return $period;
            });

        return view('dashboard', compact('periods'));
    }
}
