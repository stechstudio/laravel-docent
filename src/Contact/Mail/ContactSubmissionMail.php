<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\HtmlString;
use STS\Docent\Contact\ContactSubmission;

/**
 * The email support receives. It carries plain data rather than the
 * submission object, so it queues without serializing a user model, and it
 * sets Reply-To to the visitor so answering is one click.
 */
final class ContactSubmissionMail extends Mailable
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $submission  {@see ContactSubmission::toArray()}
     */
    public function __construct(
        public readonly array $submission,
        public readonly string $siteName,
        public readonly string $subjectLine,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address((string) $this->submission['email'], (string) $this->submission['name'])],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'docent::mail.contact', text: 'docent::mail.contact-text', with: [
            'text' => static fn (mixed $value, bool $inline = false): HtmlString => self::escapeText($value, $inline),
        ]);
    }

    /**
     * Visitor text, made safe for a Markdown email: escaped as HTML, with
     * every character Markdown would act on backslash-escaped so a message
     * cannot inject links, headings, or tables. Leading indentation is dropped
     * so it cannot turn into a code block. Inline text (a table cell) keeps
     * its line breaks as <br>.
     */
    public static function escapeText(mixed $value, bool $inline = false): HtmlString
    {
        $text = str_replace(["\r\n", "\r"], "\n", is_scalar($value) ? (string) $value : '');
        $lines = array_map(static fn (string $line): string => e(preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~=:])/', '\\\\$1', ltrim($line)) ?? ''), explode("\n", $text));

        return new HtmlString(implode($inline ? '<br>' : "<br>\n", $lines));
    }
}
