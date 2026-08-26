<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\GhattasOperation;
use App\Models\Subscriber;
use App\Models\SubscriberMeterReading;
use App\Models\SubscriberPayment;
use App\Services\ConsumptionCalculatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BillingPeriodController extends Controller
{
    public function __construct(protected ConsumptionCalculatorService $calculator)
    {
    }

    /**
     * تُلف كل عملية كتابة (Create/Update) بمعالجة أخطاء موحّدة:
     * - أي استثناء (مهما كان نوعه: قاعدة بيانات، تحقق، جلسة...) يُسجَّل دايماً بملف
     *   storage/logs/laravel.log بالتفصيل، حتى لو صار بصمت لأي سبب فني.
     * - ويظهر كإشعار أحمر واضح أعلى الصفحة (بدل ما يفشل الفورم بصمت من غير أي أثر).
     */
    protected function safely(callable $action, string $successMessage, ?BillingPeriod $redirectPeriod = null, string $context = '')
    {
        try {
            $action();
        } catch (\Throwable $e) {
            Log::error("فشل [{$context}]: " . $e->getMessage(), ['exception' => $e]);

            $redirect = $redirectPeriod
                ? redirect()->route('billing-periods.show', $redirectPeriod)
                : redirect()->back();

            return $redirect->with('error', 'تعذّرت العملية: ' . $e->getMessage())->withInput();
        }

        $redirect = $redirectPeriod
            ? redirect()->route('billing-periods.show', $redirectPeriod)
            : redirect()->back();

        return $redirect->with('success', $successMessage);
    }

    /**
     * المكان الرئيسي لإنشاء فاتورة جديدة:
     * تحديد قراءة الساعة الرئيسية (قبل/بعد) والمبلغ (سعر الكيلوواط)
     */
    public function create()
    {
        $lastPeriod = BillingPeriod::orderByDesc('period_end')->first();

        return view('billing-periods.create', compact('lastPeriod'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'main_previous_reading' => 'required|numeric|min:0',
            'main_current_reading' => 'required|numeric|gte:main_previous_reading',
            'price_per_kwh' => 'required|numeric|min:0',
        ]);

        try {
            $period = BillingPeriod::create($data + ['status' => 'draft']);
        } catch (\Throwable $e) {
            Log::error('فشل إنشاء فاتورة جديدة: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'تعذّر إنشاء الفاتورة: ' . $e->getMessage())->withInput();
        }

        return redirect()->route('billing-periods.show', $period)
            ->with('success', 'تم إنشاء الفاتورة. الآن أدخل قراءات الساعات المنزلية واربط عمليات الغاطس، ثم احسب الفاتورة.');
    }

    /**
     * صفحة الفاتورة: إدخال قراءات المشتركين المنزلية، ربط عمليات الغاطس،
     * تحديد توزيع الفاقد، تنفيذ الحساب، وعرض النتيجة + تسجيل الدفعات
     */
    public function show(BillingPeriod $period)
    {
        $period->load(['subscriberReadings.subscriber', 'ghattasOperations.recordedBy', 'summaries.subscriber']);

        $subscribers = Subscriber::where('is_active', true)->orderBy('name')->get();

        $readingsBySubscriber = $period->subscriberReadings->keyBy('subscriber_id');

        $unlinkedGhattas = GhattasOperation::whereNull('billing_period_id')
            ->whereBetween('operation_at', [$period->period_start, $period->period_end])
            ->orderBy('operation_at')
            ->get();

        $preview = $this->calculator->preview($period);

        return view('billing-periods.show', compact(
            'period', 'subscribers', 'readingsBySubscriber', 'unlinkedGhattas', 'preview'
        ));
    }

    /** مكان إضافة قراءات الساعات المنزلية (قبل/بعد) لكل مشترك ضمن هذه الفاتورة */
    public function storeHomeReading(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'subscriber_id' => 'required|exists:subscribers,id',
            'previous_reading' => 'required|numeric|min:0',
            'current_reading' => 'required|numeric|gte:previous_reading',
        ]);

        return $this->safely(function () use ($period, $data) {
            SubscriberMeterReading::updateOrCreate(
                ['billing_period_id' => $period->id, 'subscriber_id' => $data['subscriber_id']],
                ['previous_reading' => $data['previous_reading'], 'current_reading' => $data['current_reading']]
            );
        }, 'تم حفظ قراءة الساعة المنزلية.', $period, 'حفظ قراءة منزلية');
    }

    /** ربط عملية غاطس موجودة (بلا فاتورة) بهذه الفاتورة */
    public function linkGhattas(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'ghattas_operation_id' => 'required|exists:ghattas_operations,id',
        ]);

        return $this->safely(function () use ($period, $data) {
            GhattasOperation::where('id', $data['ghattas_operation_id'])->update(['billing_period_id' => $period->id]);
        }, 'تم ربط عملية الغاطس بالفاتورة.', $period, 'ربط عملية غاطس');
    }

    /** تحديث كيفية توزيع الفاقد (بالكيلوواط) ونمط التوزيع بين المشتركين */
    public function updateSettings(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'loss_to_home_kwh' => 'nullable|numeric|min:0',
            'loss_to_ghattas_kwh' => 'nullable|numeric|min:0',
            'distribution_mode' => 'required|in:auto,manual',
        ]);

        // تحويل صريح: حقل فاضي بالفورم يجب يتحول لـ null حقيقي (مش نص فاضي "")،
        // وإلا بينكسر شرط "الافتراضي = كل الفاقد عالغاطس" بخدمة الحساب.
        $data['loss_to_home_kwh'] = $data['loss_to_home_kwh'] === '' ? null : $data['loss_to_home_kwh'];
        $data['loss_to_ghattas_kwh'] = $data['loss_to_ghattas_kwh'] === '' ? null : $data['loss_to_ghattas_kwh'];

        return $this->safely(function () use ($period, $data) {
            $period->update($data);
        }, 'تم تحديث إعدادات توزيع الفاقد.', $period, 'تحديث إعدادات التوزيع');
    }

    /** زر "احسب الفاتورة" */
    public function runCalculate(BillingPeriod $period)
    {
        return $this->safely(function () use ($period) {
            $this->calculator->calculate($period);
        }, 'تم حساب الفاتورة بنجاح.', $period, 'حساب الفاتورة #' . $period->id);
    }

    /** تسجيل دفعة مشترك عن هذه الفاتورة */
    public function recordPayment(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'subscriber_id' => 'required|exists:subscribers,id',
            'amount' => 'required|numeric|min:0',
            'paid_at' => 'required|date',
            'note' => 'nullable|string|max:500',
        ]);

        return $this->safely(function () use ($period, $data) {
            SubscriberPayment::create($data + ['billing_period_id' => $period->id]);
            $this->calculator->recalculateSubscriberBalances($data['subscriber_id']);
        }, 'تم تسجيل الدفعة وتحديث الرصيد.', $period, 'تسجيل دفعة');
    }

    /**
     * نسخة نظيفة (قيم فقط، بدون تفاصيل فرعية) قابلة للتحويل لصورة وتوزيعها على المشتركين
     */
    public function share(BillingPeriod $period)
    {
        $period->load('summaries.subscriber');

        return view('billing-periods.share', compact('period'));
    }

    /**
     * حذف الفاتورة بالكامل + كل ما هو مرتبط بها مباشرة:
     * - قراءات الساعات المنزلية لهذه الفترة
     * - نتائج الحساب (period_subscriber_summaries)
     * - نسب التوزيع اليدوية (لو موجودة)
     * - الدفعات المسجَّلة على هذه الفاتورة تحديداً
     * - عمليات الغاطس المرتبطة بهذه الفاتورة تحديداً (تُحذف فعلياً بناءً على طلب صريح)
     *
     * ⚠️ تنبيه: حذف عمليات الغاطس ممكن يكسر تسلسل قراءات ساعة الغاطس (اللي بالأصل
     * مصمَّمة كساعة واحدة متصلة عبر الزمن) لو فيه عمليات بفواتير تانية مبنية على
     * "بعد" إحدى العمليات المحذوفة هون كنقطة بداية لها. هذا قرار صريح من المستخدم.
     */
    public function destroy(BillingPeriod $period)
    {
        $periodLabel = $period->period_start . ' → ' . $period->period_end;

        try {
            DB::transaction(function () use ($period) {
                $period->subscriberReadings()->delete();
                $period->summaries()->delete();
                $period->distributionRatios()->delete();
                SubscriberPayment::where('billing_period_id', $period->id)->delete();

                // حذف فعلي لعمليات الغاطس المرتبطة بهذه الفاتورة (وليس فك ربط فقط)
                $period->ghattasOperations()->delete();

                $period->delete();
            });
        } catch (\Throwable $e) {
            Log::error('فشل حذف الفاتورة #' . $period->id . ': ' . $e->getMessage(), ['exception' => $e]);

            return redirect()->route('billing-periods.show', $period)
                ->with('error', 'تعذّر حذف الفاتورة: ' . $e->getMessage());
        }

        return redirect()->route('dashboard')
            ->with('success', "تم حذف الفاتورة ({$periodLabel}) وكل بياناتها المرتبطة بما فيها عمليات الغاطس بنجاح.");
    }
}
