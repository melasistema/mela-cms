@use('Melasistema\MelaCms\Labels')
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $site }}
</x-mail::header>
</x-slot:header>

{{ Labels::get('password_reset.mail_text', ['site' => $site]) }}

<x-mail::button :url="$url">
{{ Labels::get('password_reset.mail_action') }}
</x-mail::button>

{{ Labels::get('password_reset.mail_expires', ['minutes' => $minutes]) }}

{{ Labels::get('password_reset.mail_ignore') }}

<x-slot:subcopy>
<x-mail::subcopy>
<{!! $url !!}>
</x-mail::subcopy>
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>
{{ $site }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
