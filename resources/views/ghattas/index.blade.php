@extends('layouts.app')

@section('title', 'الغاطس — عداد الحي')

@section('content')
<div class="page-header">
    <div>
        <h1>ساعة الغاطس</h1>
        <p>ساعة واحدة فيزيائياً تُقرأ بالتتابع. كل عملية جديدة يجب أن تبدأ من حيث انتهت آخر عملية بالضبط.</p>
    </div>
</div>

@if ($lastReading !== null)
    <div class="stat-row">
        <div class="stat">
            <div class="stat-label">آخر قراءة مسجّلة</div>
            <div class="stat-value">{{ number_format($lastReading, 3) }}</div>
        </div>
    </div>
@endif

<div class="card">
    <h2><span class="eyebrow">إضافة</span> عملية تعبئة جديدة</h2>
    <form method="POST" action="{{ route('ghattas.store') }}">
        @csrf
        <div class="form-grid" style="margin-bottom:16px;">
            <div class="field">
                <label for="operation_at">تاريخ ووقت التعبئة</label>
                <input type="datetime-local" name="operation_at" id="operation_at" required value="{{ now()->format('Y-m-d\TH:i') }}">
            </div>
            <div class="field">
                <label for="billing_period_id">الفاتورة <small>(اختياري - تقدر تربطها لاحقاً)</small></label>
                <select name="billing_period_id" id="billing_period_id">
                    <option value="">— بدون ربط الآن —</option>
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}">
                            {{ \Carbon\Carbon::parse($p->period_start)->format('Y-m-d') }} → {{ \Carbon\Carbon::parse($p->period_end)->format('Y-m-d') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="recorded_by_subscriber_id">مين عبّى (هاد اللي بتُحسب عليه هذي الكمية) <small>(مهم!)</small></label>
                <select name="recorded_by_subscriber_id" id="recorded_by_subscriber_id">
                    <option value="">— بدون نسبة (تتوزع على الكل حسب استهلاك الغاطس) —</option>
                    @foreach ($subscribers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="meter-pair" style="max-width:420px;">
            <div class="meter-field">
                <span class="meter-label">القراءة قبل</span>
                <input type="number" step="0.001" name="previous_reading" class="meter-input" required
                       value="{{ old('previous_reading', $lastReading) }}">
                <span class="meter-unit">ك.و</span>
            </div>
            <div class="arrow">←</div>
            <div class="meter-field">
                <span class="meter-label">القراءة بعد</span>
                <input type="number" step="0.001" name="current_reading" class="meter-input" required>
                <span class="meter-unit">ك.و</span>
            </div>
        </div>

        <div style="margin-top:18px;">
            <button type="submit" class="btn btn-primary">حفظ العملية</button>
        </div>
    </form>
</div>

<div class="card" style="padding:0;">
    <div style="padding:22px 22px 0;">
        <h2 style="margin:0;">سجل عمليات الغاطس (الأحدث أولاً)</h2>
    </div>
    @if ($operations->isEmpty())
        <div class="empty-state">لا توجد عمليات مسجّلة بعد.</div>
    @else
        <table style="margin-top:12px;">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>قبل</th>
                    <th>بعد</th>
                    <th>الاستهلاك</th>
                    <th>الفاتورة المرتبطة</th>
                    <th>منسوبة لـ</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($operations as $op)
                    <tr>
                        <td>{{ $op->operation_at->format('Y-m-d H:i') }}</td>
                        <td class="num">{{ number_format($op->previous_reading, 3) }}</td>
                        <td class="num">{{ number_format($op->current_reading, 3) }}</td>
                        <td class="num">{{ number_format($op->consumption, 3) }}</td>
                        <td>
                            @if ($op->billingPeriod)
                                <a href="{{ route('billing-periods.show', $op->billingPeriod) }}">
                                    {{ \Carbon\Carbon::parse($op->billingPeriod->period_start)->format('m-d') }} → {{ \Carbon\Carbon::parse($op->billingPeriod->period_end)->format('m-d') }}
                                </a>
                            @else
                                <span class="badge badge-draft">غير مربوطة</span>
                            @endif
                        </td>
                        <td>{{ $op->recordedBy->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
