<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    protected $fillable = ['name', 'meter_number', 'is_active'];

    public function meterReadings()
    {
        return $this->hasMany(SubscriberMeterReading::class);
    }

    public function summaries()
    {
        return $this->hasMany(PeriodSubscriberSummary::class);
    }

    public function payments()
    {
        return $this->hasMany(SubscriberPayment::class);
    }
}
