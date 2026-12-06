{{--
    The contact form body, shared by the reader's slide-over panel and the
    widget's in-frame view. Lives inside a docentContact Alpine component.

    Visitor input is bound with x-model and never rendered as HTML; server
    errors arrive as plain strings shown with x-text.
--}}
@php($contactForm = $docent->contactForm())
@php($contactIdentity = $contactForm->identity($docent->contextFor(request())->user))
@php($contactWidget = (bool) ($widget ?? false))
@php($inputClass = 'block w-full rounded-lg bg-white px-3 py-2 text-base text-slate-900 shadow-xs ring-1 ring-inset ring-slate-950/10 transition placeholder:text-slate-400 hover:ring-slate-950/20 focus:outline-2 focus:-outline-offset-1 focus:outline-[var(--docent-accent)] aria-invalid:ring-2 aria-invalid:ring-rose-500/70 dark:bg-white/5 dark:text-white dark:ring-white/10 dark:placeholder:text-slate-500 dark:hover:ring-white/20 dark:aria-invalid:ring-rose-400/70 dark:scheme-dark sm:text-sm')
@php($labelClass = 'flex items-baseline justify-between gap-3 text-sm font-medium text-slate-800 dark:text-slate-200')
@php($optionalTag = '<span class="text-xs font-normal text-slate-500 dark:text-slate-400">'.e(__('docent::ui.contact.optional')).'</span>')
@php($errorClass = 'flex items-start gap-1.5 text-[13px] leading-5 text-rose-600 dark:text-rose-400')

