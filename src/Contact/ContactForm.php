<?php

declare(strict_types=1);

namespace STS\Docent\Contact;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Stringable;
use STS\Docent\Contact\Captcha\CaptchaProvider;
use STS\Docent\Contact\Captcha\SiteverifyCaptcha;
use STS\Docent\Contact\Events\ContactSubmitted;
use STS\Docent\Contact\Mail\ContactSubmissionMail;
use STS\Docent\Contact\Models\ContactMessage;
use STS\Docent\Runtime\DocumentationMode;
use STS\Docent\Runtime\IntegrationRegistry;
use STS\Docent\Sites\SiteConfig;

/**
 * One site's contact form: which fields it asks for, how it screens out bots,
 * and where a submission goes.
 *
 * A submission is saved to the admin inbox first, when that is on, then goes
 * to every other destination — `Docent::contact()` callbacks and email — and
 * fires `ContactSubmitted`. Those run on their own, so one failing does not
 * stop the others, and the visitor is told it was sent when the inbox or at
 * least one of them took it. Failures still reach exception reporting.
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

    /**
     * One of the strings a site may set in config — `title`, `description`, or
     * `sent_message` — falling back to the language file. Config values go
     * through __(), so a translation key works as well as plain text.
     */
    public function text(string $key): string
    {
        $configured = $this->config->get('contact.'.$key);

        if (is_string($configured) && trim($configured) !== '') {
            return __($configured);
        }

        return __('docent::ui.contact.'.($key === 'sent_message' ? 'sent' : $key));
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

        $stored = $this->inboxEnabled();

        if ($destinations === [] && ! $stored) {
            throw new LogicException("The Docent contact form for site [{$this->config->key}] has nowhere to send submissions. Set contact.mail.to, turn on contact.inbox, or register a handler with Docent::contact().");
        }

        // Our own table, so a failed write is a bug that should surface, not
        // a destination to rescue. Saving first means a message survives a
        // mail outage.
        if ($stored) {
            $this->store($submission);
        }

        $delivered = $stored;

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
     * Whether submissions are kept for the admin inbox. It needs Docent's
     * database, so turning it on without one keeps nothing (and
     * `docent:check` says so).
     */
    public function inboxEnabled(): bool
    {
        return (bool) $this->config->get('contact.inbox.enabled', false)
            && (bool) $this->config->get('database.enabled', false);
    }

    /** The gate that decides who may read stored messages. Undefined, it admits nobody. */
    public function inboxGate(): string
    {
        $gate = $this->config->get('contact.inbox.gate');

        return is_string($gate) && $gate !== '' ? $gate : 'viewDocentInbox';
    }

    /** Whether the current user may read stored messages. */
    public function inboxReadable(): bool
    {
        return $this->inboxEnabled() && Gate::allows($this->inboxGate());
    }

    public function retentionDays(): int
    {
        return max(1, (int) $this->config->get('contact.inbox.retention_days', 90));
    }

    /** @return Builder<ContactMessage> */
    public function messages(): Builder
    {
        return ContactMessage::forSite($this->connection(), $this->config->key);
    }

    /**
     * The docs pages readers were on when they wrote in, most first. Only
     * slugs and counts, so the insights page can show it to anyone who can
     * see insights without exposing who wrote.
     *
     * @return list<array{label: string, count: int}>
     */
    public function messagesByPage(CarbonImmutable $since, int $limit = 10): array
    {
        return $this->messages()
            ->where('created_at', '>=', $since)
            ->whereNotNull('page_slug')
            ->selectRaw('page_slug as label, count(*) as aggregate')
            ->groupBy('page_slug')
            ->orderByDesc('aggregate')
            ->orderBy('page_slug')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(static fn (object $row): array => ['label' => (string) $row->label, 'count' => (int) $row->aggregate])
            ->values()
            ->all();
    }

    /**
     * Whether this site has a message table to prune. True even after the
     * inbox is turned off, so messages kept earlier still expire.
     */
    public function storesMessages(): bool
    {
        return (bool) $this->config->get('database.enabled', false)
            && Schema::connection($this->connection())->hasTable('docent_contact_messages');
    }

    /** Deletes this site's stored messages older than the retention window. */
    public function pruneMessages(?int $days = null): int
    {
        return $this->messages()
            ->where('created_at', '<', now()->subDays(max(1, $days ?? $this->retentionDays())))
            ->delete();
    }

    /**
     * Each destination is somebody else's system — a mail server, host code
     * — so one failing must not cost the visitor the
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

    private function queued(): bool
    {
        return (bool) $this->config->get('contact.mail.queue', false);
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
            $this->details($submission),
        );

        $this->queued()
            ? Mail::to($recipients)->queue($mail)
            : Mail::to($recipients)->send($mail);
    }

    /**
     * The rows `Docent::contactDetails()` callbacks add to the email, resolved
     * now because a queued mail carries plain data. A callback that fails is
     * reported and skipped: the message matters more than its extra rows.
     *
     * @return list<array{label: string, text: ?string, url: ?string}>
     */
    private function details(ContactSubmission $submission): array
    {
        $rows = [];

        foreach ($this->registry->contactDetailResolvers() as $resolver) {
            $details = rescue(static fn (): mixed => $resolver($submission), []);

            foreach (is_iterable($details) ? $details : [] as $label => $value) {
                $text = is_array($value) ? ($value['text'] ?? $value['url'] ?? null) : $value;
                $url = is_array($value) ? ($value['url'] ?? null) : $value;
                $text = is_scalar($text) || $text instanceof Stringable ? trim((string) $text) : '';
                $url = is_scalar($url) || $url instanceof Stringable ? $this->optionalUrl((string) $url) : null;

                if (is_string($label) && $label !== '' && $text !== '') {
                    // A bare URL leaves its text to the email, which shortens it.
                    $rows[] = ['label' => $label, 'text' => $text === $url ? null : $text, 'url' => $url];
                }
            }
        }

        return $rows;
    }

    private function store(ContactSubmission $submission): void
    {
        $data = $submission->toArray();

        $this->messages()->create([
            'site' => $this->config->key,
            'message_id' => $submission->id,
            // A signed-in reader's name and email come from the host's user
            // model rather than validation, so cap them to the columns.
            'name' => mb_substr($submission->name, 0, 255),
            'email' => mb_substr($submission->email, 0, 255),
            'subject' => $submission->subject,
            'message' => $submission->message,
            'fields' => $data['fields'] === [] ? null : $data['fields'],
            'page_slug' => $submission->pageSlug,
            'page_url' => $submission->pageUrl,
            'host_url' => $submission->hostUrl,
            'surface' => $submission->surface,
            'user_type' => $data['user']['type'] ?? null,
            'user_id' => isset($data['user']['id']) ? (string) $data['user']['id'] : null,
            'user_agent' => $submission->userAgent,
            'created_at' => $submission->submittedAt,
        ]);

        // Messages only arrive here, so trimming on the way in keeps the
        // retention window without anyone scheduling a command.
        $this->pruneMessages();
    }

    private function connection(): ?string
    {
        $connection = $this->config->get('database.connection');

        return is_string($connection) ? $connection : null;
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
