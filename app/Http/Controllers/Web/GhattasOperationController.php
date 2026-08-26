<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\GhattasOperation;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class GhattasOperationController extends Controller
{
    /** مكان إضافة قراءات الغاطس + عرض تسلسلها الزمني الكامل */
    public function index()
    {
        $operations = GhattasOperation::with('billingPeriod', 'recordedBy')
            ->orderByDesc('operation_at')
            ->get();

        // آخر قراءة مسجّلة (لتسهيل تعبئة "قبل" بالفورم تلقائياً) - بالاعتماد على أعلى
        // قيمة قراءة مسجّلة، مش على التاريخ (تجنّباً لأي خطأ كتابة بالتاريخ)
        $lastReading = GhattasOperation::max('current_reading');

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
            'recorded_by_subscriber_id' => 'required|exists:subscribers,id',
        ], [
            'recorded_by_subscriber_id.required' => 'لازم تحدد مين عبّى — قراءة الغاطس ما بتنحفظ بدون ربطها بمشترك.',
        ]);

        try {
            GhattasOperation::create($data);
        } catch (ValidationException $e) {
            // خطأ تسلسل القراءات (مثلاً "قبل" ما بتطابق "بعد" آخر عملية) - رسالة واضحة ومحدَّدة
            return back()->withErrors($e->errors())->withInput();
        } catch (\Throwable $e) {
            // أي خطأ تاني غير متوقع (قاعدة بيانات، جلسة، إلخ) - يتسجّل باللوق دايماً
            // ويظهر كإشعار واضح أعلى الصفحة بدل ما يفشل بصمت
            Log::error('فشل تسجيل عملية غاطس: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'تعذّر حفظ العملية: ' . $e->getMessage())->withInput();
        }

        return redirect()->back()->with('success', 'تمت إضافة عملية تعبئة الغاطس بنجاح.');
    }

    /**
     * الطريقة الثانية: صفحة اللصق الجماعي (نسخ/لصق من جدول Excel أو Google Sheets)
     */
    public function bulkForm()
    {
        $periods = BillingPeriod::orderByDesc('period_end')->get();
        $subscribers = Subscriber::orderBy('name')->get(['id', 'name']);
        // أعلى قراءة "بعد" مسجّلة إطلاقاً (مش أحدث عملية بالتاريخ) - هاي نقطة الانطلاق الحقيقية
        $lastReading = GhattasOperation::max('current_reading');

        return view('ghattas.bulk', compact('periods', 'subscribers', 'lastReading'));
    }

    /**
     * حفظ كل الصفوف المُعايَنة دفعة وحدة.
     * كل صف لازم يوصل جاهز من الواجهة (بعد المطابقة والمعاينة بالمتصفح):
     * rows: [{ operation_at, previous_reading, current_reading, recorded_by_subscriber_id }, ...]
     *
     * الصفوف تُرتَّب زمنياً وتُحفظ بترتيب متسلسل داخل معاملة واحدة (DB::transaction) —
     * لو أي صف فشل (مثلاً تسلسل قراءات غلط)، كل الدفعة كاملة تتراجع، ولا شي ينحفظ جزئياً.
     */
    public function bulkStore(Request $request)
    {
        $data = $request->validate([
            'billing_period_id' => 'nullable|exists:billing_periods,id',
            'rows' => 'required|array|min:1',
            'rows.*.operation_at' => 'required|date',
            'rows.*.previous_reading' => 'required|numeric|min:0',
            'rows.*.current_reading' => 'required|numeric|gte:rows.*.previous_reading',
            'rows.*.recorded_by_subscriber_id' => 'required|exists:subscribers,id',
        ], [
            'rows.*.recorded_by_subscriber_id.required' => 'كل صف لازم يكون له مشترك محدَّد.',
        ]);

        // ترتيب الصفوف حسب قيمة القراءة (previous_reading) تصاعدياً قبل الحفظ - مش حسب
        // التاريخ - حتى تُبنى السلسلة بالترتيب الصحيح بغض النظر عن أي خطأ بالتواريخ المُدخلة
        $rows = collect($data['rows'])->sortBy('previous_reading')->values();

        $created = 0;

        try {
            DB::transaction(function () use ($rows, $data, &$created) {
                foreach ($rows as $row) {
                    GhattasOperation::create([
                        'billing_period_id' => $data['billing_period_id'] ?? null,
                        'operation_at' => $row['operation_at'],
                        'previous_reading' => $row['previous_reading'],
                        'current_reading' => $row['current_reading'],
                        'recorded_by_subscriber_id' => $row['recorded_by_subscriber_id'],
                    ]);
                    $created++;
                }
            });
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->with(
                'error',
                "توقف الحفظ عند الصف رقم " . ($created + 1) . " من أصل {$rows->count()} — لم يُحفظ أي صف (تراجعت الدفعة كاملة)."
            )->withInput();
        } catch (\Throwable $e) {
            Log::error('فشل الاستيراد الجماعي لقراءات الغاطس: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'تعذّر الحفظ: ' . $e->getMessage())->withInput();
        }

        return redirect()->route('ghattas.index')->with('success', "تم حفظ {$created} عملية غاطس بنجاح دفعة وحدة.");
    }
}
