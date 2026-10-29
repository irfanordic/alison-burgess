<x-mail::message>
# Join {{ $invitation->firm->name }}

{{ $invitation->inviter->name }} has invited you to join **{{ $invitation->firm->name }}** as a **{{ $invitation->role->label() }}**.

<x-mail::button :url="$acceptUrl">
Accept invitation
</x-mail::button>

This link works once and expires on {{ $invitation->expires_at->toFormattedDayDateString() }}. If you weren't expecting it, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
