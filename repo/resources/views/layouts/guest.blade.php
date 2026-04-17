<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ config('app.name') }}</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
</head>
<body class="min-h-full flex items-center justify-center p-6 text-slate-800">
<div class="w-full max-w-md">
  <div class="flex items-center gap-2 justify-center mb-6 text-slate-700">
    <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
    <span class="font-semibold">DealFlow Insight Hub</span>
  </div>
  @if(session('status'))<div class="mb-4 p-3 bg-sky-50 border border-sky-200 text-sky-800 rounded">{{ session('status') }}</div>@endif
  <div class="bg-white rounded-lg shadow-sm border border-slate-200 p-6">
    {{ $slot ?? '' }}
    @yield('content')
  </div>
</div>
@livewireScripts
</body>
</html>
