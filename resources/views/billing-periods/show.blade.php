@extends('layouts.app')

@section('title', 'تفاصيل الفاتورة — عداد الحي')

@section('content')
@php
    $mainConsumption = (float) $period->main_current_reading - (float) $period->main_previous_reading;
    $badge = match($period->status) {
        'draft' => ['badge-draft', 'مسودة'],
        'calculated' => ['badge-calculated', 'محسوبة'],
        'closed' => ['badge-closed', 'مغلقة'],
        default => ['badge-draft', $period->status],
    };
@endphp

<div class="page-header">
    <div>
        <h1>
            فاتورة {{ \Carbon\Carbon::parse($period->period_start)->format('Y-m-d') }}
            → {{ \Carbon\Carbon::parse($period->period_end)->format('Y-m-d') }}
            <span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span>
        </h1>
        <p>سعر الكيلوواط: {{ number_format($period->price_per_kwh, 4) }} | إجمالي استهلاك الرئيسية: {{ number_format($mainConsumption, 3) }} ك.و</p>
    </div>
    <a href="{{ route('dashboard') }}" class="btn btn-ghost">← كل الفواتير</a>
    <form method="POST" action="{{ route('billing-periods.destroy', $period) }}"
          onsubmit="return confirm('متأكد إنك بدك تحذف هذه الفاتورة نهائياً؟\n\nرح تنحذف: كل القراءات المنزلية، النتائج المحسوبة، الدفعات المسجَّلة، نسب التوزيع، وكل عمليات الغاطس المرتبطة بها (حذف فعلي، مش فك ربط).\n\n⚠️ هذا ممكن يكسر تسلسل قراءات الغاطس لو فيه عمليات بفواتير تانية مبنية على قراءات هذه الفاتورة.\n\nهذا الإجراء لا يمكن التراجع عنه.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-ghost" style="color:var(--danger); border-color:#f0cac5;">🗑 حذف الفاتورة</button>
    </form>
</div>

{{-- ================= ملخص الفاقد اللحظي (معاينة) ================= --}}
<div class="stat-row">
    <div class="stat">
        <div class="stat-label">الساعة الرئيسية</div>
        <div class="stat-value">{{ number_format($preview['main_consumption'], 3) }}</div>
    </div>
    <div class="stat">
        <div class="stat-label">مجموع المنزلي</div>
        <div class="stat-value">{{ number_format($preview['total_home_consumption'], 3) }}</div>
    </div>
    <div class="stat">
        <div class="stat-label">الغاطس</div>
        <div class="stat-value">{{ number_format($preview['total_ghattas_consumption'], 3) }}</div>
    </div>
    <div class="stat" style="background: {{ abs($preview['loss']) > 0.01 ? '#fdf3e5' : 'var(--success-bg)' }};">
        <div class="stat-label" style="color:{{ abs($preview['loss']) > 0.01 ? '#8a5b12' : 'var(--success)' }};">الفاقد الحالي</div>
        <div class="stat-value" style="color:{{ abs($preview['loss']) > 0.01 ? '#8a5b12' : 'var(--success)' }};">{{ number_format($preview['loss'], 3) }}</div>
    </div>
</div>

