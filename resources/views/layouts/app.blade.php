<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'نظام حساب استهلاك الكهرباء')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;900&family=Roboto+Mono:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>

    <nav class="topbar">
        <div class="topbar__brand">
            <span class="topbar__brand-dot"></span>
            عداد الحي
        </div>
        <div class="topbar__nav">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">الفواتير</a>
            <a href="{{ route('subscribers.index') }}" class="{{ request()->routeIs('subscribers.*') ? 'active' : '' }}">المشتركون</a>
            <a href="{{ route('ghattas.index') }}" class="{{ request()->routeIs('ghattas.*') ? 'active' : '' }}">الغاطس</a>
        </div>
        <a href="{{ route('billing-periods.create') }}" class="topbar__cta">+ فاتورة جديدة</a>
    </nav>

    <div class="page">
        @if (session('success'))
            <div class="alert alert-success">✅ {{ session('success') }}</div>
        @endif
        @if (session('error') || $errors->any())
            <div class="alert alert-error alert-error--loud">
                <div class="alert-error__title">⚠️ فيه مشكلة، ما تمّت العملية</div>
                @if (session('error'))
                    <div>{{ session('error') }}</div>
                @endif
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </div>

    @if (session('error') || $errors->any() || session('success'))
        <script>
            // نافذة تنبيه إجبارية (نجاح أو فشل)، حتى لو الصفحة تحدثت بسرعة أو انتقلت لصفحة تانية
            window.addEventListener('DOMContentLoaded', function () {
                const errorMessages = [];
                @if (session('error'))
                    errorMessages.push(@json(session('error')));
                @endif
                @foreach ($errors->all() as $error)
                    errorMessages.push(@json($error));
                @endforeach

                if (errorMessages.length) {
                    alert('⚠️ فيه مشكلة، ما تمّت العملية:\n\n' + errorMessages.join('\n'));
                }

                @if (session('success'))
                    alert('✅ ' + @json(session('success')));
                @endif
            });
        </script>
    @endif

</body>
</html>
