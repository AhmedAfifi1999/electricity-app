@extends('layouts.app')

@section('title', 'الفواتير — عداد الحي')

@section('content')
<div class="page-header">
    <div>
        <h1>الفواتير</h1>
        <p>كل فترات القراءة (الفواتير) المسجّلة، الأحدث أولاً.</p>
    </div>
    <a href="{{ route('billing-periods.create') }}" class="btn btn-primary">+ فاتورة جديدة</a>
</div>

<div class="card" style="padding:0;">
    @if ($periods->isEmpty())
        <div class="empty-state">
            <p>لا توجد أي فواتير بعد.</p>
            <a href="{{ route('billing-periods.create') }}" class="btn btn-primary">أنشئ أول فاتورة</a>
        </div>
    @else
        <table>
            <thead>
                <tr>
                    <th>الفترة</th>
                    <th>استهلاك الرئيسية</th>
                    <th>القراءات المُدخلة</th>
                    <th>عمليات الغاطس</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($periods as $period)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($period->period_start)->format('Y-m-d') }} → {{ \Carbon\Carbon::parse($period->period_end)->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($period->main_consumption, 3) }} ك.و</td>
                        <td>{{ $period->subscriber_readings_count }} مشترك</td>
                        <td>{{ $period->ghattas_operations_count }} عملية</td>
                        <td>
                            @php
                                $badge = match($period->status) {
                                    'draft' => ['badge-draft', 'مسودة'],
                                    'calculated' => ['badge-calculated', 'محسوبة'],
                                    'closed' => ['badge-closed', 'مغلقة'],
                                    default => ['badge-draft', $period->status],
                                };
                            @endphp
                            <span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span>
                        </td>
                        <td>
                            <a href="{{ route('billing-periods.show', $period) }}" class="btn btn-ghost btn-sm">فتح ←</a>
                            <form method="POST" action="{{ route('billing-periods.destroy', $period) }}" style="display:inline;"
                                  onsubmit="return confirm('متأكد إنك بدك تحذف هذه الفاتورة نهائياً؟\n\nرح تنحذف: كل القراءات المنزلية، النتائج المحسوبة، الدفعات المسجَّلة، نسب التوزيع، وكل عمليات الغاطس المرتبطة بها (حذف فعلي، مش فك ربط).\n\n⚠️ هذا ممكن يكسر تسلسل قراءات الغاطس لو فيه عمليات بفواتير تانية مبنية على قراءات هذه الفاتورة.\n\nهذا الإجراء لا يمكن التراجع عنه.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--danger); border-color:#f0cac5;">🗑</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
