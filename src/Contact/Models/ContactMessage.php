<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A contact form submission kept for the admin's message inbox.
 *
 * Every text column came from the visitor, so render it escaped.
 *
 * @property int $id
 * @property string $site
 * @property string $message_id
 * @property string $name
 * @property string $email
 * @property string $subject
 * @property string $message
 * @property array<string, array{label: string, value: mixed, display: string}>|null $fields
 * @property string|null $page_slug
 * @property string|null $page_url
 * @property string|null $host_url
 * @property string $surface
 * @property string|null $user_type
 * @property string|null $user_id
 * @property string|null $user_agent
 * @property CarbonImmutable|null $handled_at
 * @property CarbonImmutable $created_at
 */
class ContactMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'docent_contact_messages';

    protected $guarded = [];

    protected $attributes = [
        'site' => 'docs',
    ];

    /** @return Builder<self> */
    public static function forSite(?string $connection, string $site): Builder
    {
        return self::on($connection)->where('site', $site);
    }

    public function handled(): bool
    {
        return $this->handled_at !== null;
    }

    public function markHandled(): void
    {
        $this->forceFill(['handled_at' => now()])->save();
    }

    public function reopen(): void
    {
        $this->forceFill(['handled_at' => null])->save();
    }

    /**
     * The answers to custom fields a person would want to read.
     *
     * @return list<array{label: string, value: mixed, display: string}>
     */
    public function details(): array
    {
        return array_values(array_filter(
            $this->fields ?? [],
            static fn (array $field): bool => $field['display'] !== '',
        ));
    }

    /** A mailto link that starts a reply to the visitor. */
    public function replyLink(): string
    {
        return 'mailto:'.str_replace('%40', '@', rawurlencode($this->email)).'?subject='.rawurlencode('Re: '.$this->subject);
    }

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
