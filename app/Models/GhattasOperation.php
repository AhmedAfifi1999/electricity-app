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
        // ساعة الغاطس ساعة فيزيائية واحدة، وقراءاتها بطبيعتها بس بتزيد أبداً.
        // كل عملية جديدة يجب أن تبدأ من حيث انتهت أعلى قراءة مسجّلة لغاية الآن —
        // بالاعتماد على قيمة القراءة نفسها، مش على التاريخ المُدخل (اللي ممكن يكون فيه خطأ كتابة).
        static::creating(function (GhattasOperation $operation) {
            $operation->assertRecordedBySubscriber();
            $operation->assertContinuity();
        });

        static::updating(function (GhattasOperation $operation) {
            $operation->assertRecordedBySubscriber();
            $operation->assertContinuity();
        });
    }

    /**
     * قراءة الغاطس يجب تكون مربوطة بمشترك محدد دايماً (مش عامة/بلا صاحب) —
     * كل عملية تُحسب على صاحبها اللي سواها فعلياً، ما بتتوزع كاستهلاك مشترك بين الكل.
     */
    public function assertRecordedBySubscriber(): void
    {
        if (empty($this->recorded_by_subscriber_id)) {
            throw ValidationException::withMessages([
                'recorded_by_subscriber_id' => 'قراءة الغاطس يجب ربطها بمشترك محدد. ما بينفع تكون عامة بدون صاحب.',
            ]);
        }
    }

    /**
     * تتحقق أن previous_reading لهذه العملية = أعلى current_reading مسجَّل بكل عمليات
     * الغاطس لغاية الآن (باستثناء هذه العملية نفسها لو كانت تعديلاً).
     *
     * ليش بالقيمة مش بالتاريخ؟ لأن العداد الفيزيائي بطبيعته بس بيزيد أبداً، فأعلى رقم
     * "بعد" مسجّل هو فعلياً آخر حالة حقيقية للعداد — بغض النظر شو التاريخ المكتوب على
     * العملية (التاريخ ممكن يكون فيه خطأ كتابة/سنة غلط، بس الرقم نفسه أوثق مرجع).
     */
    public function assertContinuity(): void
    {
        $maxReading = static::query()
            ->when($this->exists, fn ($q) => $q->where('id', '!=', $this->id))
            ->max('current_reading');

        if ($maxReading !== null && $this->differs((float) $maxReading, (float) $this->previous_reading)) {
            throw ValidationException::withMessages([
                'previous_reading' => "قراءة \"قبل\" ({$this->previous_reading}) لا تطابق أعلى قراءة \"بعد\" "
                    . "مسجّلة بالنظام لغاية الآن (وهي {$maxReading}). ساعة الغاطس ساعة واحدة متسلسلة، "
                    . 'ولازم كل عملية جديدة تبدأ من هذا الرقم بالضبط، بغض النظر عن التاريخ المُدخل.',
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
