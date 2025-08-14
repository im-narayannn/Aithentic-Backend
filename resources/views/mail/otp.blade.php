<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace('@OTP@',$otp,$body) !!}
    @include('mail.commons.footer')
</body>
</html>
