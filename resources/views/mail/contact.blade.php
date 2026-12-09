{{-- Markdown mail: keep every line flush left, or Markdown reads it as code.
     The subject and message are Markdown, so visitor text there goes through
     $text(), which escapes it for HTML and Markdown. The details table is one
     raw HTML block, where Markdown is not parsed, so its text goes through
     $html() instead, which escapes HTML and never emits a blank line; link
     text is escaped with e() and may break after any slash. Styles
     are inline because the host application's mail theme is unknown. --}}
<x-mail::message>
# {{ $text($submission['subject'], true) }}

{{ $text($submission['message']) }}

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width: 100%; margin: 28px 0 24px; border-top: 1px solid #e5e7eb; border-collapse: collapse;">
@foreach ($rows as $row)
<tr>
<td style="padding: 10px 20px 0 0; width: 1%; white-space: nowrap; vertical-align: top; color: #6b7280; font-size: 14px; line-height: 20px;">{{ $html($row['label']) }}</td>
<td style="padding: 10px 0 0; vertical-align: top; color: #111827; font-size: 14px; line-height: 20px; word-break: break-word; overflow-wrap: anywhere;">@if ($row['url'])<a href="{{ $row['url'] }}" style="color: inherit; text-decoration: underline; word-break: break-word;">{!! str_replace('/', '/<wbr>', e($row['value'])) !!}</a>@elseif ($row['plain'] !== $row['value'])<span title="{{ $row['plain'] }}">{{ $html($row['value']) }}</span>@else{{ $html($row['value']) }}@endif @if ($row['note'])<span style="color: #6b7280; white-space: nowrap;">&middot; {{ $html($row['note']) }}</span>@endif</td>
</tr>
@endforeach
</table>

<p style="margin: 0; color: #6b7280; font-size: 13px; line-height: 20px;">{{ __('docent::ui.contact.mail_reply_hint', ['name' => $submission['name'] !== '' ? $submission['name'] : $submission['email']]) }}</p>
</x-mail::message>
