{{ $heading }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($code)
Code: {{ $code }}

@endif
@foreach ($rows as [$label, $value])
{{ $label }}: {{ $value }}
@endforeach
@if ($button)
{{ $button['label'] }}: {{ $button['url'] }}
@endif
@foreach ($after as $line)
{{ $line }}
@endforeach

— {{ $shop }} · ShopStock
