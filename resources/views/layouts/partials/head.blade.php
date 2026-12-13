<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'SIM Distribusi Jagung') }}</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
