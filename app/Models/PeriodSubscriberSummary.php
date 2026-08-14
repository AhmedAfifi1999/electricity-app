<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodSubscriberSummary extends Model
{
    protected $fillable = [
        'billing_period_id', 'subscriber_id',
        'home_consumption_kwh', 'loss_share_kwh', 'ghattas_own_kwh', 'ghattas_share_kwh',
        'total_consumption_kwh', 'price_per_kwh', 'total_cost',
        'balance_before', 'amount_paid', 'balance_after',
    ];

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }
}
