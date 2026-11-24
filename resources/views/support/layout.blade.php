<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Trailcase</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-stone-100 text-stone-900">
    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-8">
        <header class="mb-8 flex items-center justify-between gap-4">
            <a href="{{ route('support.index') }}" class="font-semibold text-emerald-900">Trailcase Support</a>
            @can('manage-support')
                <nav aria-label="Support navigation" class="flex flex-wrap gap-3 text-sm font-semibold text-emerald-900">
                    <a href="{{ route('support.index') }}">Inbox</a>
                    <a href="{{ route('support.knowledge.index') }}">Knowledge base</a>
                </nav>
                <form method="post" action="{{ route('support.logout') }}">
                    @csrf
                    <button class="rounded-lg border border-stone-300 px-3 py-2 text-sm">Sign out</button>
                </form>
            @endcan
        </header>
        @if (session('status'))
            <p role="status" class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</p>
        @endif
        @yield('content')
    </main>
</body>
</html>
