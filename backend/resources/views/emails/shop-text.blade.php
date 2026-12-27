{{-- Plain text: nothing here is HTML, so nothing is escaped as HTML. --}}
{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($code)
Code: {!! $code !!}

@endif
@foreach ($rows as [$label, $value])
{!! $label !!}: {!! $value !!}
@endforeach
@if ($button)
{!! $button['label'] !!}: {!! $button['url'] !!}
@endif
@foreach ($after as $line)
{!! $line !!}
@endforeach

-- 
Sent by {!! $shop !!} · ShopStock. You get this email because you have an account. Choose which emails you get in the app: More → Email & notifications.
