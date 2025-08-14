<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@URL@', '@name@', '@company@', '@userRole@', '@problem@', '@email@', '@details@'], [config('app.app_front_url'), $name, $companyName, $roleName,$problem, $email, $details], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
