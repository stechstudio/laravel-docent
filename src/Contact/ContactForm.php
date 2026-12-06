<?php

declare(strict_types=1);

namespace STS\Docent\Contact;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use STS\Docent\Contact\Captcha\CaptchaProvider;
use STS\Docent\Contact\Captcha\SiteverifyCaptcha;
use STS\Docent\Contact\Events\ContactSubmitted;
use STS\Docent\Contact\Jobs\SendContactWebhook;
use STS\Docent\Contact\Mail\ContactSubmissionMail;
use STS\Docent\Runtime\DocumentationMode;
use STS\Docent\Runtime\IntegrationRegistry;
use STS\Docent\Sites\SiteConfig;

/**
 * One site's contact form: which fields it asks for, how it screens out bots,
 * and where a submission goes.
 *
 * A submission goes to every configured destination — `Docent::contact()`
 * callbacks, email, and the webhook — then fires `ContactSubmitted`. Each
 * runs on its own, so one failing does not stop the others, and the visitor
 * is told it was sent when at least one destination succeeded. Failures
 * still reach exception reporting.
 */
final class ContactForm
{
    /**
     * The honeypot input's name: one no autofill profile or password manager
     * maps to, so a real visitor's browser never fills it in for them.
     */
    public const HONEYPOT = 'docent_contact_ref';

    /** @var ?list<ContactField> */
    private ?array $fields = null;

    public function __construct(
        private readonly SiteConfig $config,
        private readonly IntegrationRegistry $registry,
        private readonly DocumentationMode $mode,
        private readonly string $siteName,
    ) {}

    /**
     * Whether to offer the form on this request. A share-link reader is a
     * stranger reading one page on someone else's credential, and the form's
     * route refuses that credential, so there is nothing to offer them.
     */
    public function enabled(): bool
    {
        return (bool) $this->config->get('contact.enabled', false) && ! $this->mode->share();
    }

    /** @return list<ContactField> */
    public function fields(): array
    {
        if ($this->fields !== null) {
            return $this->fields;
        }

        $definitions = $this->config->get('contact.fields', []);

        if (! is_array($definitions)) {
            throw new InvalidArgumentException('docent.contact.fields must be a list of field definitions.');
        }

        $fields = [];

        foreach ($definitions as $definition) {
            if (! is_array($definition)) {
                throw new InvalidArgumentException('Each docent.contact.fields entry must be an array.');
            }

            $field = ContactField::fromConfig($definition);

            if (isset($fields[$field->name])) {
                throw new InvalidArgumentException("Docent contact field [{$field->name}] is defined twice.");
            }

            $fields[$field->name] = $field;
        }

        return $this->fields = array_values($fields);
    }

    public function captcha(): ?CaptchaProvider
    {
        $driver = $this->config->get('contact.captcha.driver', 'none');

        if ($driver === false || $driver === 'none' || $driver === '') {
            return null;
        }

        if (! is_string($driver)) {
            throw new InvalidArgumentException('docent.contact.captcha.driver must be a driver name or a class name.');
        }

        if (SiteverifyCaptcha::supports($driver)) {
            return SiteverifyCaptcha::fromConfig($driver, $this->config);
        }

        if (class_exists($driver) && is_subclass_of($driver, CaptchaProvider::class)) {
            $provider = app($driver);
            assert($provider instanceof CaptchaProvider);

            return $provider;
        }

        throw new InvalidArgumentException("Unknown Docent contact captcha driver [{$driver}]. Use none, turnstile, hcaptcha, recaptcha, or a class implementing ".CaptchaProvider::class.'.');
    }

    public function honeypot(): bool
    {
        return (bool) $this->config->get('contact.honeypot', true);
    }

    public function minimumSeconds(): int
    {
        return max(0, (int) $this->config->get('contact.min_seconds', 3));
    }

    /**
     * An encrypted timestamp rendered into the form. A submission that comes
     * back sooner than `min_seconds` later, or without a token this
     * application issued, came from a script.
     */
    public function startedToken(): string
    {
        return Crypt::encryptString((string) time());
    }

    public function submittedTooFast(mixed $token): bool
    {
        $minimum = $this->minimumSeconds();

        if ($minimum === 0) {
            return false;
        }

        if (! is_string($token) || $token === '') {
            return true;
        }

        try {
            $started = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return true;
        }

        return time() - $started < $minimum;
    }

    /**
     * The signed-in reader's name and email, when the application knows them.
     * The form then shows who it will reply to instead of asking, and the
     * server uses these values rather than anything posted.
     *
     * @return ?array{name: ?string, email: string}
     */
    public function identity(?Authenticatable $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $email = data_get($user, 'email');

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $name = data_get($user, 'name');

        return ['name' => is_string($name) && trim($name) !== '' ? trim($name) : null, 'email' => $email];
    }

    /**
     * @param  ?array{name: ?string, email: string}  $identity
     * @return array<string, list<mixed>>
     */
    public function rules(?array $identity): array
    {
        $rules = [];

        if ($identity === null || $identity['name'] === null) {
            $rules['name'] = ['required', 'string', 'max:255'];
        }

        if ($identity === null) {
            $rules['email'] = ['required', 'string', 'email', 'max:255'];
        }

        $rules['subject'] = ['required', 'string', 'max:255'];
        $rules['message'] = ['required', 'string', 'max:5000'];

        foreach ($this->fields() as $field) {
            $rules['fields.'.$field->name] = $field->rules();
        }

        return $rules;
    }

