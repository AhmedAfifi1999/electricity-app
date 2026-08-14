<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceHistory extends Model
{
    protected $fillable = ['price_per_kwh', 'effective_from', 'effective_to', 'note'];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    /**
     * إرجاع السعر الساري في تاريخ معيّن
     */
    public static function priceOn(\DateTimeInterface|string $date): ?self
    {
        $date = \Illuminate\Support\Carbon::parse($date)->toDateString();

        return static::query()
            ->where('effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
            })
            ->orderByDesc('effective_from')
            ->first();
    }
}
