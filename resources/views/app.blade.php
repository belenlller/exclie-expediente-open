<!DOCTYPE html>
@php
    $uiOverride = request()->cookie('ui_version_override');
    $uiFromUser = auth()->check() ? (string) (auth()->user()->ui_version ?? 'classic') : 'classic';
    $uiEffective = in_array($uiOverride, ['classic', 'v2'], true) ? $uiOverride : $uiFromUser;
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $uiEffective === 'v2' ? 'ui-v2' : '' }}" data-ui-version="{{ $uiEffective }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">

        <title inertia>{{ config('app.name', 'Exclie') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
