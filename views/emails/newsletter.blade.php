<x-mail::message>
{!! $html !!}

@if($unsubscribeUrl)
<x-slot:subcopy>
{{ __('creopse::newsletter.why') }} [{{ __('creopse::newsletter.unsubscribe') }}]({{ $unsubscribeUrl }})
</x-slot:subcopy>
@endif
</x-mail::message>
