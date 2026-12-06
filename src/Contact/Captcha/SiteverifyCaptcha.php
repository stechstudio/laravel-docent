<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Captcha;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use STS\Docent\Sites\SiteConfig;

/**
 * Turnstile, hCaptcha, and reCAPTCHA v2 differ only in their URLs: each draws
 * with the same explicit-render call and checks a token by posting
 * `secret`, `response`, and `remoteip` to a siteverify endpoint that answers
 * `{"success": true}`.
 */
final class SiteverifyCaptcha implements CaptchaProvider
{
    private const DRIVERS = [
        'turnstile' => [
            'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
            'global' => 'turnstile',
            'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        ],
        'hcaptcha' => [
            'script' => 'https://js.hcaptcha.com/1/api.js?render=explicit',
            'global' => 'hcaptcha',
            'verify' => 'https://api.hcaptcha.com/siteverify',
        ],
        'recaptcha' => [
            'script' => 'https://www.google.com/recaptcha/api.js?render=explicit',
            'global' => 'grecaptcha',
            'verify' => 'https://www.google.com/recaptcha/api/siteverify',
        ],
    ];

    public function __construct(
        private readonly string $driver,
        private readonly string $siteKey,
        private readonly string $secretKey,
    ) {}

    public static function supports(string $driver): bool
    {
        return isset(self::DRIVERS[$driver]);
    }

    public static function fromConfig(string $driver, SiteConfig $config): self
    {
        $siteKey = $config->get('contact.captcha.site_key');
        $secretKey = $config->get('contact.captcha.secret_key');

        if (! is_string($siteKey) || $siteKey === '' || ! is_string($secretKey) || $secretKey === '') {
            throw new InvalidArgumentException("The Docent contact captcha [{$driver}] needs contact.captcha.site_key and contact.captcha.secret_key.");
        }

        return new self($driver, $siteKey, $secretKey);
    }

    public function widget(): array
    {
        return [
            'script' => self::DRIVERS[$this->driver]['script'],
            'global' => self::DRIVERS[$this->driver]['global'],
            'site_key' => $this->siteKey,
        ];
    }

    public function verify(string $token, Request $request): bool
    {
        if ($token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::DRIVERS[$this->driver]['verify'], [
                'secret' => $this->secretKey,
                'response' => $token,
                'remoteip' => $request->ip(),
            ]);
        } catch (ConnectionException $e) {
            // The provider is down or unreachable. Report it, and turn this
            // submission away: accepting unverified posts during an outage is
            // exactly the window a spammer would wait for.
            report($e);

            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
