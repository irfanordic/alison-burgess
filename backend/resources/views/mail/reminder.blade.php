<x-mail::message>
# {{ $reminder->whenLabel() }}

**{{ $reminder->title }}**
{{ ucfirst($reminder->kind()) }} · due **{{ $reminder->due_on->format('l, F j, Y') }}**

Matter {{ $reminder->matter->reference }} — {{ $reminder->matter->title }}

<x-mail::button :url="$matterUrl">
Open the matter
</x-mail::button>

You get this because you're responsible for this matter or assigned to this task. Reminder days are set by your firm's owner.

{{ config('app.name') }}
</x-mail::message>
