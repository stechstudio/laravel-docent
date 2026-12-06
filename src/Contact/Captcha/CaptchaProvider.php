<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Captcha;

use Illuminate\Http\Request;

/**
 * A challenge the contact form shows before it accepts a submission.
 *
 * Docent ships Turnstile, hCaptcha, and reCAPTCHA v2. Name any class
 * implementing this contract in `contact.captcha.driver` to use another; it is
 * resolved through the container.
 */
interface CaptchaProvider
{
    /**
     * What the browser needs to draw the challenge, or null when there is
     * nothing to draw. The form loads `script` only when it first opens, then
     * calls `window[global].render(element, { sitekey, theme, callback })` —
     * the explicit-render API Turnstile, hCaptcha, and reCAPTCHA share.
     *
     * @return ?array{script: string, global: string, site_key: string}
     */
    public function widget(): ?array;

    /** Whether the token the widget produced proves a person submitted the form. */
    public function verify(string $token, Request $request): bool;
}
