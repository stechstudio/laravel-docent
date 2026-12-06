<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use STS\Docent\Contact\ContactSubmission;
use STS\Docent\Sites\SiteRegistry;

/**
 * POST one submission to the site's `contact.webhook.url` as JSON.
 *
 * With a `contact.webhook.secret`, the request carries two headers a receiver
 * can check: `X-Docent-Timestamp` (Unix seconds) and `X-Docent-Signature`
 * (`sha256=` plus the HMAC-SHA256 of "{timestamp}.{body}" keyed by the
 * secret). Signing the timestamp lets a receiver refuse an old request
 * replayed later.
 *
 * The URL and secret are read when the job runs, not when it is queued, so
 * the secret never sits in the queue payload.
 */
final class SendContactWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * @param  array<string, mixed>  $submission  {@see ContactSubmission::toArray()}
     */
    public function __construct(
        public readonly string $site,
        public readonly array $submission,
    ) {}

    public function handle(SiteRegistry $sites): void
    {
        $config = $sites->siteConfig($this->site);
        $url = $config->get('contact.webhook.url');

        if (! is_string($url) || $url === '') {
            return;
        }

        $body = (string) json_encode(
            ['event' => 'contact.submitted', 'data' => $this->submission],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        $headers = ['User-Agent' => 'Docent'];
        $secret = $config->get('contact.webhook.secret');

        if (is_string($secret) && $secret !== '') {
            $timestamp = (string) time();
            $headers['X-Docent-Timestamp'] = $timestamp;
            $headers['X-Docent-Signature'] = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        }

        Http::timeout(10)
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->post($url)
            ->throw();
    }
}
