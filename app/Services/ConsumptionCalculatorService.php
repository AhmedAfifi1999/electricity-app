<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\PeriodSubscriberSummary;
use App\Models\PriceHistory;
use App\Models\SubscriberPayment;
use Illuminate\Support\Collection;

class ConsumptionCalculatorService
{
    /**
     * تنفيذ الحساب الكامل لفترة معينة وحفظ النتائج.
     *
     * خطوات المعادلة:
     * 1) استهلاك الساعة الرئيسية = القراءة الحالية - القراءة السابقة
     * 2) مجموع استهلاك الساعات المنزلية لكل المشتركين
     * 3) مجموع استهلاك الغاطس (كل عمليات التعبئة ضمن الفترة)
     * 4) الفاقد = الرئيسية - (مجموع المنزلي + مجموع الغاطس)
     * 5) توزيع الفاقد بين "المنزلي" و"الغاطس" يتم بالكيلوواط مباشرة (مش نسبة%)
     *    عبر حقلي loss_to_home_kwh و loss_to_ghattas_kwh على الفترة نفسها، مثال:
     *      - فاقد 3 ك.و بالكامل عالغاطس  → loss_to_home_kwh=0, loss_to_ghattas_kwh=3
     *      - فاقد 3 ك.و مقسوم             → loss_to_home_kwh=1, loss_to_ghattas_kwh=2
     *      - لو الحقلان فاضيين (null)     → الافتراضي: كل الفاقد يروح على الغاطس بالكامل
     *    ويجب أن يكون مجموعهما = الفاقد المحسوب (وإلا الحساب يتوقف ويطلب المراجعة)
     * 6) كل مشترك يتحمّل:
     *      - استهلاكه المنزلي الفعلي
     *      - + نصيبه من فاقد المنزلي (نسبةً لاستهلاكه المنزلي، أو نسبة يدوية بنمط manual)
     *      - + استهلاك الغاطس **الخاص به هو تحديداً** (مجموع عملياته المنسوبة له عبر
     *        recorded_by_subscriber_id — مثال: أبو أحمد عبّى مرتين بـ1 ك.و لكل مرة
     *        خلال الفترة = 2 ك.و منسوبة له هو بس، مش موزّعة على باقي المشتركين)
     *      - + نصيبه من فاقد الغاطس، لكن هذا النصيب يُحسب **نسبةً لاستهلاكه هو من
     *        الغاطس تحديداً** (مو نسبة استهلاكه المنزلي) — يعني اللي عبّى أكتر من
     *        الغاطس بيتحمّل جزء أكبر من فاقد الغاطس، بغض النظر عن استهلاكه المنزلي
     *      - + نصيبه من عمليات الغاطس غير المنسوبة لأي مشترك (لو فيه)، بنفس منطق
     *        نسبة استهلاك الغاطس (أو نسبة الاستهلاك المنزلي كخيار احتياطي لو محدش
     *        منسوب له أي عملية أصلاً بهذه الفترة)
     *
     *    نمط manual (لو مفعّل على الفترة) يتجاوز كل هذا ويستخدم نسبة واحدة يدوية
     *    محددة لكل مشترك تُطبَّق على فاقد المنزلي والغاطس مع بعض.
     * 7) التكلفة = مجموع استهلاكه الكلي × سعر الكيلوواط الخاص بهذه الفاتورة
     *    (سعر كل فاتورة يُدخَل يدوياً عند تغذية النظام بالقيم عبر period.price_per_kwh؛
     *     لو تُرك فارغاً، يُستخدم جدول price_histories احتياطياً حسب تاريخ الفترة)
     * 8) الرصيد المتراكم لكل مشترك:
     *      - balance_before = رصيده بعد آخر فاتورة سابقة له (0 لو هذه أول فاتورة)
     *      - amount_paid    = مجموع ما دفعه فعلياً عن هذه الفاتورة (من subscriber_payments)
     *      - balance_after  = balance_before - total_cost + amount_paid
     *        (سالب = عليه مبلغ متبقي | موجب = له رصيد/دفع زيادة)
     */
public function calculate(BillingPeriod $period): Collection
{
    // dd('STEP 0: calculate() started');

    // =========================================================
    // STEP 1: تحميل العلاقات
    // =========================================================

    $period->loadMissing([
        'subscriberReadings.subscriber',
        'ghattasOperations',
        'distributionRatios'
    ]);

    // dd([
    //     'STEP 1: relations loaded',
    //     'period_id' => $period->id,
    //     'subscriberReadings_count' => $period->subscriberReadings->count(),
    //     'ghattasOperations_count' => $period->ghattasOperations->count(),
    //     'distributionRatios_count' => $period->distributionRatios->count(),
    // ]);


    // =========================================================
    // STEP 2: استهلاك الساعة الرئيسية
    // =========================================================

    $mainConsumption =
        (float) $period->main_current_reading
        - (float) $period->main_previous_reading;

    // dd([
    //     'STEP 2: main consumption calculated',

    //     'main_previous_reading' => $period->main_previous_reading,
    //     'main_current_reading' => $period->main_current_reading,
    //     'mainConsumption' => $mainConsumption,
    // ]);


    // =========================================================
    // STEP 3: استهلاك المشتركين المنزلي
    // =========================================================

    $homeConsumptions = $period->subscriberReadings->mapWithKeys(
        function ($reading) {

            return [
                $reading->subscriber_id =>
                    (float) $reading->current_reading
                    - (float) $reading->previous_reading
            ];
        }
    );

    $totalHomeConsumption = $homeConsumptions->sum();

    // dd([
    //     'STEP 3: home consumption calculated',

    //     'homeConsumptions' => $homeConsumptions->toArray(),

    //     'totalHomeConsumption' => $totalHomeConsumption,

    //     'subscriberReadings' => $period->subscriberReadings->map(function ($reading) {
    //         return [
    //             'subscriber_id' => $reading->subscriber_id,
    //             'previous_reading' => $reading->previous_reading,
    //             'current_reading' => $reading->current_reading,
    //         ];
    //     })->toArray(),
    // ]);


    // =========================================================
    // STEP 4: إجمالي استهلاك الغاطس
    // =========================================================

    $totalGhattasConsumption = $period->ghattasOperations->sum(
        fn ($op) =>
            (float) $op->current_reading
            - (float) $op->previous_reading
    );

    // dd([
    //     'STEP 4: total ghattas consumption calculated',

    //     'totalGhattasConsumption' => $totalGhattasConsumption,

    //     'ghattasOperations' => $period->ghattasOperations->map(function ($op) {
    //         return [
    //             'id' => $op->id,
    //             'recorded_by_subscriber_id' => $op->recorded_by_subscriber_id,
    //             'previous_reading' => $op->previous_reading,
    //             'current_reading' => $op->current_reading,

    //             'consumption' =>
    //                 (float) $op->current_reading
    //                 - (float) $op->previous_reading,
    //         ];
    //     })->toArray(),
    // ]);


    // =========================================================
    // STEP 5: الغاطس حسب المشترك
    // =========================================================

    $ghattasBySubscriber = $period->ghattasOperations
        ->whereNotNull('recorded_by_subscriber_id')
        ->groupBy('recorded_by_subscriber_id')
        ->map(
            fn ($ops) =>
                $ops->sum(
                    fn ($op) =>
                        (float) $op->current_reading
                        - (float) $op->previous_reading
                )
        );

    $attributedGhattasTotal = $ghattasBySubscriber->sum();

    // dd([
    //     'STEP 5: ghattas by subscriber calculated',

    //     'ghattasBySubscriber' => $ghattasBySubscriber->toArray(),

    //     'attributedGhattasTotal' => $attributedGhattasTotal,

    //     'operations_with_subscriber' =>
    //         $period->ghattasOperations
    //             ->whereNotNull('recorded_by_subscriber_id')
    //             ->map(function ($op) {
    //                 return [
    //                     'id' => $op->id,
    //                     'subscriber_id' => $op->recorded_by_subscriber_id,
    //                     'previous' => $op->previous_reading,
    //                     'current' => $op->current_reading,
    //                     'consumption' =>
    //                         (float) $op->current_reading
    //                         - (float) $op->previous_reading,
    //                 ];
    //             })->values()->toArray(),
    // ]);


    // =========================================================
    // STEP 6: العمليات غير المنسوبة
    // =========================================================

    $unattributedGhattas =
        $totalGhattasConsumption
        - $attributedGhattasTotal;

    // dd([
    //     'STEP 6: unattributed ghattas calculated',

    //     'totalGhattasConsumption' => $totalGhattasConsumption,

    //     'attributedGhattasTotal' => $attributedGhattasTotal,

    //     'unattributedGhattas' => $unattributedGhattas,
    // ]);


    // =========================================================
    // STEP 7: حساب الفاقد
    // =========================================================

    $loss =
        $mainConsumption
        - (
            $totalHomeConsumption
            + $totalGhattasConsumption
        );

    // dd([
    //     'STEP 7: loss calculated',

    //     'mainConsumption' => $mainConsumption,

    //     'totalHomeConsumption' => $totalHomeConsumption,

    //     'totalGhattasConsumption' => $totalGhattasConsumption,

    //     'loss' => $loss,
    // ]);


    // =========================================================
    // STEP 8: توزيع الفاقد
    // =========================================================

    if (
        $period->loss_to_home_kwh === null
        &&
        $period->loss_to_ghattas_kwh === null
    ) {

        $lossToHome = 0.0;
        $lossToGhattas = $loss;

        dd([
            'STEP 8A: loss fields are NULL',

            'loss' => $loss,

            'lossToHome' => $lossToHome,

            'lossToGhattas' => $lossToGhattas,
        ]);

    } else {

        $lossToHome =
            (float) ($period->loss_to_home_kwh ?? 0);

        $lossToGhattas =
            (float) ($period->loss_to_ghattas_kwh ?? 0);

        $diff =
            round(
                ($lossToHome + $lossToGhattas) - $loss,
                3
            );

        // dd([
        //     'STEP 8B: loss fields are manually defined',

        //     'loss' => $loss,

        //     'loss_to_home_kwh' => $period->loss_to_home_kwh,

        //     'loss_to_ghattas_kwh' => $period->loss_to_ghattas_kwh,

        //     'lossToHome' => $lossToHome,

        //     'lossToGhattas' => $lossToGhattas,

        //     'sum' => $lossToHome + $lossToGhattas,

        //     'diff' => $diff,
        // ]);

        abort_if(
            abs($diff) > 0.01,
            422,
            "مجموع (loss_to_home_kwh + loss_to_ghattas_kwh = "
            . ($lossToHome + $lossToGhattas)
            . ") لا يطابق الفاقد الفعلي المحسوب ({$loss} ك.و). راجع القيم قبل الحساب."
        );
    }


    // =========================================================
    // STEP 9: Pool الغاطس
    // =========================================================

    $ghattasPoolToDistributeByGhattasRatio =
        $unattributedGhattas
        + $lossToGhattas;

    // dd([
    //     'STEP 9: ghattas pool calculated',

    //     'unattributedGhattas' => $unattributedGhattas,

    //     'lossToGhattas' => $lossToGhattas,

    //     'ghattasPoolToDistributeByGhattasRatio' =>
    //         $ghattasPoolToDistributeByGhattasRatio,
    // ]);


    // =========================================================
    // STEP 10: سعر الكيلوواط
    // =========================================================

    $pricePerKwh =
        $period->price_per_kwh !== null
            ? (float) $period->price_per_kwh
            : (
                PriceHistory::priceOn($period->period_end)
                    ?->price_per_kwh
                ?? 0.0
            );

    // dd([
    //     'STEP 10: price calculated',

    //     'period_price_per_kwh' => $period->price_per_kwh,

    //     'period_end' => $period->period_end,

    //     'pricePerKwh' => $pricePerKwh,
    // ]);


    // =========================================================
    // STEP 11: Manual Ratios
    // =========================================================

    $manualRatios = null;

    if ($period->distribution_mode === 'manual') {

        $manualRatios =
            $period->distributionRatios
                ->pluck('ratio_percent', 'subscriber_id');

        $sum =
            round($manualRatios->sum(), 2);

        dd([
            'STEP 11: manual ratios',

            'distribution_mode' =>
                $period->distribution_mode,

            'manualRatios' =>
                $manualRatios->toArray(),

            'sum' => $sum,

            'distributionRatios' =>
                $period->distributionRatios->toArray(),
        ]);

        abort_if(
            $sum != 100,
            422,
            "مجموع النسب اليدوية يجب أن يساوي 100% "
            . "(المجموع الحالي: {$sum}%). "
            . "راجع period_subscriber_distribution_ratios."
        );
    }

    // dd([
    //     'STEP 11B: manual ratios passed',

    //     'distribution_mode' =>
    //         $period->distribution_mode,

    //     'manualRatios' =>
    //         $manualRatios?->toArray(),
    // ]);


    // =========================================================
    // STEP 12: بداية النتائج
    // =========================================================

    $results = collect();

    // dd([
    //     'STEP 12: results collection created',

    //     'homeConsumptions_count' =>
    //         $homeConsumptions->count(),
    // ]);


    // =========================================================
    // STEP 13: بداية Loop
    // =========================================================

    foreach ($homeConsumptions as $subscriberId => $home) {

        // dd([
        //     'STEP 13: inside subscriber loop',

        //     'subscriberId' => $subscriberId,

        //     'home' => $home,

        //     'results_count_before' => $results->count(),
        // ]);


        // =====================================================
        // STEP 14: غاطس المشترك
        // =====================================================

        $ownGhattas =
            (float) ($ghattasBySubscriber[$subscriberId] ?? 0);

        // dd([
        //     'STEP 14: own ghattas',

        //     'subscriberId' => $subscriberId,

        //     'ownGhattas' => $ownGhattas,

        //     'ghattasBySubscriber' =>
        //         $ghattasBySubscriber->toArray(),
        // ]);


        // =====================================================
        // STEP 15: حساب النسب
        // =====================================================

        if ($manualRatios !== null) {

            $ratio =
                ((float) ($manualRatios[$subscriberId] ?? 0))
                / 100;

            $homeRatio = $ratio;
            $ghattasRatio = $ratio;

            dd([
                'STEP 15A: manual ratio',

                'subscriberId' => $subscriberId,

                'ratio' => $ratio,

                'homeRatio' => $homeRatio,

                'ghattasRatio' => $ghattasRatio,
            ]);

        } else {

            $homeRatio =
                $totalHomeConsumption > 0
                    ? ($home / $totalHomeConsumption)
                    : 0;

            $ghattasRatio =
                $attributedGhattasTotal > 0
                    ? (
                        $ownGhattas
                        / $attributedGhattasTotal
                    )
                    : $homeRatio;

            // dd([
            //     'STEP 15B: automatic ratios',

            //     'subscriberId' => $subscriberId,

            //     'home' => $home,

            //     'totalHomeConsumption' =>
            //         $totalHomeConsumption,

            //     'ownGhattas' => $ownGhattas,

            //     'attributedGhattasTotal' =>
            //         $attributedGhattasTotal,

            //     'homeRatio' => $homeRatio,

            //     'ghattasRatio' => $ghattasRatio,
            // ]);
        }


        // =====================================================
        // STEP 16: حصة الفاقد المنزلي
        // =====================================================

        $lossShare =
            $lossToHome * $homeRatio;

        // dd([
        //     'STEP 16: loss share',

        //     'subscriberId' => $subscriberId,

        //     'lossToHome' => $lossToHome,

        //     'homeRatio' => $homeRatio,

        //     'lossShare' => $lossShare,
        // ]);


        // =====================================================
        // STEP 17: حصة Pool الغاطس
        // =====================================================

        $ghattasPoolShare =
            $ghattasPoolToDistributeByGhattasRatio
            * $ghattasRatio;

        // dd([
        //     'STEP 17: ghattas pool share',

        //     'subscriberId' => $subscriberId,

        //     'ghattasPoolToDistributeByGhattasRatio' =>
        //         $ghattasPoolToDistributeByGhattasRatio,

        //     'ghattasRatio' => $ghattasRatio,

        //     'ghattasPoolShare' => $ghattasPoolShare,
        // ]);


        // =====================================================
        // STEP 18: إجمالي الغاطس للمشترك
        // =====================================================

        $ghattasShare =
            $ownGhattas
            + $ghattasPoolShare;

        // dd([
        //     'STEP 18: ghattas share',

        //     'subscriberId' => $subscriberId,

        //     'ownGhattas' => $ownGhattas,

        //     'ghattasPoolShare' => $ghattasPoolShare,

        //     'ghattasShare' => $ghattasShare,
        // ]);


        // =====================================================
        // STEP 19: إجمالي الاستهلاك
        // =====================================================

        $totalKwh =
            $home
            + $lossShare
            + $ghattasShare;

        $totalCost =
            round(
                $totalKwh * $pricePerKwh,
                3
            );

        // dd([
        //     'STEP 19: total consumption and cost',

        //     'subscriberId' => $subscriberId,

        //     'home' => $home,

        //     'lossShare' => $lossShare,

        //     'ghattasShare' => $ghattasShare,

        //     'totalKwh' => $totalKwh,

        //     'pricePerKwh' => $pricePerKwh,

        //     'totalCost' => $totalCost,
        // ]);


        // =====================================================
        // STEP 20: الرصيد السابق
        // =====================================================

        $balanceBefore =
            $this->getPreviousBalance(
                $subscriberId,
                $period
            );

        // dd([
        //     'STEP 20: previous balance',

        //     'subscriberId' => $subscriberId,

        //     'balanceBefore' => $balanceBefore,
        // ]);


        // =====================================================
        // STEP 21: الدفعات
        // =====================================================

        $amountPaid =
            round(
                (float) SubscriberPayment::query()
                    ->where(
                        'subscriber_id',
                        $subscriberId
                    )
                    ->where(
                        'billing_period_id',
                        $period->id
                    )
                    ->sum('amount'),
                3
            );

        // dd([
        //     'STEP 21: amount paid',

        //     'subscriberId' => $subscriberId,

        //     'billing_period_id' => $period->id,

        //     'amountPaid' => $amountPaid,
        // ]);


        // =====================================================
        // STEP 22: الرصيد النهائي
        // =====================================================

        $balanceAfter =
            round(
                $balanceBefore
                - $totalCost
                + $amountPaid,
                3
            );

        // dd([
        //     'STEP 22: balance after',

        //     'subscriberId' => $subscriberId,

        //     'balanceBefore' => $balanceBefore,

        //     'totalCost' => $totalCost,

        //     'amountPaid' => $amountPaid,

        //     'balanceAfter' => $balanceAfter,
        // ]);


        // =====================================================
        // STEP 23: حفظ Summary
        // =====================================================

        $summary =
            PeriodSubscriberSummary::updateOrCreate(
                [
                    'billing_period_id' =>
                        $period->id,

                    'subscriber_id' =>
                        $subscriberId,
                ],
                [
                    'home_consumption_kwh' =>
                        round($home, 3),

                    'loss_share_kwh' =>
                        round($lossShare, 3),

                    'ghattas_own_kwh' =>
                        round($ownGhattas, 3),

                    'ghattas_share_kwh' =>
                        round($ghattasShare, 3),

                    'total_consumption_kwh' =>
                        round($totalKwh, 3),

                    'price_per_kwh' =>
                        $pricePerKwh,

                    'total_cost' =>
                        $totalCost,

                    'balance_before' =>
                        $balanceBefore,

                    'amount_paid' =>
                        $amountPaid,

                    'balance_after' =>
                        $balanceAfter,
                ]
            );
        // dd([
        //     'STEP 23: summary saved',

        //     'subscriberId' => $subscriberId,

        //     'summary_id' => $summary->id,

        //     'summary' => $summary->toArray(),
        // ]);


        // =====================================================
        // STEP 24: إضافة للنتائج
        // =====================================================

        $results->push($summary);

        // dd([
        //     'STEP 24: result pushed',

        //     'results_count' =>
        //         $results->count(),

        //     'results' =>
        //         $results->toArray(),
        // ]);
    }


    // =========================================================
    // STEP 25: تحديث حالة الفترة
    // =========================================================

    // dd([
    //     'STEP 25: loop finished',

    //     'results_count' =>
    //         $results->count(),

    //     'results' =>
    //         $results->toArray(),
    // ]);


    $period->update([
        'status' => 'calculated'
    ]);


    // =========================================================
    // STEP 26: period status updated
    // =========================================================

    // dd([
    //     'STEP 26: period status updated',

    //     'period_id' => $period->id,

    //     'status' => $period->status,

    //     'results_count' =>
    //         $results->count(),

    //     'results' =>
    //         $results->toArray(),
    // ]);


    // =========================================================
    // STEP 27: FINAL RESULT
    // =========================================================

    // dd([
    //     'STEP 27: FINAL RESULT',

    //     'results_count' =>
    //         $results->count(),

    //     'results' =>
    //         $results->toArray(),
    // ]);

    return $results;
}