{{-- ================= 1) قراءات الساعات المنزلية ================= --}}
<div class="card">
    <h2><span class="eyebrow">1</span> قراءات الساعات المنزلية لكل مشترك</h2>

    @if ($subscribers->isEmpty())
        <p style="color:var(--text-muted);">
            لا يوجد مشتركون بعد. <a href="{{ route('subscribers.index') }}">أضفهم من هنا أولاً</a>.
        </p>
    @else
        {{-- فورم منفصل خفي لكل صف (بدل تعشيش <form> جوا <tr>، وهو غير صالح بـ HTML) --}}
        @foreach ($subscribers as $subscriber)
            <form id="hr-form-{{ $subscriber->id }}" method="POST"
                  action="{{ route('billing-periods.home-readings.store', $period) }}">
                @csrf
                <input type="hidden" name="subscriber_id" value="{{ $subscriber->id }}">
            </form>
        @endforeach

        <table>
            <thead>
                <tr>
                    <th>المشترك</th>
                    <th>القراءة قبل</th>
                    <th>القراءة بعد</th>
                    <th>الاستهلاك</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($subscribers as $subscriber)
                    @php $reading = $readingsBySubscriber->get($subscriber->id); @endphp
                    <tr>
                        <td style="white-space:nowrap;">{{ $subscriber->name }}</td>
                        <td>
                            <input type="number" step="0.001" name="previous_reading" required
                                   form="hr-form-{{ $subscriber->id }}"
                                   style="width:110px;" value="{{ $reading->previous_reading ?? '' }}">
                        </td>
                        <td>
                            <input type="number" step="0.001" name="current_reading" required
                                   form="hr-form-{{ $subscriber->id }}"
                                   style="width:110px;" value="{{ $reading->current_reading ?? '' }}">
                        </td>
                        <td class="num">
                            {{ $reading ? number_format($reading->current_reading - $reading->previous_reading, 3) : '—' }}
                        </td>
                        <td>
                            <button type="submit" form="hr-form-{{ $subscriber->id }}" class="btn btn-ghost btn-sm">
                                {{ $reading ? 'تحديث' : 'حفظ' }}
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

{{-- ================= 2) عمليات الغاطس ================= --}}
<div class="card">
    <h2><span class="eyebrow">2</span> عمليات الغاطس المرتبطة بهذه الفاتورة</h2>
    <p style="color:var(--text-muted); font-size:13px; margin-top:-8px;">
        كل عملية تُحسب على صاحبها اللي سواها (عمود "منسوبة لـ"). العمليات بدون نسبة توزّع
        على الكل حسب نسبة استهلاكهم من الغاطس.
    </p>

    @if ($period->ghattasOperations->isEmpty())
        <p style="color:var(--text-muted);">لا توجد عمليات غاطس مرتبطة بهذه الفاتورة بعد.</p>
    @else
        <table style="margin-bottom:18px;">
            <thead>
                <tr><th>التاريخ</th><th>قبل</th><th>بعد</th><th>الاستهلاك</th><th>منسوبة لـ</th></tr>
            </thead>
            <tbody>
                @foreach ($period->ghattasOperations->sortBy('operation_at') as $op)
                    <tr>
                        <td>{{ $op->operation_at->format('Y-m-d H:i') }}</td>
                        <td class="num">{{ number_format($op->previous_reading, 3) }}</td>
                        <td class="num">{{ number_format($op->current_reading, 3) }}</td>
                        <td class="num">{{ number_format($op->consumption, 3) }}</td>
                        <td>
                            @if ($op->recorded_by_subscriber_id)
                                {{ $op->recordedBy->name ?? '—' }}
                            @else
                                <span class="badge badge-draft">بدون نسبة</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($unlinkedGhattas->isNotEmpty())
        <p style="font-size:13px; font-weight:700; margin-bottom:8px;">
            عمليات غاطس مسجّلة بتاريخ ضمن هذه الفترة وغير مربوطة بعد:
        </p>
        @foreach ($unlinkedGhattas as $op)
            <form method="POST" action="{{ route('billing-periods.link-ghattas', $period) }}" style="display:inline-flex; align-items:center; gap:8px; margin-bottom:8px; margin-left:8px;">
                @csrf
                <input type="hidden" name="ghattas_operation_id" value="{{ $op->id }}">
                <span class="badge badge-draft">
                    {{ $op->operation_at->format('m-d H:i') }}: {{ number_format($op->previous_reading, 3) }} → {{ number_format($op->current_reading, 3) }}
                </span>
                <button type="submit" class="btn btn-ghost btn-sm">اربطها بهذه الفاتورة</button>
            </form>
        @endforeach
    @endif

    <p style="margin-top:14px;">
        <a href="{{ route('ghattas.index') }}" class="btn btn-accent btn-sm">+ تسجيل عملية غاطس جديدة</a>
    </p>
