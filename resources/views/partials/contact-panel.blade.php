{{--
    The reader's contact panel: a slide-over dialog opened by the top bar's
    contact button (or any `docent:contact-open` window event). It sits
    outside the swapped page content, so soft navigation keeps a half-typed
    message in place.
--}}
<div x-data="docentContact(@js($docent->contactForm()->browserConfig($docent->route('contact'), 'reader')))" data-docent-contact
     @docent:contact-open.window="openContact($event.detail)" @keydown.escape.window="open && close()"
     x-show="open" x-cloak class="pointer-events-none fixed inset-0 z-[80]">
    <div x-show="open" x-transition.opacity.duration.200ms @click="close()"
         class="pointer-events-auto absolute inset-0 bg-slate-950/40 backdrop-blur-sm"></div>

    <aside x-show="open" x-ref="panel" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="docent-contact-title" @keydown.tab="trap($event)"
           x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
           class="pointer-events-auto fixed inset-y-0 right-0 flex w-full flex-col bg-white shadow-2xl dark:bg-slate-950 outline-none dark:ring-1 dark:ring-white/10 sm:w-[28rem]">
        <header class="flex shrink-0 items-start gap-3.5 border-b border-slate-950/10 px-5 py-4 dark:border-white/10 sm:px-6">
            <span class="mt-0.5 inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--docent-accent)_12%,transparent)] text-[var(--docent-accent)] [&_svg]:size-5" aria-hidden="true">
                {!! \STS\Docent\Support\Icon::svg('envelope') !!}
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="docent-contact-title" class="text-base font-semibold text-slate-950 dark:text-white">{{ $docent->contactForm()->text('title') }}</h2>
                <p class="mt-0.5 text-pretty text-sm leading-5 text-slate-500 dark:text-slate-400">{{ $docent->contactForm()->text('description') }}</p>
            </div>
            <button type="button" @click="close()" aria-label="{{ __('docent::ui.contact.close') }}"
                    class="relative -mr-1.5 inline-flex size-9 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-slate-950/5 hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--docent-accent)] dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white">
                <span class="pointer-fine:hidden absolute left-1/2 top-1/2 size-[max(100%,3rem)] -translate-1/2" aria-hidden="true"></span>
                <span class="[&_svg]:size-5" aria-hidden="true">{!! \STS\Docent\Support\Icon::svg('x-mark') !!}</span>
            </button>
        </header>

        @include('docent::partials.contact-form', ['widget' => false])
    </aside>
</div>
