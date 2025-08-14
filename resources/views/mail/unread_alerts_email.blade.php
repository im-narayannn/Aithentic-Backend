<!DOCTYPE html>
<html>

<head>
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title></title>
</head>

<body>
    @include('mail.commons.header')
    <p>Hi {{$fullName}},</p>
    {!! $template !!}
    @foreach ($data as $val)
    <br><a href="{{config('app.app_front_url')}}{{$val['Url']}}">{{$val['Content']}}</a><br>
    @endforeach
    <br><p>Regards,<br>aithentic, Inc.</p>
    <p>&nbsp;</p><p>&nbsp;</p>
    @include('mail.commons.footer')
</body>

</html>