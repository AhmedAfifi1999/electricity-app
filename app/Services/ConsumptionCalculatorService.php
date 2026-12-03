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
        $period->loadMissing(['subscriberReadings.subscriber', 'ghattasOperations', 'distributionRatios']);

        // 1) استهلاك الساعة الرئيسية
        $mainConsumption = (float) $period->main_current_reading - (float) $period->main_previous_reading;

        // 2) استهلاك كل مشترك منزلياً + المجموع
        $homeConsumptions = $period->subscriberReadings->mapWithKeys(function ($reading) {
            return [$reading->subscriber_id => (float) $reading->current_reading - (float) $reading->previous_reading];
        });
        $totalHomeConsumption = $homeConsumptions->sum();

        // 3) استهلاك الغاطس: مجموع كل العمليات (للفاقد)، + مجموع كل عملية منسوبة لصاحبها
        //    (recorded_by_subscriber_id) عشان نعرف كل واحد عبّى قد إيش بالضبط
        $totalGhattasConsumption = $period->ghattasOperations->sum(
            fn ($op) => (float) $op->current_reading - (float) $op->previous_reading
        );

        $ghattasBySubscriber = $period->ghattasOperations
            ->whereNotNull('recorded_by_subscriber_id')
            ->groupBy('recorded_by_subscriber_id')
            ->map(fn ($ops) => $ops->sum(fn ($op) => (float) $op->current_reading - (float) $op->previous_reading));

        $attributedGhattasTotal = $ghattasBySubscriber->sum();
        // عمليات ما حدا نسبها لنفسه (recorded_by_subscriber_id فاضي) - تتوزع لاحقاً بنفس منطق الفاقد
        $unattributedGhattas = $totalGhattasConsumption - $attributedGhattasTotal;

        // 4) الفاقد (ممكن يكون سالب لو في خطأ قراءة - نتركه كما هو للمراجعة)
        $loss = $mainConsumption - ($totalHomeConsumption + $totalGhattasConsumption);

        // 5) توزيع الفاقد بالكيلوواط مباشرة بين المنزلي والغاطس (انظر resolveLossSplit)
        [$lossToHome, $lossToGhattas, $splitError] = $this->resolveLossSplit($period, $loss);
        abort_if($splitError !== null, 422, $splitError);

        // العمليات غير المنسوبة لحد + فاقد الغاطس، سوا بيتوزعوا على المشتركين
        // حسب نسبة استهلاك كل واحد من الغاطس (مش نسبة استهلاكه المنزلي)
        $ghattasPoolToDistributeByGhattasRatio = $unattributedGhattas + $lossToGhattas;

        // 6) سعر هذه الفاتورة تحديداً (يُدخَل يدوياً)، ولو فارغ نرجع لجدول الأسعار كخيار احتياطي
        $pricePerKwh = $period->price_per_kwh !== null
            ? (float) $period->price_per_kwh
            : (PriceHistory::priceOn($period->period_end)?->price_per_kwh ?? 0.0);

        // تجهيز نسب التوزيع حسب النمط المختار
        $manualRatios = null;
        if ($period->distribution_mode === 'manual') {
            $manualRatios = $period->distributionRatios->pluck('ratio_percent', 'subscriber_id');

            $sum = round($manualRatios->sum(), 2);
            abort_if(
                $sum != 100,
                422,
                "مجموع النسب اليدوية يجب أن يساوي 100% (المجموع الحالي: {$sum}%). راجع period_subscriber_distribution_ratios."
            );
        }

        $results = collect();

        foreach ($homeConsumptions as $subscriberId => $home) {
            $ownGhattas = (float) ($ghattasBySubscriber[$subscriberId] ?? 0);

            if ($manualRatios !== null) {
                // نمط يدوي: نسبة واحدة تُطبَّق على فاقد المنزلي وحصة الغاطس المشتركة مع بعض
                $ratio = ((float) ($manualRatios[$subscriberId] ?? 0)) / 100;
                $homeRatio = $ratio;
                $ghattasRatio = $ratio;
            } else {
                // فاقد المنزلي يتوزع حسب نسبة الاستهلاك المنزلي
                $homeRatio = $totalHomeConsumption > 0 ? ($home / $totalHomeConsumption) : 0;

                // فاقد الغاطس والعمليات غير المنسوبة تتوزع حسب نسبة استهلاك الغاطس **الخاص بكل شخص**
                // (اللي عبّى أكتر من الغاطس بيتحمّل جزء أكبر من فاقده)، وإذا محدش نسب لنفسه
                // أي عملية إطلاقاً بهذه الفترة، نرجع لنسبة الاستهلاك المنزلي كخيار احتياطي
                $ghattasRatio = $attributedGhattasTotal > 0
                    ? ($ownGhattas / $attributedGhattasTotal)
                    : $homeRatio;
            }

            $lossShare = $lossToHome * $homeRatio; // نصيبه من فاقد المنزلي
            $ghattasPoolShare = $ghattasPoolToDistributeByGhattasRatio * $ghattasRatio; // نصيبه من فاقد الغاطس + العمليات غير المنسوبة

            // استهلاك الغاطس النهائي له = عملياته هو + نصيبه من الفاقد/غير المنسوب
            $ghattasShare = $ownGhattas + $ghattasPoolShare;

            $totalKwh = $home + $lossShare + $ghattasShare;
            $totalCost = round($totalKwh * $pricePerKwh, 3);

            // رصيده قبل هذه الفاتورة = رصيده بعد آخر فاتورة سابقة له زمنياً (0 لو ما فيه فواتير سابقة)
            $balanceBefore = $this->getPreviousBalance($subscriberId, $period);

            // مجموع دفعاته الفعلية المسجَّلة عن هذه الفاتورة بالذات
            $amountPaid = round((float) SubscriberPayment::query()
                ->where('subscriber_id', $subscriberId)
                ->where('billing_period_id', $period->id)
                ->sum('amount'), 3);

            $balanceAfter = round($balanceBefore - $totalCost + $amountPaid, 3);

            $summary = PeriodSubscriberSummary::updateOrCreate(
                [
                    'billing_period_id' => $period->id,
                    'subscriber_id' => $subscriberId,
                ],
                [
                    'home_consumption_kwh' => round($home, 3),
                    'loss_share_kwh' => round($lossShare, 3),
                    'ghattas_own_kwh' => round($ownGhattas, 3),
                    'ghattas_share_kwh' => round($ghattasShare, 3),
                    'total_consumption_kwh' => round($totalKwh, 3),
                    'price_per_kwh' => $pricePerKwh,
                    'total_cost' => $totalCost,
                    'balance_before' => $balanceBefore,
                    'amount_paid' => $amountPaid,
                    'balance_after' => $balanceAfter,
                ]
            );

            $results->push($summary);
        }

        $period->update(['status' => 'calculated']);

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

        // نفس منطق calculate() بالضبط (دالة وحدة للاتنين)
        [$lossToHome, $lossToGhattas, $splitError] = $this->resolveLossSplit($period, $loss);

        return [
            'main_consumption' => round($mainConsumption, 3),
            'total_home_consumption' => round($totalHomeConsumption, 3),
            'total_ghattas_consumption' => round($totalGhattasConsumption, 3),
            'unattributed_ghattas' => round($unattributedGhattas, 3),
            'loss' => round($loss, 3),
            'loss_to_home' => round($lossToHome, 3),
            'loss_to_ghattas' => round($lossToGhattas, 3),
            'matches_loss' => $splitError === null,
            'split_error' => $splitError,
        ];
    }

    /**
     * يحدد نصيب المنزلي ونصيب الغاطس من الفاقد (ك.و)، حسب اللي محفوظ على الفاتورة:
     *  - الاتنين فاضيين (null أو ""): كل الفاقد عالغاطس.
     *  - واحد منهم بس محدد: التاني = الباقي من الفاقد (بيتحسب لحظة الحساب، فما بيصير قديم
     *    لو تغيّرت القراءات وتغيّر الفاقد).
     *  - الاتنين محددين: لازم مجموعهم = الفاقد (سماحية 0.01 لفرق التقريب).
     *
     * @return array{0: float, 1: float, 2: ?string} [نصيب المنزلي، نصيب الغاطس، رسالة خطأ أو null]
     */
    protected function resolveLossSplit(BillingPeriod $period, float $loss): array
    {
        $home = $period->loss_to_home_kwh === '' ? null : $period->loss_to_home_kwh;
        $ghattas = $period->loss_to_ghattas_kwh === '' ? null : $period->loss_to_ghattas_kwh;

        $fmt = fn (float $n): string => number_format($n, 3);

        if ($home === null && $ghattas === null) {
            return [0.0, $loss, null];
        }

        if ($ghattas === null) {
            $h = (float) $home;
            $g = $loss - $h;
            $error = $g < -0.01
                ? "نصيب المنزلي ({$fmt($h)} ك.و) أكبر من الفاقد الكلي ({$fmt($loss)} ك.و)."
                : null;

            return [$h, $g, $error];
        }

        if ($home === null) {
            $g = (float) $ghattas;
            $h = $loss - $g;
            $error = $h < -0.01
                ? "نصيب الغاطس ({$fmt($g)} ك.و) أكبر من الفاقد الكلي ({$fmt($loss)} ك.و)."
                : null;

            return [$h, $g, $error];
        }

        $h = (float) $home;
        $g = (float) $ghattas;
        $error = abs(round(($h + $g) - $loss, 3)) > 0.01
            ? "نصيب المنزلي ({$fmt($h)}) + نصيب الغاطس ({$fmt($g)}) = {$fmt($h + $g)}، وهذا ما بيطابق الفاقد الفعلي ({$fmt($loss)} ك.و)."
            : null;

        return [$h, $g, $error];
    }
}
