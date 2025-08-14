<!DOCTYPE html>
<html lang="en">
<head>
    <title>Partner Register</title>
</head>
<body>
    @include('mail.commons.header')
    @if(!$contractId)
        {!! str_replace(['@clientName@', '@URL@', '@emailrole@','@token@'],[$clientName, config('app.app_front_url'),$email.'/'.$role.'/'.$countrycode.'/'.$phone.'/'.$token.'/'.$company],$body) !!}
    @else
        {!! str_replace(['@clientName@', '@URL@', '@emailrole@','@token@'],[$clientName, config('app.app_front_url'),$email.'/'.$role.'/'.$countrycode.'/'.$phone.'/'.$token.'/'.$company.'/'.$contractId.'/accept-contract/partner'],$body) !!}
    @endif
    @include('mail.commons.footer')
</body>
</html>
