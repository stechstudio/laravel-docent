{{-- Markdown mail: keep every line flush left, or Markdown reads it as code.
     Visitor text always goes through $text(), which escapes it for both HTML
     and Markdown. --}}
<x-mail::message>
{{ __('docent::ui.contact.mail_intro', ['site' => $siteName]) }}

# {{ $text($submission['subject'], true) }}

{{ $text($submission['message']) }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('docent::ui.contact.mail_from') }}** | {{ $text($submission['name'], true) }} &lt;{{ $text($submission['email'], true) }}&gt; |
@foreach($submission['fields'] as $field)
@if($field['display'] !== '')
| **{{ $text($field['label'], true) }}** | {{ $text($field['display'], true) }} |
@endif
@endforeach
@if($submission['page']['url'])
| **{{ __('docent::ui.contact.mail_sent_from') }}** | <a href="{{ $submission['page']['url'] }}">{{ $text($submission['page']['url'], true) }}</a> |
@endif
@if($submission['host_url'])
| **{{ __('docent::ui.contact.mail_host_page') }}** | <a href="{{ $submission['host_url'] }}">{{ $text($submission['host_url'], true) }}</a> |
@endif
@if($submission['user'])
| **{{ __('docent::ui.contact.mail_signed_in') }}** | {{ $text(class_basename($submission['user']['type']).' #'.$submission['user']['id'], true) }} |
@endif
@if($submission['user_agent'])
| **{{ __('docent::ui.contact.mail_browser') }}** | {{ $text($submission['user_agent'], true) }} |
@endif
</x-mail::table>

{!! __('docent::ui.contact.mail_reply_hint', ['name' => (string) $text($submission['name'], true)]) !!}
</x-mail::message>
