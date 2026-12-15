{{-- Form emails (Contact > Forms). Tables and inline styles, because email apps ignore most CSS. --}}
<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f8;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#0f1b2d;padding:18px 24px;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:bold;color:#ffffff;">
                            {{ config('app.name') }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:24px;color:#0f1b2d;">
                            {!! nl2br(e($body)) !!}
                        </td>
                    </tr>
                    @if ($footer)
                        <tr>
                            <td style="padding:16px 24px;border-top:1px solid #e3e7ec;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#5b6675;">
                                @foreach ($footer as $line)
                                    {{ $line }}<br>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
