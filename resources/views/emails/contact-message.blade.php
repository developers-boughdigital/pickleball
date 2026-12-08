New message from the contact form on {!! config('app.name') !!}.

@foreach ($contact->fields as $field)
{!! $field['label'] !!}:
{!! $field['value'] !== '' ? $field['value'] : '(left blank)' !!}

@endforeach
---
Sent {!! $contact->created_at->timezone(config('app.timezone'))->format('j M Y, g:ia') !!}{!! $contact->user ? ' by '.$contact->user->name.' (signed in)' : '' !!}.
@if ($contact->email)
Reply to this email to answer {!! $contact->name ?: $contact->email !!}.
@endif
All messages: {!! route('admin.contact') !!}
