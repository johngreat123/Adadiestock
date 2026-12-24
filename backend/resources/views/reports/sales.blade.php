@extends('reports.layout')
@php
  $ghs = fn ($v) => 'GHS '.number_format((float) $v, 2);
  $t = $report['totals'];
  $date = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->format('D j M Y');
@endphp
@section('title', 'Sales report')
@section('subtitle', $date($report['from']).' – '.$date($report['to']))
@section('body')
  <table class="tiles"><tr>
    <td><div class="label">Net sales</div><div class="value">{{ $ghs($t['net_sales']) }}</div><div class="muted">after returns</div></td>
    <td><div class="label">Sales</div><div class="value">{{ number_format($t['sales_count']) }}</div><div class="muted">avg {{ $ghs($t['average_sale']) }}</div></td>
    <td><div class="label">Pieces sold</div><div class="value">{{ number_format($t['units']) }}</div><div class="muted">{{ $t['returned_units'] }} returned · {{ $ghs($t['returns_value']) }}</div></td>
    @isset($t['profit'])<td><div class="label">Profit</div><div class="value">{{ $ghs($t['profit']) }}</div></td>@endisset
  </tr></table>

  @php
    $chartDays = array_slice(array_values($report['daily']), -31);
    $chartMax = max(1, ...array_map(fn ($d) => (float) $d['total'], $chartDays ?: [['total' => 1]]));
  @endphp
  @if (count(array_filter($chartDays, fn ($d) => $d['count'] > 0)) > 0)
  <h2>Sales per day{{ count($report['daily']) > 31 ? ' (last 31 days)' : '' }}</h2>
  <table class="chart" style="width:100%;border-collapse:collapse;margin-bottom:6px;">
    @foreach ($chartDays as $d)
      <tr>
        <td style="width:70px;font-size:9px;color:#6b665c;padding:1px 6px 1px 0;white-space:nowrap;">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('D j M') }}</td>
        <td style="padding:1px 0;">
          @if ((float) $d['total'] > 0)
            <div style="height:9px;width:{{ max(1, round((float) $d['total'] / $chartMax * 100)) }}%;background:#1c1c1c;border-radius:0 3px 3px 0;"></div>
          @else
            <div style="height:9px;width:1px;background:#d8d2c4;"></div>
          @endif
        </td>
        <td style="width:90px;font-size:9px;text-align:right;padding:1px 0 1px 6px;white-space:nowrap;">{{ (float) $d['total'] > 0 ? $ghs($d['total']) : '–' }}</td>
      </tr>
    @endforeach
  </table>
  @endif

  <h2>Top products</h2>
  <table class="data">
    <thead><tr><th>Product</th><th class="n">Pieces</th><th class="n">Total</th></tr></thead>
    <tbody>@foreach ($report['top_products'] as $p)
      <tr><td>{{ $p['name'] }} @if($p['size'])<span class="muted">{{ $p['size'] }}</span>@endif</td><td class="n">{{ $p['units'] }}</td><td class="n">{{ $ghs($p['total']) }}</td></tr>
    @endforeach</tbody>
  </table>

  <h2>By category</h2>
  <table class="data">
    <thead><tr><th>Category</th><th class="n">Pieces</th><th class="n">Total</th></tr></thead>
    <tbody>@foreach ($report['by_category'] as $c)
      <tr><td>{{ $c['name'] }}</td><td class="n">{{ $c['units'] }}</td><td class="n">{{ $ghs($c['total']) }}</td></tr>
    @endforeach</tbody>
  </table>

  <h2>Day by day</h2>
  <table class="data">
    <thead><tr><th>Day</th><th class="n">Sales</th><th class="n">Pieces</th>@isset($t['profit'])<th class="n">Profit</th>@endisset<th class="n">Total</th></tr></thead>
    <tbody>@foreach (array_filter($report['daily'], fn ($d) => $d['count'] > 0) as $d)
      <tr><td>{{ $date($d['date']) }}</td><td class="n">{{ $d['count'] }}</td><td class="n">{{ $d['units'] }}</td>@isset($t['profit'])<td class="n">{{ $ghs($d['profit'] ?? 0) }}</td>@endisset<td class="n">{{ $ghs($d['total']) }}</td></tr>
    @endforeach</tbody>
    <tfoot><tr><td>Total</td><td class="n">{{ $t['sales_count'] }}</td><td class="n">{{ $t['units'] }}</td>@isset($t['profit'])<td class="n">{{ $ghs($t['profit']) }}</td>@endisset<td class="n">{{ $ghs($t['net_sales']) }}</td></tr></tfoot>
  </table>
@endsection
