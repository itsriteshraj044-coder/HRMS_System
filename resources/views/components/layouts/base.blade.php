@props(['title' => null, 'branding' => null, 'productName' => null, 'favicon' => null])
@php
    $locale = str_replace('_', '-', app()->getLocale());
    $rtl = in_array(substr($locale, 0, 2), ['ar', 'he', 'fa', 'ur'], true);
    $product = $productName ?? config('hrms.product_name');
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · '.$product : $product }}</title>
    @if ($favicon)<link rel="icon" href="{{ $favicon }}">@endif
    {{-- Theme variables: values are re-validated #RRGGBB in ThemePalette. --}}
    <style>{!! \App\Support\Theme\ThemePalette::css($branding) !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles(['nonce' => $nonce])
    {{ $head ?? '' }}
</head>
<body class="h-full bg-surface text-ink antialiased">
    {{ $slot }}
    @livewireScripts(['nonce' => $nonce])
</body>
</html>
