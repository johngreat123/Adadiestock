<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
  @page { margin: 22mm 14mm 18mm 14mm; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #1d1b16; }
  h1 { font-size: 17pt; margin: 0 0 2pt 0; }
  .muted { color: #7a756b; }
  .head { border-bottom: 2pt solid #1d1b16; padding-bottom: 6pt; margin-bottom: 10pt; }
  .tiles { width: 100%; border-collapse: separate; border-spacing: 6pt 0; margin: 0 -6pt 12pt -6pt; }
  .tiles td { background: #f6f1e4; padding: 7pt 9pt; width: 25%; vertical-align: top; }
  .tiles .label { font-size: 8pt; color: #7a756b; }
  .tiles .value { font-size: 12pt; font-weight: bold; margin-top: 2pt; white-space: nowrap; }
  .tiles .muted { font-size: 8pt; }
  table.data { width: 100%; border-collapse: collapse; }
  table.data th { text-align: left; font-size: 8pt; color: #7a756b; font-weight: normal; border-bottom: 1pt solid #1d1b16; padding: 4pt 4pt; }
  table.data td { border-bottom: 0.5pt solid #e5dfd0; padding: 4pt 4pt; vertical-align: top; }
  table.data .n { text-align: right; white-space: nowrap; }
  table.data tr.group td { background: #f6f1e4; font-weight: bold; }
  table.data tfoot td { border-top: 1.5pt solid #1d1b16; border-bottom: none; font-weight: bold; }
  h2 { font-size: 11pt; margin: 14pt 0 5pt 0; }
  .foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #7a756b; }
</style>
</head>
<body>
  <div class="foot">{{ $shop }} · printed {{ $printed }}</div>
  <div class="head">
    <h1>@yield('title')</h1>
    <div class="muted">{{ $shop }} · @yield('subtitle')</div>
  </div>
  @yield('body')
</body>
</html>
