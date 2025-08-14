<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@URL@', '@email@'], [config('app.app_front_url'), $email], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
