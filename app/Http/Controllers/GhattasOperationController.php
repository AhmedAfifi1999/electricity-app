<?php

namespace App\Http\Controllers;

use App\Models\GhattasOperation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GhattasOperationController extends Controller
{
    /**
     * تسجيل عملية تعبئة غاطس جديدة.
     * لا يشترط تحديد billing_period_id فوراً - ممكن تسجّل العملية بمجرد ما تصير،
     * وتربطها بالفاتورة لاحقاً عند إغلاق الفترة (أو مررها مباشرة لو كانت الفترة معروفة).
     *
     * مثال Body:
     * {
     *   "operation_at": "2026-08-01 10:00:00",
     *   "previous_reading": 0.8,
     *   "current_reading": 1.5,
     *   "billing_period_id": 3
     * }
     * POST /ghattas-operations
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'billing_period_id' => 'nullable|exists:billing_periods,id',
            'operation_at' => 'required|date',
            'previous_reading' => 'required|numeric|min:0',
            'current_reading' => 'required|numeric|gte:previous_reading',
            'image_before_path' => 'nullable|string',
            'image_after_path' => 'nullable|string',
            'recorded_by_subscriber_id' => 'required|exists:subscribers,id',
        ], [
            'recorded_by_subscriber_id.required' => 'قراءة الغاطس يجب ربطها بمشترك محدد (recorded_by_subscriber_id إجباري).',
        ]);

        try {
            $operation = GhattasOperation::create($data);
        } catch (ValidationException $e) {
            // التحقق من تسلسل القراءات يصير داخل الموديل (assertContinuity)
            return response()->json(['errors' => $e->errors()], 422);
        }

        return response()->json($operation, 201);
    }

    /**
     * عرض كل عمليات الغاطس مرتبة زمنياً (مفيد لمراجعة التسلسل يدوياً)
     * GET /ghattas-operations
     */
    public function index()
    {
        return response()->json(
            GhattasOperation::orderBy('operation_at')->get()
        );
    }
}
