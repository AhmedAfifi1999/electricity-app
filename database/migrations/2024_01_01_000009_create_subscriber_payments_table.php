<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // كل دفعة مرتبطة بمشترك وفترة/فاتورة معيّنة.
        // يمكن تسجيل أكثر من دفعة لنفس الفاتورة (دفع على دفعات).
        Schema::create('subscriber_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_period_id')->constrained()->cascadeOnDelete();

            $table->decimal('amount', 12, 3); // يدعم الأعشار (كسور العملة)
            $table->date('paid_at');
            $table->text('note')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriber_payments');
    }
};
