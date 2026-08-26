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
        حدد كل عمود شو بيمثّل بالضبط بالترتيب من اليمين لليسار متل ما هو بجدولك (الإعداد
        الافتراضي مطابق للترتيب: التاريخ، القراءة بعد، القراءة قبل، اسم المشترك).
    </p>
    <div class="form-grid">
        <div class="field">
            <label>العمود 1</label>
            <select id="col1">
                <option value="date" selected>التاريخ</option>
                <option value="current">القراءة بعد</option>
                <option value="previous">القراءة قبل</option>
                <option value="name">اسم المشترك</option>
            </select>
        </div>
        <div class="field">
            <label>العمود 2</label>
            <select id="col2">
                <option value="date">التاريخ</option>
                <option value="current" selected>القراءة بعد</option>
                <option value="previous">القراءة قبل</option>
                <option value="name">اسم المشترك</option>
            </select>
        </div>
        <div class="field">
            <label>العمود 3</label>
            <select id="col3">
                <option value="date">التاريخ</option>
                <option value="current">القراءة بعد</option>
                <option value="previous" selected>القراءة قبل</option>
                <option value="name">اسم المشترك</option>
            </select>
        </div>
        <div class="field">
            <label>العمود 4</label>
            <select id="col4">
                <option value="date">التاريخ</option>
                <option value="current">القراءة بعد</option>
                <option value="previous">القراءة قبل</option>
                <option value="name" selected>اسم المشترك</option>
            </select>
        </div>
    </div>

    <h2 style="margin-top:20px;"><span class="eyebrow">3</span> الصق البيانات هون</h2>
    <p style="color:var(--text-muted); font-size:13px; margin-top:-8px;">
        انسخ الخلايا مباشرة من Excel/Google Sheets (بدون صف العناوين) والصقها هون —
        الفواصل بين الأعمدة بتنحفظ تلقائياً (Tab).
    </p>
    <textarea id="paste-area" rows="8" style="width:100%; font-family:'Roboto Mono',monospace; font-size:13px; direction:ltr; text-align:right;"
        placeholder="13/8	1164.9	1164.6	عمتي منال
13/8	1165.9	1164.9	دار سعيد العفيفي
..."></textarea>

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

function normalizeName(s) {
    return (s || '').trim().replace(/\s+/g, ' ').toLowerCase();
}

function findSubscriberId(name) {
    const target = normalizeName(name);
    const exact = subscribers.find(s => normalizeName(s.name) === target);
    if (exact) return exact.id;
    // مطابقة جزئية (لو الاسم الملصوق فيه كلمات إضافية)
    const partial = subscribers.find(s => target.includes(normalizeName(s.name)) || normalizeName(s.name).includes(target));
    return partial ? partial.id : null;
}

function parseDate(raw, year) {
    raw = String(raw).trim();

    // الصيغة الدولية: سنة-شهر-يوم (مثال: 2026-08-21)
    const isoMatch = raw.match(/(\d{4})\s*-\s*(\d{1,2})\s*-\s*(\d{1,2})/);
    if (isoMatch) {
        const y = isoMatch[1];
        const month = isoMatch[2].padStart(2, '0');
        const day = isoMatch[3].padStart(2, '0');
        return `${y}-${month}-${day}`;
    }

    // صيغة يوم/شهر (ممكن تسبقها كلمة عربية زي اسم اليوم، بنتجاهلها)
    const slashMatch = raw.match(/(\d{1,2})\s*\/\s*(\d{1,2})(?:\s*\/\s*(\d{2,4}))?/);
    if (slashMatch) {
        const day = slashMatch[1].padStart(2, '0');
        const month = slashMatch[2].padStart(2, '0');
        const y = slashMatch[3] ? (slashMatch[3].length === 2 ? '20' + slashMatch[3] : slashMatch[3]) : year;
        return `${y}-${month}-${day}`;
    }

    return null;
}

let parsedRows = [];

function buildPreview() {
    const text = document.getElementById('paste-area').value.trim();
    if (!text) { alert('الصق البيانات أول شي.'); return; }

    const year = document.getElementById('default_year').value;
    const order = [
        document.getElementById('col1').value,
        document.getElementById('col2').value,
        document.getElementById('col3').value,
        document.getElementById('col4').value,
    ];

    const lines = text.split('\n').map(l => l.trim()).filter(l => l.length);
    parsedRows = [];

    lines.forEach((line, idx) => {
        // فصل بـ Tab أول شي، ولو ما في Tab نفصل بأكثر من مسافتين
        let cells = line.includes('\t') ? line.split('\t') : line.split(/\s{2,}/);
        cells = cells.map(c => c.trim());

        const row = { date: '', previous: '', current: '', name: '' };
        order.forEach((key, i) => { if (cells[i] !== undefined) row[key] = cells[i]; });

        const isoDate = parseDate(row.date, year);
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
