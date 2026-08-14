<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\GhattasOperation;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GhattasOperationController extends Controller
{
    /** مكان إضافة قراءات الغاطس + عرض تسلسلها الزمني الكامل */
    public function index()
    {
        $operations = GhattasOperation::with('billingPeriod', 'recordedBy')
            ->orderByDesc('operation_at')
            ->get();

        // آخر قراءة مسجّلة (لتسهيل تعبئة "قبل" بالفورم تلقائياً)
        $lastReading = GhattasOperation::orderByDesc('operation_at')->first()?->current_reading;

        $periods = BillingPeriod::orderByDesc('period_end')->get();
        $subscribers = Subscriber::orderBy('name')->get();

        return view('ghattas.index', compact('operations', 'lastReading', 'periods', 'subscribers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'billing_period_id' => 'nullable|exists:billing_periods,id',
            'operation_at' => 'required|date',
            'previous_reading' => 'required|numeric|min:0',
            'current_reading' => 'required|numeric|gte:previous_reading',
            'recorded_by_subscriber_id' => 'nullable|exists:subscribers,id',
        ]);

        try {
            GhattasOperation::create($data);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->back()->with('success', 'تمت إضافة عملية تعبئة الغاطس بنجاح.');
    }
}