<form x-show="!sent" @submit.prevent="submit()" @input="clearError($event.target)" @change="clearError($event.target)" novalidate class="flex min-h-0 flex-1 flex-col" :aria-busy="sending">
    <div class="docent-scroll min-h-0 flex-1 overflow-y-auto">
        <div class="flex flex-col {{ $contactWidget ? 'gap-4 px-4 py-5' : 'gap-5 px-5 py-6 sm:px-6' }}">
            @if($contactWidget)
                <p class="text-pretty text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $docent->contactForm()->text('description') }}</p>
            @endif

            @if($contactIdentity)
                <div class="flex items-center gap-3 rounded-xl bg-slate-950/[0.03] px-3.5 py-3 ring-1 ring-inset ring-slate-950/5 dark:bg-white/[0.04] dark:ring-white/5">
                    <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--docent-accent)_14%,transparent)] text-sm font-semibold uppercase text-[var(--docent-accent)]" aria-hidden="true">{{ mb_substr($contactIdentity['name'] ?? $contactIdentity['email'], 0, 1) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('docent::ui.contact.replying_to') }}</p>
                        <p class="truncate text-sm font-medium text-slate-900 dark:text-white">
                            @if($contactIdentity['name']){{ $contactIdentity['name'] }} <span class="font-normal text-slate-500 dark:text-slate-400">· {{ $contactIdentity['email'] }}</span>@else{{ $contactIdentity['email'] }}@endif
                        </p>
                    </div>
                </div>
            @endif

            @if(! $contactIdentity || ! $contactIdentity['name'])
                <div class="grid gap-5 {{ $contactIdentity ? '' : ($contactWidget ? '' : 'sm:grid-cols-2 sm:gap-4') }}">
                    <div class="flex flex-col gap-1.5">
                        <label for="docent-contact-name-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $labelClass }}">{{ __('docent::ui.contact.name') }}</label>
                        <input id="docent-contact-name-{{ $contactWidget ? 'w' : 'r' }}" x-ref="first" x-model="values.name" data-contact-error="name" type="text" name="name" autocomplete="name" maxlength="255" required
                               :aria-invalid="errors.name ? 'true' : 'false'" aria-describedby="docent-contact-name-error-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $inputClass }}">
                        <p id="docent-contact-name-error-{{ $contactWidget ? 'w' : 'r' }}" x-show="errors.name" x-cloak x-text="errors.name" class="{{ $errorClass }}"></p>
                    </div>

                    @unless($contactIdentity)
                        <div class="flex flex-col gap-1.5">
                            <label for="docent-contact-email-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $labelClass }}">{{ __('docent::ui.contact.email') }}</label>
                            <input id="docent-contact-email-{{ $contactWidget ? 'w' : 'r' }}" x-model="values.email" data-contact-error="email" type="email" name="email" autocomplete="email" inputmode="email" maxlength="255" required
                                   :aria-invalid="errors.email ? 'true' : 'false'" aria-describedby="docent-contact-email-error-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $inputClass }}">
                            <p id="docent-contact-email-error-{{ $contactWidget ? 'w' : 'r' }}" x-show="errors.email" x-cloak x-text="errors.email" class="{{ $errorClass }}"></p>
                        </div>
                    @endunless
                </div>
            @endif

            <div class="flex flex-col gap-1.5">
                <label for="docent-contact-subject-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $labelClass }}">{{ __('docent::ui.contact.subject') }}</label>
                <input id="docent-contact-subject-{{ $contactWidget ? 'w' : 'r' }}" @if($contactIdentity && $contactIdentity['name']) x-ref="first" @endif x-model="values.subject" data-contact-error="subject" type="text" name="subject" maxlength="255" required
                       :aria-invalid="errors.subject ? 'true' : 'false'" aria-describedby="docent-contact-subject-error-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $inputClass }}">
                <p id="docent-contact-subject-error-{{ $contactWidget ? 'w' : 'r' }}" x-show="errors.subject" x-cloak x-text="errors.subject" class="{{ $errorClass }}"></p>
            </div>

            @foreach($contactForm->fields() as $field)
                @php($fieldId = 'docent-contact-field-'.$field->name.'-'.($contactWidget ? 'w' : 'r'))
                @php($errorKey = 'fields.'.$field->name)
                @if($field->type === 'checkbox')
                    <div class="flex flex-col gap-1.5">
                        <label for="{{ $fieldId }}" class="flex items-start gap-3 rounded-lg text-sm text-slate-700 dark:text-slate-300">
                            <input id="{{ $fieldId }}" x-model="values.fields[@js($field->name)]" data-contact-error="{{ $errorKey }}" type="checkbox" @if($field->required) required @endif
                                   :aria-invalid="errors[@js($errorKey)] ? 'true' : 'false'" aria-describedby="{{ $fieldId }}-error @if($field->help) {{ $fieldId }}-help @endif"
                                   class="mt-0.5 size-4 shrink-0 rounded border-slate-300 accent-[var(--docent-accent)]">
                            <span class="flex flex-col gap-0.5">
                                <span class="font-medium text-slate-800 dark:text-slate-200">{{ $field->label }}</span>
                                @if($field->help)<span id="{{ $fieldId }}-help" class="text-[13px] text-slate-500 dark:text-slate-400">{{ $field->help }}</span>@endif
                            </span>
                        </label>
                        <p id="{{ $fieldId }}-error" x-show="errors[@js($errorKey)]" x-cloak x-text="errors[@js($errorKey)]" class="{{ $errorClass }}"></p>
                    </div>
                @else
                    <div class="flex flex-col gap-1.5">
                        <label for="{{ $fieldId }}" class="{{ $labelClass }}">
                            <span>{{ $field->label }}</span>
                            @unless($field->required){!! $optionalTag !!}@endunless
                        </label>
                        @if($field->type === 'select')
                            <div class="relative">
                                <select id="{{ $fieldId }}" x-model="values.fields[@js($field->name)]" data-contact-error="{{ $errorKey }}" @if($field->required) required @endif
                                        :aria-invalid="errors[@js($errorKey)] ? 'true' : 'false'" aria-describedby="{{ $fieldId }}-error @if($field->help) {{ $fieldId }}-help @endif"
                                        class="{{ $inputClass }} appearance-none pr-9" :class="values.fields[@js($field->name)] === '' && 'text-slate-500! dark:text-slate-400!'">
                                    <option value="">{{ $field->placeholder ?? __('docent::ui.contact.select_placeholder') }}</option>
                                    @foreach($field->options as $value => $optionLabel)
                                        <option value="{{ $value }}" class="text-slate-900 dark:text-white">{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                                <svg class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                            </div>
                        @elseif($field->type === 'textarea')
                            <textarea id="{{ $fieldId }}" x-model="values.fields[@js($field->name)]" data-contact-error="{{ $errorKey }}" rows="3" maxlength="5000" @if($field->required) required @endif @if($field->placeholder) placeholder="{{ $field->placeholder }}" @endif
                                      :aria-invalid="errors[@js($errorKey)] ? 'true' : 'false'" aria-describedby="{{ $fieldId }}-error @if($field->help) {{ $fieldId }}-help @endif"
                                      class="{{ $inputClass }} resize-y"></textarea>
                        @else
                            <input id="{{ $fieldId }}" x-model="values.fields[@js($field->name)]" data-contact-error="{{ $errorKey }}" type="{{ $field->type }}" maxlength="{{ $field->type === 'url' ? 2048 : 255 }}" @if($field->required) required @endif @if($field->placeholder) placeholder="{{ $field->placeholder }}" @endif
                                   @if($field->type === 'email') autocomplete="email" inputmode="email" @elseif($field->type === 'tel') autocomplete="tel" inputmode="tel" @elseif($field->type === 'url') inputmode="url" @endif
                                   :aria-invalid="errors[@js($errorKey)] ? 'true' : 'false'" aria-describedby="{{ $fieldId }}-error @if($field->help) {{ $fieldId }}-help @endif"
                                   class="{{ $inputClass }}">
                        @endif
                        @if($field->help)<p id="{{ $fieldId }}-help" class="text-[13px] leading-5 text-slate-500 dark:text-slate-400">{{ $field->help }}</p>@endif
                        <p id="{{ $fieldId }}-error" x-show="errors[@js($errorKey)]" x-cloak x-text="errors[@js($errorKey)]" class="{{ $errorClass }}"></p>
                    </div>
                @endif
            @endforeach

            <div class="flex flex-col gap-1.5">
                <label for="docent-contact-message-{{ $contactWidget ? 'w' : 'r' }}" class="{{ $labelClass }}">{{ __('docent::ui.contact.message') }}</label>
                <textarea id="docent-contact-message-{{ $contactWidget ? 'w' : 'r' }}" x-model="values.message" data-contact-error="message" name="message" rows="6" maxlength="5000" required
                          placeholder="{{ __('docent::ui.contact.message_placeholder') }}"
                          :aria-invalid="errors.message ? 'true' : 'false'" aria-describedby="docent-contact-message-error-{{ $contactWidget ? 'w' : 'r' }}"
                          class="{{ $inputClass }} min-h-36 resize-y leading-6"></textarea>
                <p id="docent-contact-message-error-{{ $contactWidget ? 'w' : 'r' }}" x-show="errors.message" x-cloak x-text="errors.message" class="{{ $errorClass }}"></p>
            </div>

            @if($contactForm->honeypot())
                {{-- Bots fill every field; people never see this one. --}}
                <div class="sr-only" aria-hidden="true">
                    <label for="docent-contact-ref-{{ $contactWidget ? 'w' : 'r' }}">{{ __('docent::ui.contact.honeypot') }}</label>
                    <input id="docent-contact-ref-{{ $contactWidget ? 'w' : 'r' }}" x-model="values.docent_contact_ref" type="text" name="{{ \STS\Docent\Contact\ContactForm::HONEYPOT }}" tabindex="-1" autocomplete="off">
                </div>
            @endif

            @if($contactForm->captcha()?->widget())
                <div class="flex flex-col gap-1.5">
                    <div x-ref="captcha" class="min-h-[65px]" data-docent-contact-captcha></div>
                    <p x-show="captchaState === 'loading'" class="text-[13px] text-slate-500 dark:text-slate-400" role="status">{{ __('docent::ui.contact.captcha_loading') }}</p>
                    <p x-show="captchaState === 'failed'" x-cloak class="{{ $errorClass }}" role="alert">{{ __('docent::ui.contact.captcha_unavailable') }}</p>
                    <p x-show="errors.captcha" x-cloak x-text="errors.captcha" class="{{ $errorClass }}"></p>
                </div>
            @endif

            <div x-show="error" x-cloak role="alert" class="flex items-start gap-3 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-inset ring-rose-600/15 dark:bg-rose-950/40 dark:text-rose-200 dark:ring-rose-400/20">
                <span class="mt-0.5 shrink-0 text-rose-500 [&_svg]:size-4 dark:text-rose-400" aria-hidden="true">{!! \STS\Docent\Support\Icon::svg('exclamation-circle') !!}</span>
                <p x-text="error" class="text-pretty"></p>
            </div>
        </div>
    </div>

    <div class="shrink-0 border-t border-slate-950/10 bg-white/80 px-5 py-4 backdrop-blur dark:border-white/10 dark:bg-slate-950/80 sm:px-6">
        <button type="submit" :disabled="sending"
                class="group inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[color-mix(in_srgb,var(--docent-accent)_85%,#000)] px-4 text-sm font-semibold text-white shadow-sm shadow-[color-mix(in_srgb,var(--docent-accent)_35%,transparent)] transition hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--docent-accent)] active:brightness-95 disabled:cursor-wait disabled:opacity-70">
            <svg x-show="sending" x-cloak class="docent-search-spinner size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" class="opacity-30"/><path d="M21 12a9 9 0 0 0-9-9"/></svg>
            <span x-text="sending ? @js(__('docent::ui.contact.sending')) : @js(__('docent::ui.contact.send'))">{{ __('docent::ui.contact.send') }}</span>
            <span x-show="!sending" class="transition group-hover:translate-x-0.5 [&_svg]:size-4" aria-hidden="true">{!! \STS\Docent\Support\Icon::svg('paper-airplane') !!}</span>
        </button>
        <p class="mt-2.5 flex items-center justify-center gap-1.5 text-center text-xs text-slate-500 dark:text-slate-400">
            <span class="[&_svg]:size-3.5" aria-hidden="true">{!! \STS\Docent\Support\Icon::svg('link') !!}</span>
            {{ __('docent::ui.contact.page_attached') }}
        </p>
    </div>
</form>

<div x-show="sent" x-cloak class="flex flex-1 flex-col items-center justify-center gap-6 px-8 py-16 text-center">
    <span class="docent-contact-pop relative inline-flex size-16 items-center justify-center rounded-full bg-[color-mix(in_srgb,var(--docent-accent)_12%,transparent)] text-[var(--docent-accent)] ring-8 ring-[color-mix(in_srgb,var(--docent-accent)_5%,transparent)] [&_svg]:size-8" aria-hidden="true">
        {!! \STS\Docent\Support\Icon::svg('check') !!}
    </span>
    <div class="flex flex-col gap-2">
        <h3 x-ref="sentHeading" tabindex="-1" class="text-balance text-lg font-semibold text-slate-950 outline-none dark:text-white">{{ __('docent::ui.contact.sent_title') }}</h3>
        <p x-text="sentMessage" class="mx-auto max-w-[34ch] text-pretty text-sm leading-6 text-slate-500 dark:text-slate-400"></p>
    </div>
    <div class="flex flex-col items-center gap-2">
        <button type="button" @click="close()"
                class="inline-flex h-10 items-center justify-center rounded-xl bg-slate-950/5 px-5 text-sm font-semibold text-slate-900 transition hover:bg-slate-950/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--docent-accent)] dark:bg-white/10 dark:text-white dark:hover:bg-white/15">
            {{ $contactWidget ? __('docent::ui.contact.back') : __('docent::ui.contact.done') }}
        </button>
        <button type="button" @click="reset(true)" class="rounded-md px-2 py-1 text-sm font-medium text-[var(--docent-accent)] hover:underline">
            {{ __('docent::ui.contact.send_another') }}
        </button>
    </div>
</div>
