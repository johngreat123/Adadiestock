<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#f6f2e9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1c1c;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f6f2e9;padding:24px 12px;">
<tr><td align="center">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;">
    <tr><td style="padding:0 8px 16px;">
      <span style="display:inline-block;background:#1c1c1c;color:#f9e26b;font-weight:700;font-size:15px;padding:8px 14px;border-radius:999px;">{{ $shop }}</span>
    </td></tr>
    <tr><td style="background:#ffffff;border-radius:24px;padding:28px 24px;">
      <h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;">{{ $heading }}</h1>
      @foreach ($lines as $line)
        <p style="margin:0 0 12px;font-size:15.5px;line-height:1.55;">{{ $line }}</p>
      @endforeach
      @if ($code)
        <div style="margin:18px 0;text-align:center;">
          <span style="display:inline-block;background:#f9e26b;border-radius:16px;padding:14px 22px;font-size:32px;font-weight:700;letter-spacing:8px;">{{ $code }}</span>
        </div>
      @endif
      @if ($rows)
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:14px 0;border-collapse:collapse;">
          @foreach ($rows as [$label, $value])
            <tr>
              <td style="padding:8px 0;border-bottom:1px solid #ece6d8;color:#6b665c;font-size:14px;">{{ $label }}</td>
              <td style="padding:8px 0;border-bottom:1px solid #ece6d8;text-align:right;font-weight:600;font-size:14px;">{{ $value }}</td>
            </tr>
          @endforeach
        </table>
      @endif
      @if ($button)
        <div style="margin:20px 0 8px;">
          <a href="{{ $button['url'] }}" style="display:inline-block;background:#1c1c1c;color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:14px 26px;border-radius:999px;">{{ $button['label'] }}</a>
        </div>
      @endif
      @foreach ($after as $line)
        <p style="margin:12px 0 0;font-size:13.5px;line-height:1.5;color:#6b665c;">{{ $line }}</p>
      @endforeach
    </td></tr>
    <tr><td style="padding:16px 8px;font-size:12px;color:#8a8478;line-height:1.5;">
      Sent by {{ $shop }} · ShopStock. You get this email because you have an account. You can change which emails you get in the app: More → Email &amp; notifications.
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