</div>

{{-- ================= 3) توزيع الفاقد ================= --}}
<div class="card">
    <h2><span class="eyebrow">3</span> توزيع الفاقد ({{ number_format($preview['loss'], 3) }} ك.و)</h2>
    <form method="POST" action="{{ route('billing-periods.settings', $period) }}" id="settings-form">
        @csrf
        <div class="form-grid" style="margin-bottom:8px;">
            <div class="field">
                <label for="loss_to_home_kwh">نصيب المنزلي من الفاقد</label>
                <input type="number" step="0.001" name="loss_to_home_kwh" id="loss_to_home_kwh"
                       value="{{ old('loss_to_home_kwh', $period->loss_to_home_kwh) }}" placeholder="الباقي">
            </div>
            <div class="field">
                <label for="loss_to_ghattas_kwh">نصيب الغاطس من الفاقد</label>
                <input type="number" step="0.001" name="loss_to_ghattas_kwh" id="loss_to_ghattas_kwh"
                       value="{{ old('loss_to_ghattas_kwh', $period->loss_to_ghattas_kwh) }}" placeholder="الباقي">
            </div>
            <div class="field">
                <label for="distribution_mode">طريقة التوزيع على المشتركين</label>
                <select name="distribution_mode" id="distribution_mode">
                    <option value="auto" {{ $period->distribution_mode === 'auto' ? 'selected' : '' }}>تلقائي (حسب نسبة استهلاك كل مشترك)</option>
                    <option value="manual" {{ $period->distribution_mode === 'manual' ? 'selected' : '' }}>يدوي (نسب محددة لكل مشترك)</option>
                </select>
            </div>
        </div>
        <p style="color:var(--text-muted); font-size:13px; margin:0 0 10px;">
            اكتب رقم لواحد منهم بس والباقي بيروح للتاني تلقائياً. لو تركت الاتنين فاضيين = كل الفاقد عالغاطس.
        </p>
        <div style="font-size:13px; margin-bottom:12px;">
            <strong>التوزيع المحفوظ حالياً:</strong>
            منزلي <span class="num">{{ number_format($preview['loss_to_home'], 3) }}</span>
            + غاطس <span class="num">{{ number_format($preview['loss_to_ghattas'], 3) }}</span> ك.و
            @if ($preview['split_error'])
                <div style="color:var(--danger); margin-top:6px;">⚠️ {{ $preview['split_error'] }}</div>
            @endif
        </div>
        <button type="submit" class="btn btn-ghost">حفظ إعدادات التوزيع</button>
        @if ($period->status === 'calculated')
            <span style="color:var(--text-muted); font-size:12px; margin-right:8px;">(بعد الحفظ بتنعاد حسبة الفاتورة تلقائياً)</span>
        @endif
    </form>
</div>

{{-- ================= 4) احسب الفاتورة ================= --}}
<div class="card" style="text-align:center; background: var(--primary-light); border-color: var(--primary);">
    {{-- الزر مربوط بفورم الإعدادات (form=) فبيبعت حقول الفاقد المكتوبة قدامك ويحفظها قبل ما يحسب --}}
    <button type="submit" form="settings-form" formaction="{{ route('billing-periods.run-calculate', $period) }}"
            class="btn btn-primary" style="font-size:16px; padding:14px 32px;">
        🧮 احسب الفاتورة الآن
    </button>
    <p style="color:var(--text-muted); font-size:12px; margin:10px 0 0;">
        بيحفظ توزيع الفاقد المكتوب بالقسم 3 قبل ما يحسب، فما في داعي تضغط "حفظ" لحاله.
    </p>
</div>

