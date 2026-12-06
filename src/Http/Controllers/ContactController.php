<?php

declare(strict_types=1);

namespace STS\Docent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use STS\Docent\Contact\ContactForm;
use STS\Docent\DocentManager;

final class ContactController
{
    public function __construct(
        private readonly DocentManager $docent,
        private readonly ContactForm $form,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $key = $this->throttleKey($request);
        [$attempts, $minutes] = $this->throttle();

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            return response()->json(
                ['message' => __('docent::ui.contact.throttled')],
                429,
                ['Retry-After' => (string) RateLimiter::availableIn($key)],
            );
        }

        $user = $this->docent->contextFor($request)->user;
        $identity = $this->form->identity($user);

        // Validation runs first, so a person who presses Send on an empty
        // form straight away sees what is missing rather than a false "sent".
        $validated = Validator::make(
            $request->all(),
            $this->form->rules($identity),
            attributes: $this->form->attributes(),
        )->validate();

        // Counted only past validation: a typo in an email address should not
        // spend the visitor's budget, but every bot, captcha check, and send
        // should.
        RateLimiter::hit($key, $minutes * 60);

        // A bot that filled the hidden field, or posted faster than a person
        // could type, is told it succeeded. An error would only teach it
        // which check to work around.
        if ($this->looksAutomated($request)) {
            return $this->sent();
        }

        $captcha = $this->form->captcha();

        if ($captcha !== null && ! $captcha->verify($request->string('captcha_token')->toString(), $request)) {
            return response()->json([
                'message' => __('docent::ui.contact.captcha_failed'),
                'errors' => ['captcha' => [__('docent::ui.contact.captcha_failed')]],
            ], 422);
        }

        $surface = $request->string('mode')->toString() === 'widget' && $this->docent->config('widget.enabled', false)
            ? 'widget'
            : 'reader';

        $submission = $this->form->submission($request, $validated, $identity, $user, $surface);

        if (! $this->form->deliver($submission)) {
            return response()->json(['message' => __('docent::ui.contact.failed')], 503);
        }

        return $this->sent();
    }

    private function looksAutomated(Request $request): bool
    {
        if ($this->form->honeypot() && $request->filled(ContactForm::HONEYPOT)) {
            return true;
        }

        return $this->form->submittedTooFast($request->input('started'));
    }

    private function sent(): JsonResponse
    {
        return response()->json(['message' => $this->form->text('sent_message')]);
    }

    private function throttleKey(Request $request): string
    {
        $user = $request->user();
        $identity = $user === null ? 'ip:'.$request->ip() : 'user:'.get_class($user).':'.(string) $user->getAuthIdentifier();

        return 'docent-contact:'.$this->docent->key().':'.sha1($identity);
    }

    /** @return array{int, int} */
    private function throttle(): array
    {
        $parts = array_map('trim', explode(',', (string) $this->docent->config('contact.throttle', '5,10')));

        return [max(1, (int) $parts[0]), max(1, (int) ($parts[1] ?? 1))];
    }
}
