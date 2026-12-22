<x-mail::message>
# {{ __("mail.{$template}.heading") }}

{{ __("mail.{$template}.body") }}

@isset($data['url'])
<x-mail::button :url="$data['url']">
{{ __("mail.{$template}.button") }}
</x-mail::button>
@endisset

{{ __('mail.ignore') }}

{{ __('mail.signature') }}
</x-mail::message>
