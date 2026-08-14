<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // كل عملية تعبئة للغاطس تُسجَّل هنا بشكل مستقل (لها تاريخها الخاص)
        // ثم تُجمَّع لاحقاً على فترة القراءة (billing_period) حسب التاريخ
        Schema::create('ghattas_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->nullable()->constrained()->nullOnDelete();
            // nullable لأن العملية ممكن تُسجَّل قبل ربطها رسمياً بفترة معينة عند الإغلاق

            $table->dateTime('operation_at'); // وقت عملية التعبئة
            $table->decimal('previous_reading', 12, 3);
            $table->decimal('current_reading', 12, 3);

            $table->string('image_before_path')->nullable();
            $table->string('image_after_path')->nullable();

            $table->foreignId('recorded_by_subscriber_id')->nullable()
                ->constrained('subscribers')->nullOnDelete(); // مين صوّر العملية (اختياري للتوثيق)

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ghattas_operations');
    }
};
