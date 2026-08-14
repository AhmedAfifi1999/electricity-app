<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodSubscriberDistributionRatio extends Model
{
    protected $fillable = ['billing_period_id', 'subscriber_id', 'ratio_percent'];

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }
}
