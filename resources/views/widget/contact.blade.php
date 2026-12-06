{{--
    The widget's contact view: it covers the help frame, with a back button
    returning to whatever was underneath (a page, search, or the Assistant).
--}}
<div x-data="docentContact(@js($docent->contactForm()->browserConfig($docent->route('contact', ['mode' => 'widget']), 'widget', $fullDocsUrl ?? null)))" data-docent-contact
     @docent:contact-open.window="openContact($event.detail)" @keydown.escape.window="open && close()"
     x-show="open" x-cloak x-ref="panel" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="docent-contact-title" @keydown.tab="trap($event)"
     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-8 opacity-0" x-transition:enter-end="translate-x-0 opacity-100"
     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0 opacity-100" x-transition:leave-end="translate-x-8 opacity-0"
     class="fixed inset-0 z-50 flex flex-col bg-[var(--docent-bg)] outline-none">
    <header class="docent-widget-header flex shrink-0 items-center gap-2 border-b border-slate-200/80 bg-white/95 px-3 py-3 backdrop-blur-md dark:border-slate-800/80 dark:bg-slate-950/95">
        <button type="button" @click="close()" aria-label="{{ __('docent::ui.contact.back') }}"
                class="relative inline-flex size-10 shrink-0 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--docent-accent)] dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white">
            <span class="pointer-fine:hidden absolute left-1/2 top-1/2 size-[max(100%,3rem)] -translate-1/2" aria-hidden="true"></span>
            <span class="[&_svg]:size-4" aria-hidden="true">{!! \STS\Docent\Support\Icon::svg('arrow-left') !!}</span>
        </button>
        <h2 id="docent-contact-title" class="min-w-0 flex-1 truncate text-base font-semibold text-slate-950 dark:text-white sm:text-sm">{{ $docent->contactForm()->text('title') }}</h2>
        <button type="button" data-docent-widget-close aria-label="{{ __('docent::ui.widget.close_help') }}" class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white">
            <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </header>

    @include('docent::partials.contact-form', ['widget' => true])
</div>
