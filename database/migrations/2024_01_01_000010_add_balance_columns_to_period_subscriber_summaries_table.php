<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('period_subscriber_summaries', function (Blueprint $table) {
            // الرصيد قبل هذه الفاتورة (موروث من الفواتير السابقة: سالب = عليه، موجب = له)
            $table->decimal('balance_before', 12, 3)->default(0)->after('total_cost');

            // مجموع ما دفعه فعلياً عن هذه الفاتورة (من subscriber_payments)
            $table->decimal('amount_paid', 12, 3)->default(0)->after('balance_before');

            // الرصيد بعد هذه الفاتورة = balance_before - total_cost + amount_paid
            // سالب = لسه عليه مبلغ (مديون) | موجب = له رصيد (دفع زيادة)
            $table->decimal('balance_after', 12, 3)->default(0)->after('amount_paid');
        });
    }

    public function down(): void
    {
        Schema::table('period_subscriber_summaries', function (Blueprint $table) {
            $table->dropColumn(['balance_before', 'amount_paid', 'balance_after']);
        });
    }
};