    /**
     * جلب رصيد المشترك بعد آخر فاتورة سابقة له زمنياً (قبل الفترة الحالية).
     * لو ما فيه فواتير سابقة، الرصيد الافتراضي = 0.
     */
    protected function getPreviousBalance(int $subscriberId, BillingPeriod $period): float
    {
        $previous = PeriodSubscriberSummary::query()
            ->join('billing_periods', 'billing_periods.id', '=', 'period_subscriber_summaries.billing_period_id')
            ->where('period_subscriber_summaries.subscriber_id', $subscriberId)
            ->where('billing_periods.period_end', '<', $period->period_end)
            ->orderByDesc('billing_periods.period_end')
            ->select('period_subscriber_summaries.*')
            ->first();

        return $previous ? (float) $previous->balance_after : 0.0;
    }

    /**
     * إعادة حساب رصيد كل الفواتير اللاحقة لمشترك، مفيدة بعد تسجيل دفعة متأخرة
     * أو تعديل فاتورة قديمة، حتى تنعكس على كل ما بعدها بالترتيب الزمني.
     */
    public function recalculateSubscriberBalances(int $subscriberId): void
    {
        $summaries = PeriodSubscriberSummary::query()
            ->join('billing_periods', 'billing_periods.id', '=', 'period_subscriber_summaries.billing_period_id')
            ->where('period_subscriber_summaries.subscriber_id', $subscriberId)
            ->orderBy('billing_periods.period_end')
            ->select('period_subscriber_summaries.*')
            ->get();

        $runningBalance = 0.0;

        foreach ($summaries as $summary) {
            $amountPaid = round((float) SubscriberPayment::query()
                ->where('subscriber_id', $subscriberId)
                ->where('billing_period_id', $summary->billing_period_id)
                ->sum('amount'), 3);

            $balanceBefore = $runningBalance;
            $balanceAfter = round($balanceBefore - (float) $summary->total_cost + $amountPaid, 3);

            $summary->update([
                'amount_paid' => $amountPaid,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
            ]);

            $runningBalance = $balanceAfter;
        }
    }

