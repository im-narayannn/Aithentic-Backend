<!DOCTYPE html>
<html lang="en">
<head>
    <title>Register</title>
</head>
<body>
    @include('mail.commons.header')
    @if($type != 'Contract')
        {!! str_replace(['@URL@', '@email@', '@token@', '@userRole@'],[config('app.app_front_url'), $email, $token, $roleName],$body) !!}
    @else
        {!!str_replace(['@URL@', '@email@', '@token@', '@userRole@'], [config('app.app_front_url'), $email, $token.'/'.$contractId.'/accept-contract', $roleName],$body)!!}
    @endif
    @include('mail.commons.footer')
</body>

</html>
