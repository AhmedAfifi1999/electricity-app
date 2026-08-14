<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriberMeterReading extends Model
{
    protected $fillable = [
        'billing_period_id', 'subscriber_id',
        'previous_reading', 'current_reading',
        'image_before_path', 'image_after_path',
    ];

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    /** استهلاك هذا المشترك المنزلي بهذه الفترة */
    public function getConsumptionAttribute(): float
    {
        return (float) $this->current_reading - (float) $this->previous_reading;
    }
}
