<!DOCTYPE html>
<html>
<head>
	<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.1/css/all.min.css">
    <!-- CSS only -->
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@logo@','@subject@','@URL@' ], [$logo , $subject ,config('app.app_front_url') ], $template) !!}
    @include('mail.commons.footer')
</body>

</html>
