<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@FirstName@', '@LastName@', '@Email@', '@Mobile@'], [$firstName, $lastName, $email, $phone], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
