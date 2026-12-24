@extends('reports.layout')
@php
  $ghs = fn ($v) => 'GHS '.number_format((float) $v, 2);
  $qty = function (int $pieces, int $perBox, int $boxes, int $loose) {
      if ($perBox <= 1) return $pieces.' pcs';
      return trim(($boxes ? $boxes.' box'.($boxes === 1 ? '' : 'es') : '').($boxes && $loose ? ' + ' : '').($loose || ! $boxes ? $loose.' pcs' : ''));
  };
  $t = $report['totals'];
@endphp
@section('title', 'Stock list')
@section('subtitle', 'as at '.$printed)
@section('body')
  <table class="tiles"><tr>
    <td><div class="label">In stock</div><div class="value">{{ $ghs($t['retail_value']) }}</div><div class="muted">{{ number_format($t['units']) }} pcs · {{ $t['products'] }} products</div></td>
    <td><div class="label">Sold so far</div><div class="value">{{ $ghs($t['sold_value']) }}</div><div class="muted">{{ number_format($t['sold_units']) }} pcs</div></td>
    @isset($t['cost_value'])<td><div class="label">Stock at buying price</div><div class="value">{{ $ghs($t['cost_value']) }}</div></td>@endisset
    <td><div class="label">Low / out of stock</div><div class="value">{{ $t['low_stock'] }} / {{ $t['out_of_stock'] }}</div></td>
  </tr></table>

  <table class="data">
    <thead><tr>
      <th>Product</th><th class="n">Piece price</th><th class="n">Box price</th>
      <th class="n">Received</th><th class="n">Sold</th><th class="n">Sold value</th><th class="n">On lease</th><th class="n">Remaining</th><th class="n">Stock value</th>
    </tr></thead>
    <tbody>
    @foreach (collect($report['products'])->groupBy('category') as $category => $rows)
      <tr class="group"><td colspan="9">{{ $category ?: 'No category' }}</td></tr>
      @foreach ($rows as $p)
        <tr>
          <td>{{ $p['name'] }}@if($p['size'] ?? null) <span class="muted">{{ $p['size'] }}</span>@endif
            @if($p['units_per_box'] > 1)<br><span class="muted">{{ $p['units_per_box'] }} pcs per box</span>@endif</td>
          <td class="n">{{ $ghs($p['selling_price']) }}</td>
          <td class="n">{{ isset($p['box_price']) ? $ghs($p['box_price']) : '—' }}</td>
          <td class="n">{{ number_format($p['received_qty'] ?? 0) }} pcs</td>
          <td class="n">{{ $qty($p['sold_qty'], $p['units_per_box'], $p['sold_boxes'], $p['sold_loose']) }}</td>
          <td class="n">{{ $ghs($p['sold_value']) }}</td>
          <td class="n">{{ ($p['leased_qty'] ?? 0) ? number_format($p['leased_qty']).' pcs' : '—' }}</td>
          <td class="n">{{ $qty($p['stock_on_hand'], $p['units_per_box'], $p['boxes'], $p['loose']) }}</td>
          <td class="n">{{ $ghs($p['retail_value']) }}</td>
        </tr>
      @endforeach
    @endforeach
    </tbody>
    <tfoot><tr>
      <td colspan="3">Total · {{ $t['products'] }} products</td>
      <td class="n">{{ number_format($t['received_units'] ?? 0) }} pcs</td>
      <td class="n">{{ number_format($t['sold_units']) }} pcs</td><td class="n">{{ $ghs($t['sold_value']) }}</td>
      <td class="n">{{ number_format($t['leased_units'] ?? 0) }} pcs</td>
      <td class="n">{{ number_format($t['units']) }} pcs</td><td class="n">{{ $ghs($t['retail_value']) }}</td>
    </tr></tfoot>
  </table>
@endsection
