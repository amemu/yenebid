<x-mail::message>
# {{ $title }}

{{ $body }}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
Open
</x-mail::button>
@endif

YeneBid records this notice in your account as well. A failed email does not change a completed wallet transaction.
</x-mail::message>
