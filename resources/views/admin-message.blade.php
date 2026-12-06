@php
    $web = static fn (?string $url): bool => $url !== null && preg_match('#^https?://#i', $url) === 1;
    $details = [];
    foreach ($message->details() as $field) {
        $details[] = [$field['label'], $field['display'], null];
    }
    if ($message->page_url || $message->page_slug) {
        $details[] = ['Sent from', $message->page_slug ?: $message->page_url, $web($message->page_url) ? $message->page_url : null];
    }
    if ($message->host_url) {
        $details[] = ['App page', $message->host_url, $web($message->host_url) ? $message->host_url : null];
    }
    $details[] = ['Sent through', $message->surface === 'widget' ? 'Help widget' : 'Docs', null];
    if ($message->user_type) {
        $details[] = ['Signed-in account', class_basename($message->user_type).' #'.$message->user_id, null];
    }
    if ($message->user_agent) {
        $details[] = ['Browser', $message->user_agent, null];
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="docent-scroll">
<head>
    @include('docent::partials.admin.standalone-head', ['title' => $message->subject])
</head>
<body class="min-h-screen bg-[var(--docent-bg)] text-[var(--docent-fg)] antialiased">
    <header class="sticky top-0 z-20 border-b border-[var(--docent-border)] bg-[var(--docent-bg)]/95 backdrop-blur">
        <div class="mx-auto flex h-14 max-w-3xl items-center gap-3 px-4 sm:px-6">
            <a href="{{ $docent->route('admin.messages') }}" class="dax-btn dax-btn-ghost dax-btn-icon" aria-label="Back to messages">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
            <p class="text-sm font-semibold text-[var(--docent-strong)]">Messages</p>
        </div>
    </header>

    <main class="mx-auto max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        @if(session('docent.status'))
            <p role="status" class="flex items-center gap-2 rounded-lg border border-[var(--docent-border)] bg-[var(--docent-panel)]/60 px-4 py-2.5 text-sm text-[var(--docent-fg)]">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[var(--docent-accent)]" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                {{ session('docent.status') }}
            </p>
        @endif

        <article class="overflow-hidden rounded-xl border border-[var(--docent-border)] bg-[var(--docent-panel)]/30">
            <div class="space-y-4 border-b border-[var(--docent-border)] px-6 py-5">
                <div class="flex flex-wrap items-center gap-2">
                    @if($message->handled())
                        <span class="rounded-md bg-[var(--docent-panel)] px-2 py-0.5 text-xs font-medium text-[var(--docent-muted)]">Handled {{ $message->handled_at->diffForHumans() }}</span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-md bg-[color-mix(in_srgb,var(--docent-accent)_12%,transparent)] px-2 py-0.5 text-xs font-medium text-[color-mix(in_srgb,var(--docent-accent)_78%,#000)] dark:text-[color-mix(in_srgb,var(--docent-accent)_65%,#fff)]"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>Open</span>
                    @endif
                    <time datetime="{{ $message->created_at->toIso8601String() }}" class="text-xs text-[var(--docent-faint)]">{{ $message->created_at->toDayDateTimeString() }} · {{ $message->created_at->diffForHumans() }}</time>
                </div>
                <h1 class="text-xl font-semibold leading-snug tracking-tight break-words text-[var(--docent-strong)]">{{ $message->subject }}</h1>
                <div class="flex items-center gap-3">
                    <span class="inline-flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[var(--docent-panel)] text-sm font-semibold text-[var(--docent-muted)]" aria-hidden="true">{{ mb_strtoupper(mb_substr($message->name, 0, 1)) }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-[var(--docent-fg)]">{{ $message->name }}</p>
                        <p class="truncate text-sm text-[var(--docent-muted)]">{{ $message->email }}</p>
                    </div>
                </div>
            </div>

            <div class="whitespace-pre-wrap break-words px-6 py-5 text-[15px] leading-7 text-[var(--docent-fg)]">{{ $message->message }}</div>

            <dl class="grid gap-x-6 gap-y-3 border-t border-[var(--docent-border)] bg-[var(--docent-panel)]/40 px-6 py-5 text-sm sm:grid-cols-[10rem_1fr]">
                @foreach($details as [$label, $value, $href])
                    <dt class="text-[var(--docent-faint)]">{{ $label }}</dt>
                    <dd class="min-w-0 break-words text-[var(--docent-fg)]">
                        @if($href)
                            <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="text-[color-mix(in_srgb,var(--docent-accent)_78%,#000)] dark:text-[color-mix(in_srgb,var(--docent-accent)_65%,#fff)] hover:underline">{{ $value }}</a>
                        @else
                            {{ $value }}
                        @endif
                    </dd>
                @endforeach
            </dl>
        </article>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $message->replyLink() }}" class="dax-btn text-white hover:opacity-90" style="background-color: color-mix(in srgb, var(--docent-accent) 85%, #000); border-color: color-mix(in srgb, var(--docent-accent) 85%, #000); color: #fff">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17 4 12l5-5"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/></svg>
                Reply by email
            </a>
            @if($message->handled())
                <form method="POST" action="{{ $docent->route('admin.messages.reopen', ['message' => $message->id]) }}">
                    @csrf
                    <button type="submit" class="dax-btn">Move back to open</button>
                </form>
            @else
                <form method="POST" action="{{ $docent->route('admin.messages.handle', ['message' => $message->id]) }}">
                    @csrf
                    <button type="submit" class="dax-btn">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        Mark handled
                    </button>
                </form>
            @endif
            <form method="POST" action="{{ $docent->route('admin.messages.destroy', ['message' => $message->id]) }}" class="ml-auto" onsubmit="return confirm('Delete this message? This can’t be undone.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="dax-btn dax-btn-danger">Delete</button>
            </form>
        </div>
    </main>
</body>
</html>
