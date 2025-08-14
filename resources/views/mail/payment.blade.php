<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@URL@', '@email@', '@role@', '@token@', '@amount@'],[config('app.app_front_url'), $email, $role, $token, $amount], $body) !!}
    @if($type === 'paymentsuccess' || $type === 'paymentcredited')
        @include('mail.commons.footer')
    @else
        <br>
        <p>aithentic Support Team</p>
    @endif
</body>
</html>
