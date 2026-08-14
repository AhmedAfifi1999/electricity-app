<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // كل صف = فترة قراءة (مثلاً أسبوع). كل الحسابات ترتبط بهذه الفترة
        Schema::create('billing_periods', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');

            // قراءة الساعة الرئيسية
            $table->decimal('main_previous_reading', 12, 3);
            $table->decimal('main_current_reading', 12, 3);

            // كيفية توزيع الفاقد بين المنزلي والغاطس (بالكيلوواط مباشرة وليس نسبة%)
            // مثال: فاقد 3 ك.و → ممكن تحط loss_to_ghattas_kwh = 3, loss_to_home_kwh = 0
            //        أو تقسمها: loss_to_ghattas_kwh = 2, loss_to_home_kwh = 1
            // لو تركتهم فاضيين (null): الافتراضي أن كل الفاقد يروح على الغاطس بالكامل
            $table->decimal('loss_to_home_kwh', 12, 3)->nullable();
            $table->decimal('loss_to_ghattas_kwh', 12, 3)->nullable();

            // سعر الكيلوواط الخاص بهذه الفاتورة تحديداً (يُدخَل يدوياً كل مرة)
            // لو تُرك فارغاً، يرجع النظام لجدول price_histories كخيار احتياطي
            $table->decimal('price_per_kwh', 10, 4)->nullable();

            $table->enum('status', ['draft', 'calculated', 'closed'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_periods');
    }
};