    /**
     * Field names as validation messages should say them.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'name' => mb_strtolower(__('docent::ui.contact.name')),
            'email' => mb_strtolower(__('docent::ui.contact.email')),
            'subject' => mb_strtolower(__('docent::ui.contact.subject')),
            'message' => mb_strtolower(__('docent::ui.contact.message')),
        ];

        foreach ($this->fields() as $field) {
            $attributes['fields.'.$field->name] = mb_strtolower($field->label);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  ?array{name: ?string, email: string}  $identity
     */
    public function submission(Request $request, array $validated, ?array $identity, ?Authenticatable $user, string $surface): ContactSubmission
    {
        $values = [];
        $details = [];
        $posted = is_array($validated['fields'] ?? null) ? $validated['fields'] : [];

        foreach ($this->fields() as $field) {
            $value = $posted[$field->name] ?? null;
            $value = $field->type === 'checkbox' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : (is_scalar($value) ? trim((string) $value) : null);
            $values[$field->name] = $value === '' ? null : $value;
            $details[$field->name] = ['label' => $field->label, 'display' => $field->display($value)];
        }

        return new ContactSubmission(
            id: (string) Str::uuid(),
            site: $this->config->key,
            name: trim((string) ($identity['name'] ?? $validated['name'] ?? '')),
            email: (string) ($identity['email'] ?? $validated['email'] ?? ''),
            subject: trim((string) $validated['subject']),
            message: trim((string) $validated['message']),
            fields: $values,
            details: $details,
            pageSlug: $this->optionalString($request->input('page_slug'), 255),
            pageUrl: $this->optionalUrl($request->input('page_url')),
            hostUrl: $this->optionalUrl($request->input('host_url')),
            surface: $surface,
            user: $user,
            ip: $request->ip(),
            userAgent: $this->optionalString($request->userAgent(), 512),
            locale: app()->getLocale(),
            submittedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Send one submission everywhere it should go.
     *
     * @return bool Whether at least one destination accepted it.
     *
     * @throws LogicException When the site has no destination at all — a
     *                        configuration bug that should reach the logs, not
     *                        a visitor's "message sent".
     */
    public function deliver(ContactSubmission $submission): bool
    {
        $destinations = [];

        foreach ($this->registry->contactHandlers() as $handler) {
            $destinations[] = static fn (): mixed => $handler($submission);
        }

        if (($recipients = $this->recipients()) !== []) {
            $destinations[] = function () use ($recipients, $submission): void {
                $this->mail($recipients, $submission);
            };
        }

        if ($this->webhookUrl() !== null) {
            $job = new SendContactWebhook($this->config->key, $submission->toArray());
            $destinations[] = fn (): mixed => $this->queued() ? Bus::dispatch($job) : Bus::dispatchSync($job);
        }

        if ($destinations === []) {
            throw new LogicException("The Docent contact form for site [{$this->config->key}] has nowhere to send submissions. Set contact.mail.to or contact.webhook.url, or register a handler with Docent::contact().");
        }

        $delivered = false;

        foreach ($destinations as $destination) {
            $delivered = $this->attempt($destination) || $delivered;
        }

        // The event is a notification, never a destination: anything can
        // listen to it — a wildcard debugging listener included — so a
        // listener proves nothing about the message reaching a person.
        $this->attempt(static fn (): mixed => event(new ContactSubmitted($submission)));

        return $delivered;
    }

    /**
     * Each destination is somebody else's system — a mail server, a webhook
     * receiver, host code — so one failing must not cost the visitor the
     * others. rescue() reports what it catches.
     *
     * @param  Closure(): mixed  $destination
     */
    private function attempt(Closure $destination): bool
    {
        return rescue(static function () use ($destination): bool {
            $destination();

            return true;
        }, false);
    }

    /**
     * Everything the browser component needs that the markup does not carry.
     *
     * @return array{
     *     url: string,
     *     mode: string,
     *     site: string,
     *     started: string,
     *     minSeconds: int,
     *     pageUrl: ?string,
     *     captcha: ?array{script: string, global: string, site_key: string},
     *     fields: array<string, string|bool>,
     * }
     */
    public function browserConfig(string $url, string $mode, ?string $pageUrl = null): array
    {
        $fields = [];

        foreach ($this->fields() as $field) {
            $fields[$field->name] = $field->type === 'checkbox' ? false : '';
        }

        return [
            'url' => $url,
            'mode' => $mode,
            'site' => $this->config->key,
            'started' => $this->startedToken(),
            'minSeconds' => $this->minimumSeconds(),
            'pageUrl' => $pageUrl,
            'captcha' => $this->captcha()?->widget(),
            'fields' => $fields,
        ];
    }

    /** @return list<string> */
    public function recipients(): array
    {
        $to = $this->config->get('contact.mail.to');

        if (is_string($to)) {
            $to = explode(',', $to);
        }

        if (! is_array($to)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $address): string => is_string($address) ? trim($address) : '',
            $to,
        )));
    }

    private function webhookUrl(): ?string
    {
        $url = $this->config->get('contact.webhook.url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    private function queued(): bool
    {
        return (bool) $this->config->get('contact.queue', false);
    }

    /** @param list<string> $recipients */
    private function mail(array $recipients, ContactSubmission $submission): void
    {
        $prefix = $this->config->get('contact.mail.subject_prefix');
        $prefix = is_string($prefix) ? $prefix : '['.$this->siteName.']';
        $mail = new ContactSubmissionMail(
            $submission->toArray(),
            $this->siteName,
            trim($prefix.' '.$submission->subject),
        );

        $this->queued()
            ? Mail::to($recipients)->queue($mail)
            : Mail::to($recipients)->send($mail);
    }

    private function optionalString(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }

    private function optionalUrl(mixed $value): ?string
    {
        $value = $this->optionalString($value, 2048);

        return $value !== null && preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false
            ? $value
            : null;
    }
}
