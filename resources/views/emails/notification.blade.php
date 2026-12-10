<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $subject }}</title>
    <style>
        @media only screen and (max-width: 600px) {
            .email-padding { padding-left: 22px !important; padding-right: 22px !important; }
            .email-title { font-size: 26px !important; }
            .detail-label, .detail-value { display: block !important; width: auto !important; }
            .detail-label { padding-bottom: 4px !important; }
            .detail-value { padding: 0 20px 16px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f0f3f7; color:#24364b; font-family:Arial,Helvetica,sans-serif; -webkit-text-size-adjust:100%;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; mso-hide:all;">{{ $notificationTitle }} · {{ $reference }} — Consultez les détails dans votre application SMQ.</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f0f3f7;">
        <tr>
            <td align="center" style="padding:36px 12px;">
                <!--[if mso]><table role="presentation" width="620" align="center"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:620px; background-color:#ffffff; border:1px solid #dfe6ee; border-radius:12px; overflow:hidden;">
                    <tr>
                        <td class="email-padding" style="padding:25px 36px; background-color:#142f48; border-top:4px solid #25b6a2;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="color:#ffffff; font-size:25px; font-weight:bold; letter-spacing:2px;">SMQ</td>
                                    <td align="right" style="color:#b9cbdc; font-size:11px; line-height:1.6;">SYSTÈME DE MANAGEMENT<br>DE LA QUALITÉ</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-padding" style="padding:34px 36px 24px;">
                            <p style="margin:0 0 12px; color:#168375; font-size:11px; font-weight:bold; letter-spacing:1.5px;">SUIVI QUALITÉ</p>
                            <h1 class="email-title" style="margin:0 0 22px; color:#142f48; font-size:30px; line-height:1.25;">{{ $notificationTitle }}</h1>
                            <p style="margin:0 0 12px; font-size:15px; line-height:1.7;">{{ $greeting }}</p>
                            @foreach ($introLines as $line)
                                <p style="margin:0 0 12px; font-size:15px; line-height:1.7;">{{ $line }}</p>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <td class="email-padding" style="padding:0 36px 28px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #dfe6ee; border-radius:8px;">
                                <tr>
                                    <td colspan="2" style="padding:18px 20px; background-color:#f5f8fb; border-bottom:1px solid #dfe6ee;">
                                        <p style="margin:0 0 6px; color:#60758a; font-size:11px; font-weight:bold; letter-spacing:1px;">RÉFÉRENCE DU DOSSIER</p>
                                        <p style="margin:0; color:#142f48; font-family:Consolas,'Courier New',monospace; font-size:22px; font-weight:bold; overflow-wrap:anywhere;">{{ $reference }}</p>
                                    </td>
                                </tr>
                                @foreach ($details as $label => $value)
                                    @if (filled($value))
                                        <tr>
                                            <td class="detail-label" width="130" valign="top" style="padding:15px 20px; color:#60758a; font-size:13px; line-height:1.7;">{{ $label }}</td>
                                            <td class="detail-value" valign="top" style="padding:15px 20px 15px 0; color:#24364b; font-size:14px; line-height:1.7; overflow-wrap:anywhere; word-break:break-word; white-space:pre-line;">{{ $value }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-padding" style="padding:0 36px 30px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#edf8f5; border-left:3px solid #25b6a2;">
                                <tr>
                                    <td style="padding:18px 20px;">
                                        <p style="margin:0 0 8px; color:#146b60; font-size:14px; font-weight:bold;">À consulter dans l’application SMQ</p>
                                        <p style="margin:0 0 12px; color:#355c58; font-size:13px; line-height:1.7;">{{ $instructions }}</p>
                                        <p style="margin:0; color:#146b60; font-family:Consolas,'Courier New',monospace; font-size:17px; font-weight:bold; overflow-wrap:anywhere;">{{ $reference }}</p>
                                    </td>
                                </tr>
                            </table>
                            @foreach ($outroLines as $line)
                                <p style="margin:18px 0 0; font-size:14px; line-height:1.7;">{{ $line }}</p>
                            @endforeach
                            <p style="margin:26px 0 0; color:#60758a; font-size:13px; line-height:1.7;">Cordialement,<br><strong style="color:#24364b;">L’équipe SMQ</strong></p>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-padding" style="padding:20px 36px; border-top:1px solid #e6ecf2; background-color:#fafbfd; color:#7b8b9d; font-size:11px; line-height:1.7;">Notification automatique de l’application SMQ.<br>Retrouvez le suivi de ce dossier directement dans votre application.</td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
