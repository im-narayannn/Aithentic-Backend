<!DOCTYPE html>
<html>

<head>
    <title>Invoice</title>
    <style>
        @font-face {
            font-family: 'Roboto-Regular';
            src: url("{{ url('/').'/fonts/Roboto-Regular.ttf' }}") format('truetype');
        }

        @font-face {
            font-family: 'Roboto-Medium';
            src: url("{{ url('/').'/fonts/Roboto-Medium.ttf' }}") format('truetype');
        }

        body {
            font-family: 'Roboto-Regular';
            font-size: 12px;
        }

        .welcome-main {
            width: 100%;
            margin: auto;
            padding: 0;
        }

        .border-bottom {
            border-bottom: 2px solid #dee2e6 !important;
        }

        .border-top {
            border-top: 2px solid #dee2e6 !important;
        }

        .bill {
            font-family: 'Roboto-Medium' !important;
        }

        .container-fluid {
            width: 100%;
            padding-right: 15px;
            padding-left: 15px;
            margin-right: auto;
            margin-left: auto
        }

        .row {
            display: -webkit-box;
            display: -ms-flexbox;
            display: flex;
            -ms-flex-wrap: wrap;
            flex-wrap: wrap;
            margin-right: -15px;
            margin-left: -15px
        }

        .bg-success {
            background-color: #28a745 !important
        }

        table {
            border-collapse: collapse
        }

        .text-dark {
            color: #343a40 !important
        }

        .text-right {
            text-align: right !important
        }

        .color-blue {
            color: #003D5C;
            font-weight: bold;
        }

        .text-center {
            text-align: center !important
        }

        .page-break {
            page-break-after: always;
        }

        .mt-5,
        .my-5 {
            margin-top: 3rem !important
        }

        .pt-3,
        .py-3 {
            padding-top: 1rem !important
        }

        .mt-2,
        .my-2 {
            margin-top: .5rem !important
        }

        .pl-5,
        .px-5 {
            padding-left: 3rem !important
        }

        .table {
            width: 100%;
            max-width: 100%;
            margin-bottom: 1rem;
            background-color: transparent
        }

        .mb-10 {
            margin-bottom: 10px;
        }

        .p-abs {
            position: absolute !important;
        }

        .right-0 {
            right: 0;
        }

        .top-0 {
            top: 0;
        }

        .float-left {
            float: left;
        }

        .lh-3 {
            line-height: 3px;
        }

        .float-right {
            float: right;
        }

        .width-400 {
            width: 400px;
        }

        .lh-8 {
            line-height: 8px;
        }

        .lh-13 {
            line-height: 13px;
        }

        .font-25 {
            font-size: 25px;
        }

        .font-20 {
            font-size: 20px;
        }

        .table td,
        .table th {
            padding: .75rem;
            vertical-align: top;
            border-top: 1px solid #dee2e6
        }

        .table thead th {
            vertical-align: bottom;
            border-bottom: 2px solid #dee2e6
        }

        .pl-0 {
            padding-left: 0px !important;
        }

        .pt-25 {
            padding-top: 25px !important;
        }

        .pt-20 {
            padding-top: 20px !important;
        }

        .pt-30 {
            padding-top: 30px !important;
        }

        .pb-30 {
            padding-bottom: 30px !important;
        }

        .pr-0 {
            padding-right: 0px !important;
        }

        .table tbody+tbody {
            border-top: 2px solid #dee2e6
        }

        .table .table {
            background-color: #fff
        }

        .table-borderless tbody+tbody,
        .table-borderless td,
        .table-borderless th,
        .table-borderless thead th {
            border: 0
        }

        .footer {
            position: absolute;
            bottom: 0;
            right: 0;
            color: grey
        }

        .clear-both {
            clear: both;
        }

        .text-left {
            text-align: left !important
        }

        .pre-footer {
            color: #003d5c;
            font-size: 16px;
        }
    </style>
</head>

