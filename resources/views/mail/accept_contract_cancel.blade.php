<!DOCTYPE html>
<html>
<head>
    <title></title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@ContractRef@', '@Type@', '@ContractId@', '@CompanyName@'], [$contractRef, $type, $contractId, $companyName], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
