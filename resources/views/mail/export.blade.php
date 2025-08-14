<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    {!! str_replace(['@URL@', '@awsurl@'], [config('app.app_front_url'), $awsurl], $body) !!}
</body>
</html>
