{{-- The <head> shared by the admin's standalone pages (insights, messages). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<title>{{ $title }} — {{ $docent->siteName() }}</title>
<script>(function(){try{var t=localStorage.getItem('docentTheme');var d=t?t==='dark':window.matchMedia('(prefers-color-scheme: dark)').matches;document.documentElement.classList.toggle('dark',d);}catch(e){}})();</script>
<link rel="stylesheet" href="{{ $docent->asset('docent-admin.css') }}">
<style>{!! $docent->themeStyles() !!}</style>
