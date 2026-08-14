<?php

namespace Database\Seeders;

use App\Models\BillingPeriod;
use App\Models\GhattasOperation;
use App\Models\PriceHistory;
use App\Models\Subscriber;
use App\Models\SubscriberMeterReading;
use App\Services\ConsumptionCalculatorService;
use Illuminate\Database\Seeder;

class ExampleSeeder extends Seeder
{
    /**
     * مثال مطابق لما تم وصفه:
     * - الساعة الرئيسية: فرق 22 ك.و
     * - مجموع الساعات المنزلية: 10 ك.و (مقسّمة بين مشتركين)
     * - ساعة الغاطس: 10 ك.و
     * - الفاقد: 22 - (10 + 10) = 2 ك.و
     * - نسبة توزيع الفاقد: 50% منزلي / 50% غاطس (قابلة للتغيير)
     */
    public function run(): void
    {
        // السعر الحالي
        PriceHistory::create([
            'price_per_kwh' => 0.5,
            'effective_from' => now()->subMonth(),
            'effective_to' => null,
            'note' => 'السعر الحالي',
        ]);

        // مشتركين (مجموع استهلاكهم المنزلي = 10)
        $ahmad = Subscriber::create(['name' => 'أحمد']);
        $sami  = Subscriber::create(['name' => 'سامي']);

        // فترة القراءة الأسبوعية
        $period = BillingPeriod::create([
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            'main_previous_reading' => 1000,
            'main_current_reading' => 1022, // فرق = 22
            'loss_to_home_kwh' => 1,   // 1 ك.و من الفاقد على المنزلي
            'loss_to_ghattas_kwh' => 1, // 1 ك.و من الفاقد على الغاطس
            'status' => 'draft',
        ]);

        // أحمد استهلك 6 ك.و، سامي استهلك 4 ك.و => المجموع = 10
        SubscriberMeterReading::create([
            'billing_period_id' => $period->id,
            'subscriber_id' => $ahmad->id,
            'previous_reading' => 500,
            'current_reading' => 506, // فرق = 6
        ]);

        SubscriberMeterReading::create([
            'billing_period_id' => $period->id,
            'subscriber_id' => $sami->id,
            'previous_reading' => 300,
            'current_reading' => 304, // فرق = 4
        ]);

        // عملية تعبئة غاطس واحدة بفرق 10
        GhattasOperation::create([
            'billing_period_id' => $period->id,
            'operation_at' => now()->subDays(3),
            'previous_reading' => 200,
            'current_reading' => 210, // فرق = 10
        ]);

        // تنفيذ الحساب
        $summaries = app(ConsumptionCalculatorService::class)->calculate($period);

        $this->command->info('--- نتيجة المثال الأول (فاقد وغاطس) ---');
        foreach ($summaries as $s) {
            $this->command->info(
                "{$s->subscriber->name}: منزلي={$s->home_consumption_kwh} + فاقد={$s->loss_share_kwh} + غاطس={$s->ghattas_share_kwh} = {$s->total_consumption_kwh} ك.و => {$s->total_cost}"
            );
        }

        // ============================================================
        // مثال ثانٍ: توضيح تسجيل الدفعات والرصيد (عليه/له) بالضبط كما طلبت:
        //   - فاتورة 150، دفع 145  => عليه (مديون) 5
        //   - فاتورة 150، دفع 155  => له رصيد 5
        // السعر هنا يُدخَل مباشرة عند الفاتورة (price_per_kwh) بدل الاعتماد على price_histories
        // ============================================================
        $calculator = app(ConsumptionCalculatorService::class);

        // --- مشترك "منى": فاتورة 150، دفع 145 => يفترض يبقى عليه 5 ---
        $mona = Subscriber::create(['name' => 'منى']);

        $periodMona = BillingPeriod::create([
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            'main_previous_reading' => 0,
            'main_current_reading' => 100, // لا يوجد غاطس ولا فاقد بهذا المثال المبسّط
            'price_per_kwh' => 1.5, // سعر هذه الفاتورة تحديداً (100 ك.و × 1.5 = 150)
            'status' => 'draft',
        ]);

        SubscriberMeterReading::create([
            'billing_period_id' => $periodMona->id,
            'subscriber_id' => $mona->id,
            'previous_reading' => 0,
            'current_reading' => 100, // كل الاستهلاك له وحده لتبسيط المثال
        ]);

        $calculator->calculate($periodMona);

        // تسجيل دفعة 145 من أصل فاتورة 150
        \App\Models\SubscriberPayment::create([
            'subscriber_id' => $mona->id,
            'billing_period_id' => $periodMona->id,
            'amount' => 145,
            'paid_at' => now(),
            'note' => 'دفعة جزئية',
        ]);
        $calculator->recalculateSubscriberBalances($mona->id);

        $monaSummary = $periodMona->summaries()->where('subscriber_id', $mona->id)->first();
        $this->command->info('--- مثال منى (فاتورة 150، دفع 145) ---');
        $this->command->info(
            "التكلفة={$monaSummary->total_cost} | المدفوع={$monaSummary->amount_paid} | الرصيد بعد={$monaSummary->balance_after} (سالب = عليه مبلغ)"
        );

        // --- مشترك "سارة": فاتورة 150، دفع 155 => يفترض يصير لها رصيد بالموجب 5 ---
        $sara = Subscriber::create(['name' => 'سارة']);

        $periodSara = BillingPeriod::create([
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            'main_previous_reading' => 0,
            'main_current_reading' => 100,
            'price_per_kwh' => 1.5,
            'status' => 'draft',
        ]);

        SubscriberMeterReading::create([
            'billing_period_id' => $periodSara->id,
            'subscriber_id' => $sara->id,
            'previous_reading' => 0,
            'current_reading' => 100,
        ]);

        $calculator->calculate($periodSara);

        \App\Models\SubscriberPayment::create([
            'subscriber_id' => $sara->id,
            'billing_period_id' => $periodSara->id,
            'amount' => 155,
            'paid_at' => now(),
            'note' => 'دفعة زائدة',
        ]);
        $calculator->recalculateSubscriberBalances($sara->id);

        $saraSummary = $periodSara->summaries()->where('subscriber_id', $sara->id)->first();
        $this->command->info('--- مثال سارة (فاتورة 150، دفع 155) ---');
        $this->command->info(
            "التكلفة={$saraSummary->total_cost} | المدفوع={$saraSummary->amount_paid} | الرصيد بعد={$saraSummary->balance_after} (موجب = له رصيد)"
        );

        // ============================================================
        // مثال ثالث: تسلسل قراءات ساعة الغاطس (ساعة فيزيائية واحدة مستمرة)
        // كل عملية "قبل" يجب أن تساوي "بعد" آخر عملية قبلها زمنياً بالضبط
        // ============================================================
        $this->command->info('--- تسلسل عمليات الغاطس ---');

        // عملية 1/8: قبل 0.8 - بعد 1.5
        \App\Models\GhattasOperation::create([
            'operation_at' => '2026-08-01 10:00:00',
            'previous_reading' => 0.8,
            'current_reading' => 1.5,
        ]);
        $this->command->info('عملية 1/8 (0.8 → 1.5): تمت بنجاح ✓');

        // عملية 5/8: قبل يجب أن يساوي 1.5 بالضبط (نفس آخر "بعد")
        \App\Models\GhattasOperation::create([
            'operation_at' => '2026-08-05 09:00:00',
            'previous_reading' => 1.5, // == current_reading لعملية 1/8
            'current_reading' => 2.3,
        ]);
        $this->command->info('عملية 5/8 (1.5 → 2.3): تمت بنجاح ✓ (تسلسل صحيح)');

        // محاولة تسجيل عملية بفجوة (قبل = 2.8 بينما آخر "بعد" = 2.3) => يجب أن تُرفض
        try {
            \App\Models\GhattasOperation::create([
                'operation_at' => '2026-08-09 09:00:00',
                'previous_reading' => 2.8, // فجوة! لا تساوي 2.3
                'current_reading' => 3.3,
            ]);
            $this->command->error('خطأ: كان يجب أن تُرفض هذه العملية بسبب الفجوة!');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->command->info('عملية بفجوة (2.8 → 3.3): رُفضت بنجاح ✓ - ' . $e->getMessage());
        }

        // ============================================================
        // مثال رابع: استهلاك الغاطس منسوب لصاحبه (أبو أحمد ومحمد)
        // أبو أحمد عبّى مرتين (1+1=2 ك.و)، محمد عبّى مرة وحدة (1 ك.و)
        // فاقد الغاطس يتوزع حسب نسبة استهلاك الغاطس نفسه (مو المنزلي)
        // ============================================================
        $this->command->info('--- مثال أبو أحمد ومحمد (استهلاك الغاطس منسوب لصاحبه) ---');

        $abuAhmad = Subscriber::create(['name' => 'أبو أحمد']);
        $mohammad = Subscriber::create(['name' => 'محمد']);

        $periodGhattas = BillingPeriod::create([
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            // منزلي: أبو أحمد=6, محمد=4 (مجموع=10) | غاطس منسوب: 2+1=3 | فاقد غاطس=1 بالكامل
            'main_previous_reading' => 0,
            'main_current_reading' => 14, // 10 (منزلي) + 3 (غاطس) + 1 (فاقد) = 14
            'loss_to_home_kwh' => 0,
            'loss_to_ghattas_kwh' => 1,
            'price_per_kwh' => 1,
            'status' => 'draft',
        ]);

        SubscriberMeterReading::create([
            'billing_period_id' => $periodGhattas->id, 'subscriber_id' => $abuAhmad->id,
            'previous_reading' => 0, 'current_reading' => 6,
        ]);
        SubscriberMeterReading::create([
            'billing_period_id' => $periodGhattas->id, 'subscriber_id' => $mohammad->id,
            'previous_reading' => 0, 'current_reading' => 4,
        ]);

        // أبو أحمد يعبّي أول مرة، منسوبة له
        // (تواريخ بعد آخر عملية ناجحة بالسيدر، والقراءة تكمل من حيث وقفت: آخر "بعد" كان 2.3)
        \App\Models\GhattasOperation::create([
            'billing_period_id' => $periodGhattas->id,
            'operation_at' => '2026-08-10 11:00:00',
            'previous_reading' => 2.3, 'current_reading' => 3.3, // == current_reading لعملية 5/8 السابقة
            'recorded_by_subscriber_id' => $abuAhmad->id,
        ]);
        // محمد يعبّي، منسوبة له
        \App\Models\GhattasOperation::create([
            'billing_period_id' => $periodGhattas->id,
            'operation_at' => '2026-08-10 12:00:00',
            'previous_reading' => 3.3, 'current_reading' => 4.3,
            'recorded_by_subscriber_id' => $mohammad->id,
        ]);
        // أبو أحمد يعبّي ثاني مرة، منسوبة له (هيك يصير عنده 2 ك.و إجمالي)
        \App\Models\GhattasOperation::create([
            'billing_period_id' => $periodGhattas->id,
            'operation_at' => '2026-08-10 13:00:00',
            'previous_reading' => 4.3, 'current_reading' => 5.3,
            'recorded_by_subscriber_id' => $abuAhmad->id,
        ]);

        $ghattasSummaries = $calculator->calculate($periodGhattas);
        foreach ($ghattasSummaries as $s) {
            $this->command->info(
                "{$s->subscriber->name}: غاطسه الخاص={$s->ghattas_own_kwh} | إجمالي غاطسه (شامل الفاقد)={$s->ghattas_share_kwh} | الإجمالي الكلي={$s->total_consumption_kwh}"
            );
        }
        $this->command->info('المتوقع: أبو أحمد غاطسه الخاص=2 وإجماليه=2.667 | محمد غاطسه الخاص=1 وإجماليه=1.333');
    }
}
