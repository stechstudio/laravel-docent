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
     * @param  list<array{label: string, text: ?string, url: ?string}>  $details  Rows from `Docent::contactDetails()` callbacks, resolved before queueing. A link with no text shows its shortened URL.
     */
    public function __construct(
        public readonly array $submission,
        public readonly string $siteName,
        public readonly string $subjectLine,
        public readonly array $details = [],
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
            'html' => static fn (mixed $value): HtmlString => self::escapeHtml($value),
            'rows' => $this->rows(),
        ]);
    }

    /**
     * The details under the message, in order. `value` is what the HTML part
     * shows and `plain` what the text part shows: a link or browser reads
     * short in HTML and in full in plain text.
     *
     * @return list<array{label: string, value: string, plain: string, url: ?string, note: ?string}>
     */
    public function rows(): array
    {
        $submission = $this->submission;
        $name = trim((string) $submission['name']);
        $email = (string) $submission['email'];
        $from = $name === '' ? $email : $name.' <'.$email.'>';

        $rows = [self::row(
            __('docent::ui.contact.mail_from'),
            $from,
            note: $submission['user'] === null ? null : __('docent::ui.contact.mail_signed_in'),
        )];

        foreach ($submission['fields'] as $field) {
            if ($field['display'] !== '') {
                $rows[] = self::row($field['label'], $field['display']);
            }
        }

        if ($submission['page']['url']) {
            $rows[] = self::link(__('docent::ui.contact.mail_sent_from'), $submission['page']['url']);
        }

        if ($submission['host_url']) {
            $rows[] = self::link(__('docent::ui.contact.mail_host_page'), $submission['host_url']);
        }

        foreach ($this->details as $detail) {
            $rows[] = $detail['url'] === null
                ? self::row($detail['label'], (string) $detail['text'])
                : self::link($detail['label'], $detail['url'], $detail['text']);
        }

        if ($submission['user_agent']) {
            $rows[] = self::row(
                __('docent::ui.contact.mail_browser'),
                self::browserName($submission['user_agent']),
                plain: $submission['user_agent'],
            );
        }

        return $rows;
    }

    /**
     * A browser string as a person would say it, such as "Chrome 158 on
     * macOS", or the string itself when it is not one we recognise. The
     * operating system's version is left out because browsers freeze it.
     */
    public static function browserName(string $userAgent): string
    {
        $browsers = [
            'Edge' => '#Edg(?:e|A|iOS)?/(\d+)#',
            'Opera' => '#(?:OPR|OPiOS)/(\d+)#',
            'Samsung Internet' => '#SamsungBrowser/(\d+)#',
            'Firefox' => '#(?:Firefox|FxiOS)/(\d+)#',
            'Chrome' => '#(?:Chrome|CriOS)/(\d+)#',
            'Safari' => '#Version/(\d+)[\d.]* (?:Mobile/\S+ )?Safari/#',
        ];

        $systems = [
            'iOS' => '#iPhone|iPad|iPod#',
            'Android' => '#Android#',
            'ChromeOS' => '#CrOS#',
            'Windows' => '#Windows#',
            'macOS' => '#Macintosh|Mac OS X#',
            'Linux' => '#Linux#',
        ];

        $browser = null;

        foreach ($browsers as $name => $pattern) {
            if (preg_match($pattern, $userAgent, $match) === 1) {
                $browser = $name.' '.$match[1];
                break;
            }
        }

        if ($browser === null) {
            return $userAgent;
        }

        foreach ($systems as $name => $pattern) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $browser.' on '.$name;
            }
        }

        return $browser;
    }

    /**
     * A URL short enough to read in a table cell: the host and path, with no
     * scheme, query, or fragment. The link itself keeps the full address.
     */
    public static function linkText(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return $url;
        }

        return $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').rtrim($parts['path'] ?? '', '/');
    }

    /**
     * Text for a raw HTML block, where Markdown is not parsed: escaped as
     * HTML, with line breaks as <br> so a blank line cannot end the block.
     */
    public static function escapeHtml(mixed $value): HtmlString
    {
        $text = str_replace(["\r\n", "\r"], "\n", is_scalar($value) ? (string) $value : '');

        return new HtmlString(implode('<br>', array_map(e(...), explode("\n", $text))));
    }

    /** @return array{label: string, value: string, plain: string, url: ?string, note: ?string} */
    private static function row(string $label, string $value, ?string $plain = null, ?string $note = null): array
    {
        return ['label' => $label, 'value' => $value, 'plain' => $plain ?? $value, 'url' => null, 'note' => $note];
    }

    /** @return array{label: string, value: string, plain: string, url: ?string, note: ?string} */
    private static function link(string $label, string $url, ?string $text = null): array
    {
        return ['label' => $label, 'value' => $text ?? self::linkText($url), 'plain' => $url, 'url' => $url, 'note' => null];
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
