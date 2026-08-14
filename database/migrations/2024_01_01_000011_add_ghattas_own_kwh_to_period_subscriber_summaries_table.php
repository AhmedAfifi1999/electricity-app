<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('period_subscriber_summaries', function (Blueprint $table) {
            // استهلاكه الفعلي من الغاطس (مجموع عملياته هو تحديداً، بدون فاقد)
            // مختلف عن ghattas_share_kwh اللي هو النهائي (يشمل فاقد الغاطس + نصيبه من العمليات غير المنسوبة لحد)
            $table->decimal('ghattas_own_kwh', 12, 3)->default(0)->after('loss_share_kwh');
        });
    }

    public function down(): void
    {
        Schema::table('period_subscriber_summaries', function (Blueprint $table) {
            $table->dropColumn('ghattas_own_kwh');
        });
    }
};
