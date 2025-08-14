<!DOCTYPE html>
<html>
<head>
	<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title></title>
</head>
<body>
    {!! str_replace(['@Id@', '@User@'], [$assetId, $user], $template) !!}
</body>
</html>