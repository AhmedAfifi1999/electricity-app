<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // يسمح بتغيير سعر الكيلوواط عبر الزمن دون فقدان السعر القديم
        Schema::create('price_histories', function (Blueprint $table) {
            $table->id();
            $table->decimal('price_per_kwh', 10, 4); // سعر الكيلوواط
            $table->date('effective_from');          // تاريخ بداية سريان هذا السعر
            $table->date('effective_to')->nullable(); // تاريخ الانتهاء (null = ساري لغاية الآن)
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_histories');
    }
};
