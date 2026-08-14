<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تُستخدم فقط لما billing_periods.distribution_mode = 'manual'
        // نسبة كل مشترك من (الفاقد المخصص للمنزلي + الغاطس بعد فاقده)
        // مجموع النسب لكل مشتركي الفترة يجب أن يساوي 100
        Schema::create('period_subscriber_distribution_ratios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->decimal('ratio_percent', 5, 2); // مثال: 70.00

            $table->timestamps();

            $table->unique(['billing_period_id', 'subscriber_id'], 'period_subscriber_distribution_ratio_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_subscriber_distribution_ratios');
    }
};
