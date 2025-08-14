<!DOCTYPE html>
<html>
<head>
	<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@enddate@', '@URL@', '@logo@'], [$enddate, config('app.app_front_url'), $logo], $template) !!}
    @include('mail.commons.footer')
</body>

</html>
