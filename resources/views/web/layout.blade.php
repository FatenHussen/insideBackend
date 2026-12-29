{{-- Shared shell of the public website pages: landing, legal texts and the share fallbacks. --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'INSIDE')</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    @stack('meta')
    <style>
        :root { --ink: #1c1b19; --muted: #6b6760; --line: #ece8df; --accent: #f2c230; --paper: #fbfaf6; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; color: var(--ink); background: var(--paper); line-height: 1.75; }
        header, main, footer { max-width: 760px; margin: 0 auto; padding: 24px 20px; }
        header { display: flex; justify-content: space-between; align-items: center; }
        .brand { font-weight: 800; letter-spacing: .08em; text-decoration: none; color: var(--ink); }
        h1 { font-size: 1.9rem; line-height: 1.35; margin: .4em 0; }
        h2 { font-size: 1.2rem; margin-top: 2em; }
        p { margin: 0 0 1em; }
        .muted { color: var(--muted); font-size: .92rem; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 20px; margin: 16px 0; }
        .cover { width: 100%; border-radius: 12px; display: block; margin-bottom: 12px; }
        .buttons { display: flex; flex-wrap: wrap; gap: 10px; margin: 20px 0; }
        .button { display: inline-block; padding: 12px 20px; border-radius: 12px; background: var(--accent); color: var(--ink); font-weight: 700; text-decoration: none; }
        .button.secondary { background: #fff; border: 1px solid var(--line); }
        footer { border-top: 1px solid var(--line); font-size: .9rem; color: var(--muted); }
        footer a { color: var(--muted); margin-inline-end: 14px; }
        .text { white-space: pre-line; }
    </style>
</head>
<body>
<header>
    <a class="brand" href="{{ url('/') }}">INSIDE</a>
</header>
<main>
    @yield('content')
</main>
<footer>
    <a href="{{ url('/terms') }}">شروط الاستخدام</a>
    <a href="{{ url('/privacy') }}">الخصوصية</a>
    <span>© {{ now()->year }} INSIDE</span>
</footer>
</body>
</html>
