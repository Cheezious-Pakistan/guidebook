{{-- The guide's own layout: for visitors who are not logged in, and for apps whose layout the guide cannot find. --}}
@inject('guideTheme', 'Cheezious\Guide\Support\Theme')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if (config('guide.public.noindex', true))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('guide.brand.name') }}@hasSection('title') - @yield('title')@endif</title>
    @if ($guideTheme->fontUrl())
        <link rel="stylesheet" href="{{ $guideTheme->fontUrl() }}"{!! \Cheezious\Guide\Support\Assets::nonce() !!}>
    @endif
</head>
<body class="guide-public">
    <header class="guide-public-top">
        <a href="{{ route('guide.index') }}" class="guide-public-brand">
            @if (config('guide.brand.logo'))
                <img src="{{ config('guide.brand.logo') }}" alt="" class="guide-public-logo">
            @else
                <span class="guide-public-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) config('guide.brand.name'), 0, 1)) }}</span>
            @endif
            <span class="guide-public-name">{{ config('guide.brand.name') }} guide</span>
        </a>
        @auth
            @if (\Illuminate\Support\Facades\Route::has($guideHome = (string) config('guide.app_home', 'dashboard')))
                <a class="guide-public-login" href="{{ route($guideHome) }}"><x-guide::icon name="arrow-left" /> Back to {{ config('guide.brand.name') }}</a>
            @endif
        @elseif (\Illuminate\Support\Facades\Route::has('login'))
            <a class="guide-public-login" href="{{ route('login') }}"><x-guide::icon name="box-arrow-in-right" /> Log in</a>
        @endauth
    </header>

    <main class="guide-public-main">
        @yield('content')
    </main>
</body>
</html>
