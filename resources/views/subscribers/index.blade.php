@extends('layouts.app')

@section('title', 'المشتركون — عداد الحي')

@section('content')
<div class="page-header">
    <div>
        <h1>المشتركون</h1>
        <p>كل المشتركين المسجّلين، ولكل واحد ساعته المنزلية الخاصة.</p>
    </div>
</div>

<div class="card">
    <h2><span class="eyebrow">إضافة</span> مشترك جديد</h2>
    <form method="POST" action="{{ route('subscribers.store') }}">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="name">اسم المشترك</label>
                <input type="text" name="name" id="name" required placeholder="مثال: أحمد">
            </div>
            <div class="field">
                <label for="meter_number">رقم الساعة <small>(اختياري)</small></label>
                <input type="text" name="meter_number" id="meter_number" placeholder="مثال: M-102">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">إضافة المشترك</button>
    </form>
</div>

<div class="card" style="padding:0;">
    @if ($subscribers->isEmpty())
        <div class="empty-state">لا يوجد مشتركون بعد. أضف أول واحد من الفورم أعلاه.</div>
    @else
        <table>
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>رقم الساعة</th>
                    <th>عدد القراءات المسجّلة</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($subscribers as $subscriber)
                    <tr>
                        <td>{{ $subscriber->name }}</td>
                        <td class="num">{{ $subscriber->meter_number ?? '—' }}</td>
                        <td>{{ $subscriber->meter_readings_count }}</td>
                        <td>
                            <span class="badge {{ $subscriber->is_active ? 'badge-credit' : 'badge-draft' }}">
                                {{ $subscriber->is_active ? 'فعّال' : 'غير فعّال' }}
                            </span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('subscribers.toggle-active', $subscriber) }}">
                                @csrf
                                <button type="submit" class="btn btn-ghost btn-sm">
                                    {{ $subscriber->is_active ? 'تعطيل' : 'تفعيل' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
