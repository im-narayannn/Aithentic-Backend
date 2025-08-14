<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@CompanyName@', '@URL@', '@email@', '@token@', '@contractId@'], [$CompanyName, config('app.app_front_url'), $email, $token, $contractId.'/accept-contract' ], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