    /**
     * ملخص عام للفترة (للعرض/التدقيق) بدون حفظ
     */
    public function preview(BillingPeriod $period): array
    {
        $period->loadMissing(['subscriberReadings', 'ghattasOperations']);

        $mainConsumption = (float) $period->main_current_reading - (float) $period->main_previous_reading;
        $totalHomeConsumption = $period->subscriberReadings->sum(
            fn ($r) => (float) $r->current_reading - (float) $r->previous_reading
        );
        $totalGhattasConsumption = $period->ghattasOperations->sum(
            fn ($op) => (float) $op->current_reading - (float) $op->previous_reading
        );
        $unattributedGhattas = $period->ghattasOperations
            ->whereNull('recorded_by_subscriber_id')
            ->sum(fn ($op) => (float) $op->current_reading - (float) $op->previous_reading);

        $loss = $mainConsumption - ($totalHomeConsumption + $totalGhattasConsumption);

        // نفس منطق calculate(): افتراضياً كل الفاقد للغاطس إن لم يُحدَّد شيء
        if ($period->loss_to_home_kwh === null && $period->loss_to_ghattas_kwh === null) {
            $lossToHome = 0.0;
            $lossToGhattas = $loss;
        } else {
            $lossToHome = (float) ($period->loss_to_home_kwh ?? 0);
            $lossToGhattas = (float) ($period->loss_to_ghattas_kwh ?? 0);
        }

        return [
            'main_consumption' => round($mainConsumption, 3),
            'total_home_consumption' => round($totalHomeConsumption, 3),
            'total_ghattas_consumption' => round($totalGhattasConsumption, 3),
            'unattributed_ghattas' => round($unattributedGhattas, 3),
            'loss' => round($loss, 3),
            'loss_to_home' => round($lossToHome, 3),
            'loss_to_ghattas' => round($lossToGhattas, 3),
            'matches_loss' => abs(round(($lossToHome + $lossToGhattas) - $loss, 3)) <= 0.01,
        ];
    }
}
