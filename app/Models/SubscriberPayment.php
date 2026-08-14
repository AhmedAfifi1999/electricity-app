<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriberPayment extends Model
{
    protected $fillable = ['subscriber_id', 'billing_period_id', 'amount', 'paid_at', 'note'];

    protected $casts = [
        'paid_at' => 'date',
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
