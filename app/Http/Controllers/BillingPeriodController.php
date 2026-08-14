<?php

namespace App\Http\Controllers;

use App\Models\BillingPeriod;
use App\Models\PeriodSubscriberDistributionRatio;
use App\Models\Subscriber;
use App\Models\SubscriberPayment;
use App\Services\ConsumptionCalculatorService;
use Illuminate\Http\Request;

class BillingPeriodController extends Controller
{
    public function __construct(protected ConsumptionCalculatorService $calculator)
    {
    }

    /**
     * تشغيل الحساب لفترة معينة وعرض النتيجة
     * GET /billing-periods/{period}/calculate
     */
    public function calculate(BillingPeriod $period)
    {
        $summaries = $this->calculator->calculate($period);

        return response()->json([
            'period' => $period,
            'preview' => $this->calculator->preview($period),
            'subscribers' => $summaries->load('subscriber'),
        ]);
    }

    /**
     * معاينة الحساب بدون حفظ (لمراجعة الفاقد قبل اعتماد النسبة)
     * GET /billing-periods/{period}/preview
     */
    public function preview(BillingPeriod $period)
    {
        return response()->json($this->calculator->preview($period));
    }

    /**
     * تحديد كيفية توزيع الفاقد (بالكيلوواط مباشرة) بين المنزلي والغاطس لهذه الفترة
     * مثال: فاقد 3 ك.و بالكامل عالغاطس → {"loss_to_home_kwh": 0, "loss_to_ghattas_kwh": 3}
     * مثال: فاقد 3 ك.و مقسوم           → {"loss_to_home_kwh": 1, "loss_to_ghattas_kwh": 2}
     * PATCH /billing-periods/{period}/loss-split
     */
    public function updateLossSplit(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'loss_to_home_kwh' => 'required|numeric|min:0',
            'loss_to_ghattas_kwh' => 'required|numeric|min:0',
        ]);

        // تحقق أن المجموع يطابق الفاقد الفعلي الحالي المحسوب من القراءات
        $preview = $this->calculator->preview($period);
        $sum = round($data['loss_to_home_kwh'] + $data['loss_to_ghattas_kwh'], 3);

        abort_if(
            abs($sum - $preview['loss']) > 0.01,
            422,
            "مجموع القيمتين ({$sum}) لا يطابق الفاقد الفعلي المحسوب من القراءات ({$preview['loss']} ك.و)"
        );

        $period->update($data);

        return response()->json($period);
    }

    /**
     * تحديد نمط التوزيع (تلقائي / يدوي) لفترة معينة
     * PATCH /billing-periods/{period}/distribution-mode   { "distribution_mode": "manual" }
     */
    public function updateDistributionMode(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'distribution_mode' => 'required|in:auto,manual',
        ]);

        $period->update($data);

        return response()->json($period);
    }

    /**
     * حفظ/تحديث النسب اليدوية لكل مشترك (تُستخدم فقط لما distribution_mode = manual)
     * مثال Body:
     * {
     *   "ratios": [
     *     {"subscriber_id": 1, "ratio_percent": 70},
     *     {"subscriber_id": 2, "ratio_percent": 30}
     *   ]
     * }
     * PUT /billing-periods/{period}/distribution-ratios
     */
    public function setDistributionRatios(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'ratios' => 'required|array|min:1',
            'ratios.*.subscriber_id' => 'required|exists:subscribers,id',
            'ratios.*.ratio_percent' => 'required|numeric|min:0|max:100',
        ]);

        $sum = round(collect($data['ratios'])->sum('ratio_percent'), 2);
        abort_if($sum != 100, 422, "مجموع النسب يجب أن يساوي 100% (المجموع المُدخل: {$sum}%)");

        foreach ($data['ratios'] as $row) {
            PeriodSubscriberDistributionRatio::updateOrCreate(
                ['billing_period_id' => $period->id, 'subscriber_id' => $row['subscriber_id']],
                ['ratio_percent' => $row['ratio_percent']]
            );
        }

        return response()->json($period->distributionRatios()->with('subscriber')->get());
    }

    /**
     * تحديد سعر الكيلوواط الخاص بهذه الفاتورة تحديداً (يُدخَل يدوياً كل مرة)
     * PATCH /billing-periods/{period}/price   { "price_per_kwh": 0.55 }
     */
    public function updatePrice(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'price_per_kwh' => 'required|numeric|min:0',
        ]);

        $period->update($data);

        return response()->json($period);
    }

    /**
     * تسجيل دفعة لمشترك عن فاتورة معينة، ثم إعادة حساب رصيده ورصيد كل الفواتير اللاحقة له
     * مثال Body: { "subscriber_id": 1, "amount": 145, "paid_at": "2026-08-08", "note": "دفعة نقدية" }
     * POST /billing-periods/{period}/payments
     */
    public function recordPayment(Request $request, BillingPeriod $period)
    {
        $data = $request->validate([
            'subscriber_id' => 'required|exists:subscribers,id',
            'amount' => 'required|numeric|min:0',
            'paid_at' => 'required|date',
            'note' => 'nullable|string',
        ]);

        $payment = SubscriberPayment::create([
            'billing_period_id' => $period->id,
            ...$data,
        ]);

        // إعادة حساب الرصيد لهذه الفاتورة وكل الفواتير اللاحقة لنفس المشترك
        $this->calculator->recalculateSubscriberBalances($data['subscriber_id']);

        return response()->json([
            'payment' => $payment,
            'summary' => $period->summaries()->where('subscriber_id', $data['subscriber_id'])->first(),
        ]);
    }

    /**
     * كشف حساب كامل لمشترك: كل فواتيره ودفعاته ورصيده الحالي
     * GET /subscribers/{subscriber}/statement
     */
    public function subscriberStatement(Subscriber $subscriber)
    {
        $summaries = $subscriber->summaries()
            ->with('billingPeriod')
            ->join('billing_periods', 'billing_periods.id', '=', 'period_subscriber_summaries.billing_period_id')
            ->orderBy('billing_periods.period_end')
            ->select('period_subscriber_summaries.*')
            ->get();

        $currentBalance = $summaries->last()->balance_after ?? 0;

        return response()->json([
            'subscriber' => $subscriber,
            'current_balance' => $currentBalance,
            // موجب = له رصيد | سالب = عليه مبلغ متبقي
            'status' => $currentBalance > 0 ? 'له رصيد' : ($currentBalance < 0 ? 'عليه مبلغ' : 'لا شيء عليه ولا له'),
            'invoices' => $summaries,
        ]);
    }
}
