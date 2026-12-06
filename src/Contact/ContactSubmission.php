<?php

declare(strict_types=1);

namespace STS\Docent\Contact;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * One contact form submission, as handed to `Docent::contact()` callbacks and
 * the `ContactSubmitted` event.
 *
 * Everything here came from the visitor except `id`, `site`, `user`, `ip`,
 * and `submittedAt`. The `id` is unique per submission, so a callback that
 * forwards it elsewhere can give a receiver something to deduplicate on. The
 * page and host URLs are what the browser reported, so treat them as hints,
 * not facts.
 */
final class ContactSubmission
{
    /**
     * @param  array<string, string|bool|null>  $fields  Custom field values keyed by field name.
     * @param  array<string, array{label: string, display: string}>  $details  How each custom field reads to a person, keyed by field name.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $site,
        public readonly string $name,
        public readonly string $email,
        public readonly string $subject,
        public readonly string $message,
        public readonly array $fields,
        public readonly array $details,
        public readonly ?string $pageSlug,
        public readonly ?string $pageUrl,
        public readonly ?string $hostUrl,
        public readonly string $surface,
        public readonly ?Authenticatable $user,
        public readonly ?string $ip,
        public readonly ?string $userAgent,
        public readonly string $locale,
        public readonly CarbonImmutable $submittedAt,
    ) {}

    /** A custom field's submitted value. */
    public function field(string $name, mixed $default = null): mixed
    {
        return $this->fields[$name] ?? $default;
    }

    /**
     * The submission as plain data: what the email renders, and a ready-made
     * payload for a callback that posts it to another system. The signed-in user appears only as an identifier, and the IP
     * address is left out; read both from the object in a callback.
     *
     * @return array{
     *     id: string,
     *     site: string,
     *     name: string,
     *     email: string,
     *     subject: string,
     *     message: string,
     *     fields: array<string, array{label: string, value: string|bool|null, display: string}>,
     *     page: array{slug: ?string, url: ?string},
     *     host_url: ?string,
     *     surface: string,
     *     user: ?array{id: mixed, type: class-string},
     *     user_agent: ?string,
     *     locale: string,
     *     submitted_at: string,
     * }
     */
    public function toArray(): array
    {
        $fields = [];

        foreach ($this->fields as $name => $value) {
            $fields[$name] = [
                'label' => $this->details[$name]['label'] ?? $name,
                'value' => $value,
                'display' => $this->details[$name]['display'] ?? (is_scalar($value) ? (string) $value : ''),
            ];
        }

        return [
            'id' => $this->id,
            'site' => $this->site,
            'name' => $this->name,
            'email' => $this->email,
            'subject' => $this->subject,
            'message' => $this->message,
            'fields' => $fields,
            'page' => ['slug' => $this->pageSlug, 'url' => $this->pageUrl],
            'host_url' => $this->hostUrl,
            'surface' => $this->surface,
            'user' => $this->user === null ? null : [
                'id' => $this->user->getAuthIdentifier(),
                'type' => $this->user::class,
            ],
            'user_agent' => $this->userAgent,
            'locale' => $this->locale,
            'submitted_at' => $this->submittedAt->toIso8601String(),
        ];
    }
}
