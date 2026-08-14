<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingPeriod extends Model
{
    protected $fillable = [
        'period_start', 'period_end',
        'main_previous_reading', 'main_current_reading',
        'loss_to_home_kwh', 'loss_to_ghattas_kwh', 'price_per_kwh',
        'distribution_mode', 'status',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function subscriberReadings()
    {
        return $this->hasMany(SubscriberMeterReading::class);
    }

    public function ghattasOperations()
    {
        return $this->hasMany(GhattasOperation::class);
    }

    public function summaries()
    {
        return $this->hasMany(PeriodSubscriberSummary::class);
    }

    public function distributionRatios()
    {
        return $this->hasMany(PeriodSubscriberDistributionRatio::class);
    }

    /** استهلاك الساعة الرئيسية لهذه الفترة */
    public function getMainConsumptionAttribute(): float
    {
        return (float) $this->main_current_reading - (float) $this->main_previous_reading;
    }
}
