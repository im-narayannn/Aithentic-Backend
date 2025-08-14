<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@URL@', '@ContractRef@', '@Type@', '@ContractId@', '@CompanyName@'], [config('app.app_front_url'), $contractRef, $type, $contractId, $companyName], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
