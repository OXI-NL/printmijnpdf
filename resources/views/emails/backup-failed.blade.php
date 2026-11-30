<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Back-up mislukt - {{ $site }}</title>
</head>
<body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; background-color: #f0f2f5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f0f2f5; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 580px; background: white; border-radius: 20px; overflow: hidden;">
                    <tr>
                        <td bgcolor="#1e293b" style="background: #1e293b; padding: 24px 30px; color: white; font-size: 18px; font-weight: 600;">
                            Back-up mislukt
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 30px; color: #1e293b; font-size: 15px; line-height: 1.6;">
                            <p style="margin: 0 0 16px;">De back-up van <strong>{{ $site }}</strong> naar Dropbox is niet gelukt.</p>

                            <p style="margin: 0 0 6px; color: #64748b; font-size: 13px;">Wanneer</p>
                            <p style="margin: 0 0 16px;">{{ ($run->started_at ?? now())->format('d-m-Y H:i') }}</p>

                            <p style="margin: 0 0 6px; color: #64748b; font-size: 13px;">Reden</p>
                            <p style="margin: 0 0 16px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 12px 14px;">{{ $run->message }}</p>

                            <p style="margin: 0 0 6px; color: #64748b; font-size: 13px;">Laatste gelukte back-up</p>
                            <p style="margin: 0 0 20px;">
                                @if($lastSucceeded)
                                    {{ $lastSucceeded->finished_at->format('d-m-Y H:i') }} ({{ $lastSucceeded->sizeLabel() }})
                                @else
                                    Er is nog geen back-up gelukt.
                                @endif
                            </p>

                            <p style="margin: 0 0 20px;">De site probeert het de volgende nacht opnieuw. Wat sinds de laatste gelukte back-up is binnengekomen, staat tot die tijd alleen op de server.</p>

                            <p style="margin: 0;"><a href="{{ $url }}" style="display: inline-block; background: #e63946; color: white; text-decoration: none; padding: 12px 20px; border-radius: 10px; font-weight: 600;">Naar Admin → Back-up</a></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
