<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class GhattasOperation extends Model
{
    protected $fillable = [
        'billing_period_id', 'operation_at',
        'previous_reading', 'current_reading',
        'image_before_path', 'image_after_path',
        'recorded_by_subscriber_id',
    ];

    protected $casts = [
        'operation_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // ساعة الغاطس ساعة فيزيائية واحدة تُقرأ بالتسلسل عبر الزمن (بغض النظر عن الفترة/الفاتورة).
        // كل عملية جديدة يجب أن تبدأ من حيث انتهت آخر عملية زمنياً قبلها بالضبط.
        static::creating(function (GhattasOperation $operation) {
            $operation->assertContinuity();
        });

        static::updating(function (GhattasOperation $operation) {
            $operation->assertContinuity();
        });
    }

    /**
     * تتحقق أن previous_reading لهذه العملية = current_reading لآخر عملية سابقة لها زمنياً،
     * وأن current_reading لأي عملية لاحقة (إن وُجدت) ستبقى متوافقة معها إذا كانت هذه تعديلاً.
     */
    public function assertContinuity(): void
    {
        // آخر عملية سابقة زمنياً (باستثناء نفسها لو كانت تعديلاً)
        $previousOp = static::query()
            ->where('operation_at', '<', $this->operation_at)
            ->when($this->exists, fn ($q) => $q->where('id', '!=', $this->id))
            ->orderByDesc('operation_at')
            ->first();

        if ($previousOp && $this->differs((float) $previousOp->current_reading, (float) $this->previous_reading)) {
            throw ValidationException::withMessages([
                'previous_reading' => "قراءة \"قبل\" ({$this->previous_reading}) لا تطابق قراءة \"بعد\" آخر عملية "
                    . "سابقة بتاريخ {$previousOp->operation_at} (وهي {$previousOp->current_reading}). "
                    . 'ساعة الغاطس ساعة واحدة متسلسلة ولا يجوز أن تقفز أو ترجع.',
            ]);
        }

        // أول عملية لاحقة زمنياً (لو موجودة) يجب أن تبقى متوافقة مع current_reading الجديدة
        $nextOp = static::query()
            ->where('operation_at', '>', $this->operation_at)
            ->when($this->exists, fn ($q) => $q->where('id', '!=', $this->id))
            ->orderBy('operation_at')
            ->first();

        if ($nextOp && $this->differs((float) $this->current_reading, (float) $nextOp->previous_reading)) {
            throw ValidationException::withMessages([
                'current_reading' => "قراءة \"بعد\" ({$this->current_reading}) لا تطابق قراءة \"قبل\" العملية "
                    . "اللاحقة بتاريخ {$nextOp->operation_at} (وهي {$nextOp->previous_reading}). "
                    . 'يجب تعديل تلك العملية أيضاً أو مراجعة القراءات.',
            ]);
        }
    }

    /** مقارنة رقمين عشريين بسماحية صغيرة جداً لأخطاء التقريب (0.001) */
    protected function differs(float $a, float $b): bool
    {
        return abs($a - $b) > 0.0005;
    }

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(Subscriber::class, 'recorded_by_subscriber_id');
    }

    /** استهلاك هذه العملية بمفردها */
    public function getConsumptionAttribute(): float
    {
        return (float) $this->current_reading - (float) $this->previous_reading;
    }
}
