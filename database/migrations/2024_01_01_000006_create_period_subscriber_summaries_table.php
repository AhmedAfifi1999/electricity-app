<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // هذا الجدول يخزّن نتيجة الحساب النهائية لكل مشترك بكل فترة
        // (بدل ما نعيد حسابها كل مرة، ويسهل عرضها/طباعتها كفاتورة)
        Schema::create('period_subscriber_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();

            $table->decimal('home_consumption_kwh', 12, 3);   // استهلاكه المنزلي الفعلي (من ساعته)
            $table->decimal('loss_share_kwh', 12, 3);         // نصيبه من الفاقد الموزّع على المنزلي
            $table->decimal('ghattas_share_kwh', 12, 3);      // نصيبه من استهلاك الغاطس (+ فاقد الغاطس)
            $table->decimal('total_consumption_kwh', 12, 3);  // المجموع = الثلاثة أعلاه

            $table->decimal('price_per_kwh', 10, 4);          // السعر المطبّق وقتها
            $table->decimal('total_cost', 12, 3);             // التكلفة النهائية

            $table->timestamps();

            $table->unique(['billing_period_id', 'subscriber_id'], 'period_subscriber_summary_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_subscriber_summaries');
    }
};
