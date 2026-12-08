<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $texts['subject'] }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f4f5;padding:32px 0;">
  <tr>
    <td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">

        <!-- Header -->
        <tr>
          <td style="background-color:{{ $config['accentColor'] ?? '#2563EB' }};padding:24px 32px;text-align:center;">
            @if(!empty($config['logoUrl']))
              <img src="{{ $config['logoUrl'] }}" alt="{{ $config['storeName'] ?? 'Guinnu Atacadão' }}" style="max-height:40px;max-width:200px;">
            @else
              <span style="color:#ffffff;font-size:20px;font-weight:bold;letter-spacing:1px;">{{ $config['storeName'] ?? 'Guinnu Atacadão' }}</span>
            @endif
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:40px 32px;">
            <h1 style="margin:0 0 8px;font-size:24px;color:#111827;">{{ $texts['title'] }}</h1>
            <p style="margin:0 0 24px;font-size:16px;color:#374151;">{{ $texts['greeting'] }}</p>
            <p style="margin:0 0 32px;font-size:15px;color:#4b5563;line-height:1.6;">{{ $texts['intro'] }}</p>

            @if(!empty($actionUrl))
            <table cellpadding="0" cellspacing="0">
              <tr>
                <td style="border-radius:6px;background-color:{{ $config['accentColor'] ?? '#2563EB' }};">
                  <a href="{{ $actionUrl }}"
                     style="display:inline-block;padding:12px 28px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:600;">
                    {{ $texts['buttonLabel'] ?? 'Acessar' }}
                  </a>
                </td>
              </tr>
            </table>
            @endif
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background-color:#f9fafb;padding:24px 32px;border-top:1px solid #e5e7eb;">
            <p style="margin:0 0 4px;font-size:12px;color:#6b7280;text-align:center;">
              {{ $config['storeName'] ?? 'Guinnu Atacadão' }}
              @if(!empty($config['storeAddress'])) · {{ $config['storeAddress'] }} @endif
            </p>
            <p style="margin:0;font-size:12px;color:#6b7280;text-align:center;">
              @if(!empty($config['storePhone'])) {{ $config['storePhone'] }} · @endif
              @if(!empty($config['contactEmail']))
              <a href="mailto:{{ $config['contactEmail'] }}" style="color:#6b7280;">{{ $config['contactEmail'] }}</a>
              @endif
              @if(!empty($config['storeWebsite'])) · <a href="{{ $config['storeWebsite'] }}" style="color:#6b7280;">{{ $config['storeWebsite'] }}</a> @endif
            </p>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>
</body>
</html>
