<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('app.name', 'SST Ventures OS') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('assets/js/theme-init.js') }}"></script>
    <script>document.documentElement.setAttribute('data-theme','dark');</script>
    @vite(['resources/css/app.css', 'resources/js/inertia-app.js'])
    @inertiaHead
</head>
<body class="app-shell min-h-dvh antialiased text-gray-200" data-sidebar="expanded" data-density="default" data-mobile-sidebar="closed">
@inertia
</body>
</html>
