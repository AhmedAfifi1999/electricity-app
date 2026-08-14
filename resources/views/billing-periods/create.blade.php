@extends('layouts.app')

@section('title', 'فاتورة جديدة — عداد الحي')

@section('content')
<div class="page-header">
    <div>
        <h1>إنشاء فاتورة جديدة</h1>
        <p>حدّد فترة القراءة، قراءة الساعة الرئيسية قبل وبعد، وسعر الكيلوواط لهذه الفاتورة.</p>
    </div>
</div>

<div class="card">
    <form method="POST" action="{{ route('billing-periods.store') }}">
        @csrf

        <h2><span class="eyebrow">1</span> فترة القراءة</h2>
        <div class="form-grid" style="margin-bottom: 24px;">
            <div class="field">
                <label for="period_start">بداية الفترة</label>
                <input type="date" name="period_start" id="period_start" required
                       value="{{ old('period_start', $lastPeriod?->period_end ?? now()->subWeek()->format('Y-m-d')) }}">
            </div>
            <div class="field">
                <label for="period_end">نهاية الفترة</label>
                <input type="date" name="period_end" id="period_end" required
                       value="{{ old('period_end', now()->format('Y-m-d')) }}">
            </div>
        </div>

        <h2><span class="eyebrow">2</span> قراءة الساعة الرئيسية</h2>
        @if ($lastPeriod)
            <p style="color:var(--text-muted); font-size:13px; margin-top:-8px;">
                آخر قراءة "حالية" مسجّلة كانت <strong>{{ number_format($lastPeriod->main_current_reading, 3) }}</strong>
                بفاتورة {{ \Carbon\Carbon::parse($lastPeriod->period_end)->format('Y-m-d') }} — عادة "القراءة السابقة" هون لازم تساويها.
            </p>
        @endif
        <div class="meter-pair" style="max-width: 460px; margin-bottom: 24px;">
            <div class="meter-field">
                <span class="meter-label">القراءة قبل</span>
                <input type="number" step="0.001" name="main_previous_reading" class="meter-input" required
                       value="{{ old('main_previous_reading', $lastPeriod?->main_current_reading) }}">
                <span class="meter-unit">ك.و</span>
            </div>
            <div class="arrow">←</div>
            <div class="meter-field">
                <span class="meter-label">القراءة بعد</span>
                <input type="number" step="0.001" name="main_current_reading" class="meter-input" required
                       value="{{ old('main_current_reading') }}">
                <span class="meter-unit">ك.و</span>
            </div>
        </div>

        <h2><span class="eyebrow">3</span> المبلغ (سعر الكيلوواط)</h2>
        <div class="form-grid" style="margin-bottom: 8px; max-width:300px;">
            <div class="field">
                <label for="price_per_kwh">سعر الكيلوواط لهذه الفاتورة</label>
                <input type="number" step="0.0001" name="price_per_kwh" id="price_per_kwh" required
                       placeholder="مثال: 0.55" value="{{ old('price_per_kwh') }}">
            </div>
        </div>

        <hr class="sep">

        <button type="submit" class="btn btn-primary">إنشاء الفاتورة والمتابعة →</button>
        <p style="color:var(--text-muted); font-size:13px; margin-top:12px;">
            بعد الإنشاء رح توصل لصفحة الفاتورة، وفيها تقدر تدخل قراءات الساعات المنزلية لكل
            مشترك، تربط عمليات الغاطس، تحدد توزيع الفاقد، وتحسب النتيجة النهائية.
        </p>
    </form>
</div>
@endsection
