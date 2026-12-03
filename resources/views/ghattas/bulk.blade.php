@extends('layouts.app')

@section('title', 'إضافة جماعية للغاطس — عداد الحي')

@section('content')
<div class="page-header">
    <div>
        <h1>إضافة جماعية لقراءات الغاطس (نسخ / لصق)</h1>
        <p>الصق الجدول كامل من Excel أو Google Sheets، والنظام يقرأ كل سطر ويطابق اسم المشترك تلقائياً.</p>
    </div>
    <a href="{{ route('ghattas.index') }}" class="btn btn-ghost">← الإضافة اليدوية العادية</a>
</div>

@if ($lastReading !== null)
    <div class="stat-row">
        <div class="stat">
            <div class="stat-label">أعلى قراءة مسجّلة بالنظام حالياً (نقطة انطلاق أول صف بالدفعة)</div>
            <div class="stat-value">{{ number_format($lastReading, 3) }}</div>
        </div>
    </div>
@endif

<div class="card">
    <h2><span class="eyebrow">1</span> إعدادات عامة للدفعة</h2>
    <div class="form-grid">
        <div class="field">
            <label for="billing_period_id">الفاتورة <small>(اختياري لكل الصفوف دفعة وحدة)</small></label>
            <select id="billing_period_id">
                <option value="">— بدون ربط الآن —</option>
                @foreach ($periods as $p)
                    <option value="{{ $p->id }}">
                        {{ \Carbon\Carbon::parse($p->period_start)->format('Y-m-d') }} → {{ \Carbon\Carbon::parse($p->period_end)->format('Y-m-d') }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="default_year">السنة <small>(لو التواريخ الملصوقة بصيغة يوم/شهر بدون سنة)</small></label>
            <input type="number" id="default_year" value="{{ now()->year }}" min="2000" max="2100">
        </div>
    </div>

    <h2 style="margin-top:20px;"><span class="eyebrow">2</span> ترتيب الأعمدة بالجدول اللي رح تلصقه</h2>
    <p style="color:var(--text-muted); font-size:13px; margin-top:-8px;">
        حدد كل عمود شو بيمثّل بنفس ترتيبه بجدولك. أي عمود مش محتاجه (زي اسم اليوم:
        الاثنين، الثلاثاء...) اختار له "تجاهل". الإعداد الافتراضي مطابق للترتيب:
        اسم المشترك، القراءة قبل، القراءة بعد، اسم اليوم، التاريخ — وبيتحفّظ تلقائياً
        لما تغيّره.
    </p>
    @php
        $colOptions = [
            'name' => 'اسم المشترك',
            'previous' => 'القراءة قبل',
            'current' => 'القراءة بعد',
            'date' => 'التاريخ',
            'ignore' => 'تجاهل (مثل اسم اليوم)',
        ];
        $colDefaults = ['name', 'previous', 'current', 'ignore', 'date'];
    @endphp
    <div class="form-grid">
        @foreach ($colDefaults as $i => $default)
            <div class="field">
                <label>العمود {{ $i + 1 }}</label>
                <select id="col{{ $i + 1 }}" class="col-select">
                    @foreach ($colOptions as $value => $label)
                        <option value="{{ $value }}" {{ $value === $default ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
    </div>
    <p style="color:var(--text-muted); font-size:12px; margin-top:4px;">
        صيغ التاريخ المقبولة: 2026-09-25 &nbsp;|&nbsp; 25/09/2026 &nbsp;|&nbsp; 25-09-2026
        &nbsp;|&nbsp; 25-09/2026 &nbsp;|&nbsp; 25.09.2026 &nbsp;|&nbsp; 13/8 (بدون سنة — بتاخد السنة من فوق)
    </p>

    <h2 style="margin-top:20px;"><span class="eyebrow">3</span> الصق البيانات هون</h2>
    <p style="color:var(--text-muted); font-size:13px; margin-top:-8px;">
        انسخ الخلايا مباشرة من Excel/Google Sheets (بدون صف العناوين) والصقها هون —
        الفواصل بين الأعمدة بتنحفظ تلقائياً (Tab).
    </p>
    <textarea id="paste-area" rows="8" style="width:100%; font-family:'Roboto Mono',monospace; font-size:13px; direction:ltr; text-align:right;"
        placeholder="يونس	1223.2	1224.6	الاثنين	28-09-2026
سلامه	1224.6	1225.8	الثلاثاء	29-09-2026"></textarea>

    <div style="margin-top:14px;">
        <button type="button" class="btn btn-primary" onclick="buildPreview()">🔍 معاينة قبل الحفظ</button>
    </div>
</div>

<div id="preview-card" class="card" style="display:none;">
    <h2><span class="eyebrow">4</span> معاينة — راجع قبل التأكيد</h2>
    <p style="color:var(--text-muted); font-size:13px;">
        الصفوف الحمراء فيها مشكلة (اسم ما انطابق أو استهلاك سالب) — صحّحها يدوياً بالجدول
        تحت قبل ما تأكد الحفظ. الصفوف بتتحفظ بترتيب التاريخ تلقائياً.
    </p>
    <table id="preview-table">
        <thead>
            <tr>
                <th>#</th>
                <th>التاريخ</th>
                <th>قبل</th>
                <th>بعد</th>
                <th>الاستهلاك</th>
                <th>المشترك</th>
                <th>ملاحظة</th>
            </tr>
        </thead>
        <tbody id="preview-body"></tbody>
    </table>

    <div style="margin-top:16px; display:flex; align-items:center; gap:12px;">
        <button type="button" class="btn btn-primary" id="confirm-btn" onclick="submitAll()">✅ تأكيد الحفظ</button>
        <span id="preview-summary" style="color:var(--text-muted); font-size:13px;"></span>
    </div>
</div>

<form id="bulk-form" method="POST" action="{{ route('ghattas.bulk-store') }}" style="display:none;">
    @csrf
    <input type="hidden" name="billing_period_id" id="form-billing-period-id">
    <div id="hidden-rows"></div>
</form>

<script>
const subscribers = @json($subscribers); // [{id, name}]

function toWesternDigits(s) {
    return String(s)
        .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
        .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
}

// توحيد الكتابة العربية عشان "سلامه" تطابق "سلامة" و"ابو" تطابق "أبو"
function normalizeName(s) {
    return toWesternDigits(s || '')
        .replace(/[\u064B-\u0652\u0640]/g, '')
        .replace(/[أإآ]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/ى/g, 'ي')
        .trim().replace(/\s+/g, ' ').toLowerCase();
}

function findSubscriberId(name) {
    const target = normalizeName(name);
    if (!target) return null;
    const exact = subscribers.find(s => normalizeName(s.name) === target);
    if (exact) return exact.id;
    // مطابقة جزئية: بس لو في مشترك واحد يطابق (غير هيك الأفضل المستخدم يختار بإيده)
    const partial = subscribers.filter(s => {
        const n = normalizeName(s.name);
        return target.includes(n) || n.includes(target);
    });
    return partial.length === 1 ? partial[0].id : null;
}

function buildIso(y, mo, d) {
    y = parseInt(y, 10); mo = parseInt(mo, 10); d = parseInt(d, 10);
    if (mo > 12 && d <= 12) { const t = mo; mo = d; d = t; }
    if (mo < 1 || mo > 12 || d < 1 || d > 31 || y < 2000 || y > 2100) return null;
    const dt = new Date(Date.UTC(y, mo - 1, d));
    if (dt.getUTCMonth() !== mo - 1 || dt.getUTCDate() !== d) return null; // يوم مش موجود بالشهر
    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

// بتقبل: 2026-09-25 | 25/09/2026 | 25-09-2026 | 25-09/2026 | 25.09.2026 | 25-09-26 | 13/8
// (اليوم أول لو السنة آخر، والسنة أول لو 4 خانات بالبداية)
function parseDate(raw, defaultYear) {
    const s = toWesternDigits(raw || '').trim();
    if (!s) return null;

    const m3 = s.match(/(\d{1,4})\s*[-\/.]\s*(\d{1,2})\s*[-\/.]\s*(\d{1,4})/);
    if (m3) {
        const [, a, b, c] = m3;
        if (a.length === 4) return buildIso(a, b, c);          // سنة-شهر-يوم
        if (c.length === 4) return buildIso(c, b, a);          // يوم-شهر-سنة
        if (c.length === 2) return buildIso('20' + c, b, a);   // يوم-شهر-سنتين
        return null;
    }

    const m2 = s.match(/(\d{1,2})\s*[-\/]\s*(\d{1,2})(?!\d)/);   // يوم/شهر بدون سنة
    if (m2) return buildIso(defaultYear, m2[2], m2[1]);

    return null;
}

// حفظ/استرجاع ترتيب الأعمدة المختار (عشان ما تعيد اختياره كل مرة)
const COLS_KEY = 'ghattas_bulk_columns_v2';
function restoreColumns() {
    try {
        const saved = JSON.parse(localStorage.getItem(COLS_KEY) || 'null');
        if (Array.isArray(saved)) {
            saved.forEach((val, i) => {
                const el = document.getElementById('col' + (i + 1));
                if (el && [...el.options].some(o => o.value === val)) el.value = val;
            });
        }
    } catch (e) { /* مش مشكلة لو التخزين غير متاح */ }
}
function saveColumns() {
    try {
        const vals = [1, 2, 3, 4, 5].map(i => document.getElementById('col' + i).value);
        localStorage.setItem(COLS_KEY, JSON.stringify(vals));
    } catch (e) {}
}
window.addEventListener('DOMContentLoaded', () => {
    restoreColumns();
    document.querySelectorAll('.col-select').forEach(el => el.addEventListener('change', saveColumns));
});

let parsedRows = [];

function buildPreview() {
    const text = document.getElementById('paste-area').value.trim();
    if (!text) { alert('الصق البيانات أول شي.'); return; }

    const year = document.getElementById('default_year').value;
    const order = [1, 2, 3, 4, 5].map(i => document.getElementById('col' + i).value);

    const lines = text.split('\n').map(l => l.trim()).filter(l => l.length);
    parsedRows = [];

    lines.forEach((line, idx) => {
        // فصل بـ Tab أول شي، ولو ما في Tab نفصل بأكثر من مسافتين
        let cells = line.includes('\t') ? line.split('\t') : line.split(/\s{2,}/);
        cells = cells.map(c => c.trim());

        const row = { date: '', previous: '', current: '', name: '' };
        order.forEach((key, i) => {
            if (key !== 'ignore' && cells[i] !== undefined) row[key] = cells[i];
        });

        let isoDate = parseDate(row.date, year);
        // لو العمود المحدد للتاريخ ما انفهم، نجرّب باقي خلايا السطر (احتياط لو الترتيب اختلف)
        if (!isoDate) {
            for (const c of cells) {
                const d = parseDate(c, year);
                if (d) { isoDate = d; break; }
            }
        }
        // نشيل فواصل الآلاف (1,171.500 → 1171.500) قبل التحويل لرقم
        const previous = parseFloat(String(row.previous).replace(/,/g, ''));
        const current = parseFloat(String(row.current).replace(/,/g, ''));
        const subscriberId = findSubscriberId(row.name);

        const errors = [];
        if (!isoDate) errors.push('تاريخ غير مفهوم');
        if (isNaN(previous) || isNaN(current)) errors.push('قراءة غير رقمية');
        if (!isNaN(previous) && !isNaN(current) && current < previous) errors.push('الاستهلاك سالب');
        if (!subscriberId) errors.push('الاسم ما انطابق مع أي مشترك');

        parsedRows.push({
            idx, rawName: row.name, isoDate, previous, current,
            subscriberId, errors,
        });
    });

    renderPreview();
}

function renderPreview() {
    const body = document.getElementById('preview-body');
    body.innerHTML = '';

    parsedRows.forEach((row, i) => {
        const tr = document.createElement('tr');
        if (row.errors.length) tr.style.background = '#fbeceb';

        const subscriberOptions = subscribers.map(s =>
            `<option value="${s.id}" ${s.id === row.subscriberId ? 'selected' : ''}>${s.name}</option>`
        ).join('');

        tr.innerHTML = `
            <td>${i + 1}</td>
            <td class="num">${row.isoDate || '—'}</td>
            <td class="num">${isNaN(row.previous) ? '—' : row.previous}</td>
            <td class="num">${isNaN(row.current) ? '—' : row.current}</td>
            <td class="num">${(!isNaN(row.current) && !isNaN(row.previous)) ? (row.current - row.previous).toFixed(3) : '—'}</td>
            <td><select data-idx="${i}" class="preview-subscriber-select" style="width:160px;">
                    <option value="">— اختر —</option>${subscriberOptions}
                </select></td>
            <td style="color:var(--danger); font-size:12px;">${row.errors.join('، ')}</td>
        `;
        body.appendChild(tr);
    });

    document.querySelectorAll('.preview-subscriber-select').forEach(sel => {
        sel.addEventListener('change', e => {
            const i = parseInt(e.target.dataset.idx);
            parsedRows[i].subscriberId = e.target.value ? parseInt(e.target.value) : null;
            parsedRows[i].errors = parsedRows[i].errors.filter(e => e !== 'الاسم ما انطابق مع أي مشترك');
            if (!parsedRows[i].subscriberId) parsedRows[i].errors.push('الاسم ما انطابق مع أي مشترك');
        });
    });

    const errorCount = parsedRows.filter(r => r.errors.length).length;
    document.getElementById('preview-summary').textContent =
        `${parsedRows.length} صف، منهم ${errorCount} فيه مشكلة لازم تصلّحها قبل التأكيد.`;
    document.getElementById('confirm-btn').disabled = errorCount > 0;
    document.getElementById('confirm-btn').style.opacity = errorCount > 0 ? '0.5' : '1';

    document.getElementById('preview-card').style.display = 'block';
}

function submitAll() {
    // إعادة فحص أخير قبل الإرسال
    const stillBroken = parsedRows.some(r => r.errors.length);
    if (stillBroken) { alert('في صفوف لسا فيها مشكلة، صحّحها أول.'); return; }

    document.getElementById('form-billing-period-id').value = document.getElementById('billing_period_id').value;

    const container = document.getElementById('hidden-rows');
    container.innerHTML = '';

    // ترتيب الصفوف زمنياً + دقيقة مختلفة لكل صف عشان يبقى ترتيب اللصق الأصلي كفاصل تعادل
    const sorted = [...parsedRows].sort((a, b) => a.isoDate.localeCompare(b.isoDate) || a.idx - b.idx);

    sorted.forEach((row, i) => {
        const hh = String(Math.floor(i / 60)).padStart(2, '0');
        const mm = String(i % 60).padStart(2, '0');
        const operationAt = `${row.isoDate}T${hh}:${mm}:00`;

        ['operation_at', 'previous_reading', 'current_reading', 'recorded_by_subscriber_id'].forEach(field => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `rows[${i}][${field}]`;
            input.value = field === 'operation_at' ? operationAt
                : field === 'previous_reading' ? row.previous
                : field === 'current_reading' ? row.current
                : row.subscriberId;
            container.appendChild(input);
        });
    });

    document.getElementById('bulk-form').submit();
}
</script>
@endsection
