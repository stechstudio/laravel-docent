{{-- Plain-text alternative. Visitor text is printed raw: this part is never
     rendered as HTML or Markdown, so escaping would only show up as noise.
     Links and the browser appear in full here. The subject is the email's
     own subject line. --}}
{!! $submission['message'] !!}

@foreach ($rows as $row)
{!! $row['label'] !!}: {!! $row['plain'] !!}{!! $row['note'] ? ' ('.$row['note'].')' : '' !!}
@endforeach

{!! __('docent::ui.contact.mail_reply_hint', ['name' => $submission['name'] !== '' ? $submission['name'] : $submission['email']]) !!}
