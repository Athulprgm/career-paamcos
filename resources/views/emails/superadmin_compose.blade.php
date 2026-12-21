@if(stripos(ltrim((string) $bodyHtml), '<!doctype') === 0 || stripos(ltrim((string) $bodyHtml), '<html') === 0)
{!! $bodyHtml !!}
@else
<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
</head>
<body style="margin:0;padding:16px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;font-size:14px;line-height:1.6;">
{!! $bodyHtml !!}
</body>
</html>
@endif
