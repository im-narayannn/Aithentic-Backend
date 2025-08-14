
<!DOCTYPE html>
<html>
<head>
	<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title></title>
</head>
<body>
	@include('mail.commons.header')
	{!! str_replace(['@URL@', '@email@', '@token@'], [config('app.app_front_url'), $email, $token], $body) !!}
	@include('mail.commons.footer')
</body>
</html>
