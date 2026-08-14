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
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error') || $errors->any())
            <div class="alert alert-error">
                {{ session('error') }}
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </div>

</body>
</html>
