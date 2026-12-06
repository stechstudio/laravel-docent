{{-- Plain-text alternative. Visitor text is printed raw: this part is never
     rendered as HTML or Markdown, so escaping would only show up as noise. --}}
{!! __('docent::ui.contact.mail_intro', ['site' => $siteName]) !!}

{!! $submission['subject'] !!}

{!! $submission['message'] !!}

{!! __('docent::ui.contact.mail_from') !!}: {!! $submission['name'] !!} <{!! $submission['email'] !!}>
@foreach($submission['fields'] as $field)
@if($field['display'] !== '')
{!! $field['label'] !!}: {!! $field['display'] !!}
@endif
@endforeach
@if($submission['page']['url'])
{!! __('docent::ui.contact.mail_sent_from') !!}: {!! $submission['page']['url'] !!}
@endif
@if($submission['host_url'])
{!! __('docent::ui.contact.mail_host_page') !!}: {!! $submission['host_url'] !!}
@endif
@if($submission['user'])
{!! __('docent::ui.contact.mail_signed_in') !!}: {!! class_basename($submission['user']['type']).' #'.$submission['user']['id'] !!}
@endif
@if($submission['user_agent'])
{!! __('docent::ui.contact.mail_browser') !!}: {!! $submission['user_agent'] !!}
@endif

{!! __('docent::ui.contact.mail_reply_hint', ['name' => $submission['name']]) !!}
