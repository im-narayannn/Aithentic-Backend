<!DOCTYPE html>
<html>

<head>
    <title></title>
</head>

<body>
    @include('mail.commons.header')
    {!! str_replace(['@URL@', '@user@'], [config('app.app_front_url'), $name], $body) !!}
    @include('mail.commons.footer')
</body>

</html>