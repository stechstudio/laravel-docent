{{-- Markdown mail: keep every line flush left, or Markdown reads it as code.
     The body is raw HTML blocks, where Markdown is not parsed, so visitor
     text goes through $html(), which escapes HTML and turns line breaks into
     <br> so a blank line cannot end a block. Link text is escaped with e()
     and may break after any slash. Styles are inline because the host
     application's mail theme is unknown, and its paragraph color is often a
     muted gray. --}}
<x-mail::message>
<div style="margin: 0 0 8px; color: #111827; font-size: 16px; font-weight: 600; line-height: 24px;">{{ $html($submission['subject']) }}</div>
<div style="color: #111827; font-size: 15px; line-height: 24px;">{{ $html($submission['message']) }}</div>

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
