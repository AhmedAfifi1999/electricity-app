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
use Illuminate\Validation\ValidationException;

class BillingPeriodController extends Controller
{
    public function __construct(protected ConsumptionCalculatorService $calculator)
    {
    }

    /**
     * المكان الرئيسي لإنشاء فاتورة جديدة:
     * تحديد قراءة الساعة الرئيسية (قبل/بعد) والمبلغ (سعر الكيلوواط)
     */
    public function create()
    {
        // آخر فاتورة سابقة، لتسهيل تعبئة "القراءة السابقة" تلقائياً بآخر "قراءة حالية"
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

        $period = BillingPeriod::create($data + ['status' => 'draft']);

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

        // خريطة قراءات المشتركين الحالية بهذه الفترة (لتعبئة الفورم لو موجودة مسبقاً)
        $readingsBySubscriber = $period->subscriberReadings->keyBy('subscriber_id');

        // عمليات الغاطس غير المرتبطة بأي فترة بعد (لعرضها كخيار للربط بهذه الفاتورة)
        $unlinkedGhattas = GhattasOperation::whereNull('billing_period_id')
            ->whereBetween('operation_at', [$period->period_start, $period->period_end])
            ->orderBy('operation_at')
            ->get();

        $preview = $this->calculator->preview($period);

        return view('billing-periods.show', compact(
            'period', 'subscribers', 'readingsBySubscriber', 'unlinkedGhattas', 'preview'
        ));
    }

    /**
     * مكان إضافة قراءات الساعات المنزلية (قبل/بعد) لكل مشترك ضمن هذه الفاتورة
     */
    public function storeHomeReading(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'subscriber_id' => 'required|exists:subscribers,id',
            'previous_reading' => 'required|numeric|min:0',
            'current_reading' => 'required|numeric|gte:previous_reading',
        ]);

        SubscriberMeterReading::updateOrCreate(
            ['billing_period_id' => $period->id, 'subscriber_id' => $data['subscriber_id']],
            ['previous_reading' => $data['previous_reading'], 'current_reading' => $data['current_reading']]
        );

        return redirect()->route('billing-periods.show', $period)->with('success', 'تم حفظ قراءة الساعة المنزلية.');
    }

    /** ربط عملية غاطس موجودة (بلا فاتورة) بهذه الفاتورة */
    public function linkGhattas(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'ghattas_operation_id' => 'required|exists:ghattas_operations,id',
        ]);

        GhattasOperation::where('id', $data['ghattas_operation_id'])->update(['billing_period_id' => $period->id]);

        return redirect()->route('billing-periods.show', $period)->with('success', 'تم ربط عملية الغاطس بالفاتورة.');
    }

    /** تحديث كيفية توزيع الفاقد (بالكيلوواط) ونمط التوزيع بين المشتركين */
    public function updateSettings(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'loss_to_home_kwh' => 'nullable|numeric|min:0',
            'loss_to_ghattas_kwh' => 'nullable|numeric|min:0',
            'distribution_mode' => 'required|in:auto,manual',
        ]);

        $period->update($data);

        return redirect()->route('billing-periods.show', $period)->with('success', 'تم تحديث إعدادات توزيع الفاقد.');
    }

    /** زر "احسب الفاتورة" */
    public function runCalculate(BillingPeriod $period)
    {
        try {

            $this->calculator->calculate($period);

    } catch (\Throwable $e) {

        dd([
            'ERROR' => true,
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ]);
    }
        return redirect()->route('billing-periods.show', $period)->with('success', 'تم حساب الفاتورة بنجاح.');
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

        SubscriberPayment::create($data + ['billing_period_id' => $period->id]);
        $this->calculator->recalculateSubscriberBalances($data['subscriber_id']);

        return redirect()->route('billing-periods.show', $period)->with('success', 'تم تسجيل الدفعة وتحديث الرصيد.');
    }
}