{{-- ================= 5) النتيجة النهائية + الدفعات ================= --}}
@if ($period->summaries->isNotEmpty())
@php
    // تحقق تلقائي: هل مجموع كل مبالغ المشتركين يساوي (استهلاك الرئيسية × السعر)؟
    $expectedTotalAmount = $mainConsumption * $period->price_per_kwh;
    $actualTotalAmount = $period->summaries->sum('total_cost');
    $amountDiff = round($actualTotalAmount - $expectedTotalAmount, 3);
    $isBalanced = abs($amountDiff) <= 0.01;
@endphp

<div class="card" style="{{ $isBalanced ? 'background: var(--success-bg); border-color:#c9e9d7;' : 'background: var(--danger-bg); border-color:#f0cac5;' }}">
    <h2 style="margin:0 0 8px;">
        {{ $isBalanced ? '✅ التحقق: الحساب مضبوط' : '⚠️ تنبيه: فيه فرق بالحساب' }}
    </h2>
    <div class="stat-row">
        <div class="stat" style="background:#fff;">
            <div class="stat-label">قيمة الفاتورة المتوقعة</div>
            <div class="stat-value">{{ number_format($expectedTotalAmount, 3) }}</div>
            <div style="font-size:11px; color:var(--text-muted);">
                {{ number_format($mainConsumption, 3) }} ك.و × {{ number_format($period->price_per_kwh, 4) }}
            </div>
        </div>
        <div class="stat" style="background:#fff;">
            <div class="stat-label">مجموع مبالغ المشتركين فعلياً</div>
            <div class="stat-value">{{ number_format($actualTotalAmount, 3) }}</div>
        </div>
        <div class="stat" style="background:#fff;">
            <div class="stat-label">{{ $isBalanced ? 'الفرق' : 'العجز/الزيادة' }}</div>
            <div class="stat-value" style="color:{{ $isBalanced ? 'var(--success)' : 'var(--danger)' }};">
                {{ number_format($amountDiff, 3) }}
            </div>
        </div>
    </div>
    @unless ($isBalanced)
        <p style="font-size:13px; color:var(--danger); margin:10px 0 0;">
            المفروض يكون الفرق صفر دايماً. لو ظهر فرق، راجع: هل كل المشتركين عندهم قراءات
            مدخلة؟ هل توزيع الفاقد (قسم 3) يطابق الفاقد الفعلي؟ هل فيه عمليات غاطس مش مربوطة بالفاتورة؟
        </p>
    @endunless
</div>