<body>
    @php
    $formatter = new \NumberFormatter(US_CURRENCY_FORMAT,  \NumberFormatter::DECIMAL);
    $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 2);
    @endphp
    <div class="container-fluid">
        <div class="inner-container">
            <div class="welcome-main">
                <div class="invoice-table">
                    <div class="mb-10">
                        <img src="{{$data['Logo']}}" height=30 width=150 alt="">
                    </div>
                    <div class="p-abs right-0 top-0">
                        <div class="row">
                            <div>
                                <div class="text-right" class="lh-8">
                                    <p class="bill text-right">aithentic, Inc.</p>
                                    <p class="text-right">{{ $data['AithenticAddressLine1'] }}</p>
                                    <p class="text-right">{{ $data['AithenticAddressLine2'] }}</p>
                                    <p class="text-right">{{ $data['AithenticAddressLine3'] }}</p>
                                    <p class="text-right">{{ $data['Country'] }}</p>
                                    <p class="text-right">{{ $data['AithenticEmail'] }}</p>
                                </div>

                            </div>
                        </div>

                    </div>
                    <div>
                        <div class="lh-13">
                            <br>
                            <span class="bill font-25">Invoice</span>
                            <br>
                            <span>Client ID: {{ $data['ClientId'] }}</span>
                        </div>
                        <br>
                        <div class="lh-8">
                            <p class="bill">Bill To</p>
                            <p>{{ $data['CustomerName'] }}</p>
                            <p>{{ $data['CustomerCompany'] }}</p>
                            <p>{{ $data['CustomerAddress']['line1'].' '.$data['CustomerAddress']['line2'] }}</p>
                            <p>{{ $data['CustomerAddress']['city'].', '.$data['CustomerAddress']['state'].' '.$data['CustomerAddress']['postal_code'] }}</p>
                            <p>{{ $data['CustomerAddress']['country'] }}</p>
                        </div>
                        <br>
                        <div>
                            <div class="lh-8 float-left">
                                <p class="bill">Details</p>
                                <p>Invoice number..........................{{ $data['InvoiceNumber'] }}</p>
                                <p>Invoice date...............................{{ date('M d, Y', $data['BilledOn']) }}</p>
                                <p>Terms.........................................Upon Receipt</p>
                            </div>
                            <div class="lh-3 float-right width-400">
                                <table class="table table-borderless">
                                    <tr colspan=2>
                                        <td class="text-left bill pl-0">Subscription</td>
                                    </tr>
                                    <tr class="border-top">
                                        <td class="pl-0 pt-25">Total In USD</td>
                                        <td class="bill text-right font-20 pr-0 pt-30 pb-30">{{ $data['TotalAmount'] < 0 ? '-$'.$formatter->format(number_format((float)str_replace('-', '', $data['TotalAmount']), 2, '.', '')) : '$'.$formatter->format(number_format((float)$data['TotalAmount'], 2, '.', '')) }}</td>
                                    </tr>
                                    <tr colspan=2 class="border-bottom">
                                        <td class="text-left bill pl-0">Summary for {{ date('M d, Y', $data['Plans'][0]['period']['start']) }} - {{ date('M d, Y', $data['Plans'][0]['period']['end']) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pt-20 pl-0">Subtotal In USD</td>
                                        <td class="pt-20 pr-0 text-right">{{ $data['TotalAmount'] < 0 ? '-$'.$formatter->format(number_format((float)str_replace('-', '', $data['TotalAmount']), 2, '.', '')) : '$'.$formatter->format(number_format((float)$data['TotalAmount'], 2, '.', '')) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-0">Tax (0%)</td>
                                        <td class="text-right pr-0">$0.00</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-0">Total In USD</td>
                                        <td class="text-right pr-0">{{ $data['TotalAmount'] < 0 ? '-$'.$formatter->format(number_format((float)str_replace('-', '', $data['TotalAmount']), 2, '.', '')) : '$'.$formatter->format(number_format((float)$data['TotalAmount'], 2, '.', '')) }}</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                    <br>
                    <p class="clear-both">You will be automatically charged for any amount due.</p>
                </div>
                <p class="footer"> Page 1 of 2</p>
            </div>
            <div class="page-break"></div>
            <div class="mb-0">
                <img src="{{$data['Logo']}}" height=25 width=120 alt="">
                <span class="font-20 p-abs" style="top:-10px; color: #808080"> - Invoice</span>
                <span style="float:right; font-size: 12px; color: grey">Invoice number: {{ $data['InvoiceNumber'] }}</span>
            </div>
            <br>
            <div class="table-scrollable">
                <table class="table table-borderless" style="width: 100%">
                    <tr class="border-bottom">
                        <td class="pl-0 bill text-left">Description</td>
                        <td class="bill text-left pl-5">Dates</td>
                        <td class="bill text-right">Quantity</td>
                        <td class="pr-0 bill text-right">Amount($)</td>
                    </tr>

                    <tbody>
                        @for ($i=count($data['Plans'])-1;$i>=0;$i--)
                        <tr class='border-bottom'>
                            <td class="pl-0">{{ $data['Plans'][$i]['description'] }}</td>
                            <td class="pl-5">{{ date('M d, Y', $data['Plans'][$i]['period']['start']) }} - {{ date('M d, Y', $data['Plans'][$i]['period']['end']) }}</td>
                            <td class="text-right">{{ $data['Plans'][$i]['quantity'] }}</td>
                            <td class="pr-0 text-right">{{ $formatter->format(number_format((float)($data['Plans'][$i]['amount']/100), 2, '.', '')) }}</td>
                        </tr>
                        @endfor
                        <tr>
                            <td> </td>
                            <td colspan="2" class='pl-0 border-bottom'>Subtotal in USD<br>Tax(0%)</td>
                            <td class="pr-0 text-right border-bottom">{{ $data['TotalAmount'] < 0 ? '-$'.$formatter->format(number_format((float)str_replace('-', '', $data['TotalAmount']), 2, '.', '')) : '$'.$formatter->format(number_format((float)$data['TotalAmount'], 2, '.', '')) }}<br>$0.00</td>
                        </tr>
                        <tr>
                            <td> </td>
                            <td class="pl-0" colspan="2">Total In USD</td>
                            <td class="font-20 pr-0 text-right bill">{{ $data['TotalAmount'] < 0 ? '-$'.$formatter->format(number_format((float)str_replace('-', '', $data['TotalAmount']), 2, '.', '')) : '$'.$formatter->format(number_format((float)$data['TotalAmount'], 2, '.', '')) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <br>
            <br>
            <br>
            <p class="text-center pre-footer">Thank you for business with us!</p>
            <p class="footer"> Page 2 of 2</p>
        </div>
    </div>
</body>

</html>