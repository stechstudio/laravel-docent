<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="docent-scroll">
<head>
    @include('docent::partials.admin.standalone-head', ['title' => 'Messages'])
</head>
<body class="min-h-screen bg-[var(--docent-bg)] text-[var(--docent-fg)] antialiased">
    <header class="sticky top-0 z-20 border-b border-[var(--docent-border)] bg-[var(--docent-bg)]/95 backdrop-blur">
        <div class="mx-auto flex h-14 max-w-5xl items-center gap-3 px-4 sm:px-6 lg:px-8">
            <a href="{{ $docent->route('admin') }}" class="dax-btn dax-btn-ghost dax-btn-icon" aria-label="Back to authoring">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
            <div>
                <p class="text-sm font-semibold text-[var(--docent-strong)]">Messages</p>
                <p class="hidden text-xs text-[var(--docent-faint)] sm:block">Sent through the contact form</p>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-[var(--docent-strong)]">Messages</h1>
                <p class="mt-1 text-sm text-[var(--docent-muted)]">
                    @if($counts['open'] === 0)
                        You’re all caught up.
                    @else
                        {{ number_format($counts['open']) }} open {{ \Illuminate\Support\Str::plural('message', $counts['open']) }} waiting for a reply.
                    @endif
                </p>
            </div>
            <nav aria-label="Filter messages" class="dax-tabs self-start">
                @foreach(['open' => 'Open', 'handled' => 'Handled', 'all' => 'All'] as $key => $label)
                    <a href="{{ $docent->route('admin.messages', $key === 'open' ? [] : ['status' => $key]) }}"
                       class="dax-tab{{ $status === $key ? ' is-active' : '' }}"
                       @if($status === $key) aria-current="page" @endif>
                        {{ $label }}
                        @if($key !== 'all')
                            <span class="ml-1 rounded-full bg-[var(--docent-panel)] px-1.5 text-[11px] font-semibold tabular-nums text-[var(--docent-muted)]">{{ number_format($counts[$key]) }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </section>

        @if(session('docent.status'))
            <p role="status" class="flex items-center gap-2 rounded-lg border border-[var(--docent-border)] bg-[var(--docent-panel)]/60 px-4 py-2.5 text-sm text-[var(--docent-fg)]">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[var(--docent-accent)]" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                {{ session('docent.status') }}
            </p>
        @endif

        <section class="overflow-hidden rounded-xl border border-[var(--docent-border)] bg-[var(--docent-panel)]/30">
            @if($messages->isEmpty())
                <div class="px-6 py-16 text-center">
                    <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="mx-auto text-[var(--docent-faint)]" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    <p class="mt-3 text-sm font-medium text-[var(--docent-strong)]">
                        {{ ['open' => 'No open messages', 'handled' => 'No handled messages', 'all' => 'No messages yet'][$status] }}
                    </p>
                    <p class="mt-1 text-sm text-[var(--docent-muted)]">Messages readers send through the contact form appear here.</p>
                </div>
            @else
                <ul class="divide-y divide-[var(--docent-border)]">
                    @foreach($messages as $message)
                        <li>
                            <a href="{{ $docent->route('admin.messages.show', ['message' => $message->id]) }}"
                               class="group flex gap-4 px-5 py-4 transition-colors hover:bg-[var(--docent-panel)]/70 focus-visible:bg-[var(--docent-panel)]/70 focus-visible:outline-none">
                                <span class="mt-1.5 flex h-2 w-2 flex-none rounded-full {{ $message->handled() ? 'bg-transparent' : 'bg-[var(--docent-accent)]' }}" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline gap-2">
                                        <span class="truncate text-sm {{ $message->handled() ? 'font-medium text-[var(--docent-fg)]' : 'font-semibold text-[var(--docent-strong)]' }}">{{ $message->name }}</span>
                                        <span class="hidden truncate text-xs text-[var(--docent-faint)] sm:inline">{{ $message->email }}</span>
                                        <time datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->toDayDateTimeString() }}" class="ml-auto flex-none text-xs tabular-nums text-[var(--docent-faint)]">{{ $message->created_at->diffForHumans(short: true) }}</time>
                                    </span>
                                    <span class="mt-0.5 block truncate text-sm {{ $message->handled() ? 'text-[var(--docent-muted)]' : 'font-medium text-[var(--docent-fg)]' }}">{{ $message->subject }}</span>
                                    <span class="mt-0.5 block truncate text-sm text-[var(--docent-faint)]">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $message->message), 160) }}</span>
                                    @if($message->page_slug || $message->surface === 'widget' || ($status === 'all' && $message->handled()))
                                        <span class="mt-2 flex flex-wrap items-center gap-1.5">
                                            @if($status === 'all' && $message->handled())
                                                <span class="rounded-md bg-[var(--docent-panel)] px-1.5 py-0.5 text-[11px] font-medium text-[var(--docent-muted)]">Handled</span>
                                            @endif
                                            @if($message->page_slug)
                                                <span class="truncate rounded-md border border-[var(--docent-border)] px-1.5 py-0.5 font-mono text-[11px] text-[var(--docent-muted)]">{{ $message->page_slug }}</span>
                                            @endif
                                            @if($message->surface === 'widget')
                                                <span class="rounded-md border border-[var(--docent-border)] px-1.5 py-0.5 text-[11px] text-[var(--docent-muted)]">Widget</span>
                                            @endif
                                        </span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if($messages->hasPages())
            <nav aria-label="Pages" class="flex items-center justify-between text-sm">
                <span class="text-[var(--docent-muted)] tabular-nums">{{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ number_format($messages->total()) }}</span>
                <span class="flex gap-2">
                    @if($messages->previousPageUrl())
                        <a href="{{ $messages->previousPageUrl() }}" class="dax-btn">Newer</a>
                    @endif
                    @if($messages->nextPageUrl())
                        <a href="{{ $messages->nextPageUrl() }}" class="dax-btn">Older</a>
                    @endif
                </span>
            </nav>
        @endif

        <p class="text-xs leading-5 text-[var(--docent-faint)]">Messages older than {{ $retention }} days are deleted when a new one arrives and whenever <code class="font-mono">docent:contact:prune</code> runs.</p>
    </main>
</body>
</html>