<div class="card" style="padding:0;">
    <div style="padding:22px 22px 0; display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
        <div>
            <h2 style="margin:0;">النتيجة النهائية لكل مشترك</h2>
            <p style="color:var(--text-muted); font-size:13px; margin:6px 0 0;">
                كل عمود "شامل الفاقد" = الاستهلاك الأصلي + نصيب هذا المشترك من فرق العداد (الفاقد) المخصص له.
            </p>
        </div>
        @php
            $unpaidCount = $period->summaries->filter(fn ($s) => ($s->total_cost - $s->amount_paid) > 0.0005)->count();
        @endphp
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            @if ($unpaidCount > 0)
                <form method="POST" action="{{ route('billing-periods.pay-all', $period) }}"
                      onsubmit="return confirm('رح يتسجّل دفع كامل المتبقي من هذه الفاتورة لـ {{ $unpaidCount }} مشترك.\n\nتأكد إنهم فعلاً دفعوا. كمّل؟');">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-sm" style="white-space:nowrap;">✅ تم دفع الكل</button>
                </form>
            @else
                <span class="badge badge-credit">✅ الكل مسدَّد</span>
            @endif
            <a href="{{ route('billing-periods.share', $period) }}" target="_blank" class="btn btn-accent btn-sm" style="white-space:nowrap;">
                📷 تصدير كصورة للمشتركين
            </a>
        </div>
    </div>
    <table style="margin-top:12px;">
        <thead>
            <tr>
                <th>المشترك</th>
                <th>القراءة المنزلية <small>(قبل → بعد)</small></th>
                <th>الاستهلاك المنزلي <small>(شامل الفاقد)</small></th>
                <th>استهلاك الغاطس <small>(شامل الفاقد)</small></th>
                <th>الاستهلاك الكلي</th>
                <th>المبلغ المطلوب</th>
                <th>رصيد سابق</th>
                <th>المدفوع</th>
                <th>الرصيد</th>
                <th>تسجيل دفعة</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($period->summaries as $summary)
                @php
                    $homeTotal = $summary->home_consumption_kwh + $summary->loss_share_kwh;
                    // نصيب المشترك من فاقد/عمليات الغاطس غير المنسوبة = الإجمالي - عملياته الخاصة (المخزّنة فعلياً)
                    $ghattasExtraShare = $summary->ghattas_share_kwh - $summary->ghattas_own_kwh;
                    $rawReading = $readingsBySubscriber->get($summary->subscriber_id);
                @endphp
                <tr>
                    <td style="white-space:nowrap;">{{ $summary->subscriber->name }}</td>

                    <td class="num">
                        @if ($rawReading)
                            {{ number_format($rawReading->previous_reading, 3) }} → {{ number_format($rawReading->current_reading, 3) }}
                        @else
                            —
                        @endif
                    </td>

                    <td class="num">
                        <strong>{{ number_format($homeTotal, 3) }}</strong>
                        <div style="font-size:11px; color:var(--text-muted);">
                            {{ number_format($summary->home_consumption_kwh, 3) }} منزلي
                            + {{ number_format($summary->loss_share_kwh, 3) }} فاقد
                        </div>
                    </td>

                    <td class="num">
                        <strong>{{ number_format($summary->ghattas_share_kwh, 3) }}</strong>
                        <div style="font-size:11px; color:var(--text-muted);">
                            {{ number_format($summary->ghattas_own_kwh, 3) }} عملياته هو
                            + {{ number_format($ghattasExtraShare, 3) }} فاقد/غير منسوب
                        </div>
                    </td>

                    <td class="num"><strong>{{ number_format($summary->total_consumption_kwh, 3) }}</strong>
                        <div style="font-size:11px; color:var(--text-muted);">منزلي+غاطس (شامل الفاقد)</div>
                    </td>

                    <td class="num">
                        <strong>{{ number_format($summary->total_cost, 3) }}</strong>
                        <div style="font-size:11px; color:var(--text-muted);">
                            {{ number_format($summary->total_consumption_kwh, 3) }} × {{ number_format($summary->price_per_kwh, 4) }}
                        </div>
                    </td>

                    <td class="num">{{ number_format($summary->balance_before, 3) }}</td>
                    <td class="num">{{ number_format($summary->amount_paid, 3) }}</td>
                    <td class="num">
                        @php
                            $bal = $summary->balance_after;
                            $balBadge = $bal < -0.001 ? 'badge-owe' : ($bal > 0.001 ? 'badge-credit' : 'badge-even');
                            $balLabel = $bal < -0.001 ? 'عليه' : ($bal > 0.001 ? 'له' : 'مسدَّد');
                        @endphp
                        <span class="badge {{ $balBadge }}">{{ $balLabel }} {{ number_format(abs($bal), 3) }}</span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('billing-periods.record-payment', $period) }}" style="display:flex; gap:6px; align-items:center;">
                            @csrf
                            <input type="hidden" name="subscriber_id" value="{{ $summary->subscriber_id }}">
                            <input type="hidden" name="paid_at" value="{{ now()->format('Y-m-d') }}">
                            <input type="number" step="0.001" name="amount" placeholder="المبلغ" required style="width:90px;">
                            <button type="submit" class="btn btn-primary btn-sm">دفع</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@else
<div class="card empty-state">
    اضغط "احسب الفاتورة الآن" أعلاه بعد إدخال كل القراءات لعرض النتيجة النهائية لكل مشترك.
</div>
@endif
@endsection
