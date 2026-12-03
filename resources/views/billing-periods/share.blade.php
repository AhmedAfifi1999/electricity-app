<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>كشف الفاتورة — {{ \Carbon\Carbon::parse($period->period_start)->format('Y-m-d') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;900&family=Roboto+Mono:wght@700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #0f6b5c;
            --primary-dark: #0b4f44;
            --border: #e2e0d8;
            --text: #1f2a24;
            --text-muted: #5b6b63;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #f6f5f1;
            font-family: 'Tajawal', sans-serif;
            direction: rtl;
        }
        .toolbar {
            max-width: 900px;
            margin: 0 auto 16px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .btn {
            background: var(--primary);
            color: #fff;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            font-family: inherit;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
        }
        .btn:hover { background: var(--primary-dark); }

        /* هاي البطاقة بالضبط اللي بتتحوّل لصورة */
        #capture {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(15,30,25,0.08);
        }
        .header {
            background: var(--primary-dark);
            color: #fff;
            padding: 20px 24px;
        }
        .header .brand { font-weight: 900; font-size: 15px; opacity: 0.85; margin-bottom: 6px; }
        .header h1 { margin: 0; font-size: 20px; }
        .header .sub { font-size: 13px; opacity: 0.85; margin-top: 6px; }

        table { width: 100%; border-collapse: collapse; }
        th, td {
            padding: 11px 12px;
            text-align: right;
            border-bottom: 1px solid var(--border);
            font-size: 14px;
        }
        th {
            background: #f6f5f1;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 12px;
        }
        td.num, th.num {
            font-family: 'Roboto Mono', monospace;
            direction: ltr;
            text-align: left;
        }
        tr:last-child td { border-bottom: none; }
        tbody tr:nth-child(even) { background: #fafaf8; }

        .footer {
            padding: 14px 24px;
            font-size: 11px;
            color: var(--text-muted);
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
        }

        @media print {
            .toolbar { display: none; }
            body { background: #fff; padding: 0; }
        }
    </style>
</head>
<body>

    <div class="toolbar">
        <button class="btn" onclick="downloadImage()">⬇ تحميل كصورة</button>
    </div>

    <div id="capture">
        <div class="header">
            <div class="brand">عداد الحي</div>
            <h1>كشف استهلاك الكهرباء</h1>
            <div class="sub">
                {{ \Carbon\Carbon::parse($period->period_start)->format('Y-m-d') }}
                → {{ \Carbon\Carbon::parse($period->period_end)->format('Y-m-d') }}
                &nbsp;|&nbsp; سعر الكيلوواط: {{ number_format($period->price_per_kwh, 4) }}
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>اسم المشترك</th>
                    <th class="num">القراءة السابقة</th>
                    <th class="num">القراءة الجديدة</th>
                    <th class="num">الفرق</th>
                    <th class="num">استهلاك الغاطس (شامل الفاقد)</th>
                    <th class="num">الاستهلاك الكلي</th>
                    <th class="num">المبلغ المطلوب</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($period->summaries as $summary)
                    @php
                        $reading = $readingsBySubscriber->get($summary->subscriber_id);
                    @endphp
                    <tr>
                        <td>{{ $summary->subscriber->name }}</td>
                        <td class="num">{{ $reading ? number_format($reading->previous_reading, 3) : '—' }}</td>
                        <td class="num">{{ $reading ? number_format($reading->current_reading, 3) : '—' }}</td>
                        <td class="num">{{ number_format($summary->home_consumption_kwh, 3) }}</td>
                        <td class="num">{{ number_format($summary->ghattas_share_kwh, 3) }}</td>
                        <td class="num">{{ number_format($summary->total_consumption_kwh, 3) }}</td>
                        <td class="num">{{ number_format($summary->total_cost, 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="footer">
            <span>عداد الحي</span>
            <span>{{ now()->format('Y-m-d') }}</span>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script>
        function downloadImage() {
            const el = document.getElementById('capture');
            html2canvas(el, { scale: 2, backgroundColor: '#ffffff' }).then(canvas => {
                const link = document.createElement('a');
                link.download = 'كشف-الفاتورة-{{ \Carbon\Carbon::parse($period->period_end)->format("Y-m-d") }}.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
            });
        }
    </script>
</body>
</html>
