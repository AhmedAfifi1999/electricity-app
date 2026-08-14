<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            // auto = توزيع الفاقد والغاطس تلقائياً حسب نسبة استهلاك كل مشترك
            // manual = المسؤول يحدد نسبة كل مشترك بنفسه يدوياً
            $table->enum('distribution_mode', ['auto', 'manual'])
                ->default('auto')
                ->after('loss_to_ghattas_kwh');
        });
    }

    public function down(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            $table->dropColumn('distribution_mode');
        });
    }
};
