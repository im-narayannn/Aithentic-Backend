<!DOCTYPE html>
<html>
<head>
	<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@startDate@', '@URL@', '@endDate@'], [$startDate, config('app.app_front_url'), $endDate],$template) !!}
    @include('mail.commons.footer')
</body>

</html>