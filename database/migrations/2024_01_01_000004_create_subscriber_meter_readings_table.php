<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriber_meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();

            $table->decimal('previous_reading', 12, 3);
            $table->decimal('current_reading', 12, 3);
            // consumption = current_reading - previous_reading (يُحسب في الكود وليس عمود مخزّن حتى لا يتعارض)

            $table->string('image_before_path')->nullable(); // صورة القراءة قبل (اختياري)
            $table->string('image_after_path')->nullable();  // صورة القراءة بعد (اختياري)

            $table->timestamps();

            $table->unique(['billing_period_id', 'subscriber_id'], 'sub_meter_readings_period_subscriber_unique'); // قراءة واحدة لكل مشترك بكل فترة
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriber_meter_readings');
    }
};
