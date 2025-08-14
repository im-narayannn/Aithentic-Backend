
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/fontawesome-all.css') }}">
    <link rel="stylesheet" href="{{asset('css/bootstrap.min.css')}}">
    <link rel="stylesheet" href="{{ asset('css/privacy_terms/main.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title>Privacy Policy</title>
</head>

<body>
    <div class="main">
        <div class="topbar-main">
            <div class="container">

                <div class="logo-inner"><img src="images/logo-inner.png"></div>
                <div class="menubar">
                    <ul>
                        <li><a href="{{route('contactus')}}"><span><img src="images/headphone.svg"></span>Contact Us</a></li>
                        <li><a href="{{route('register')}}"><span><img src="images/register.svg"></span>Register</a></li>
                        <li><a href="{{route('login')}}"><span><img src="images/login.svg"></span>Login</a></li>

                    </ul>
                </div>
            </div>
        </div>

        <div class="container">
            <div class="aboutus">
                <h1>Privacy Policy</h1>
                <div class="text-terms">
                    {!! $policy !!}
                </div>
            </div>
        </div>
        <div class="clearfix">
        </div>
        <div class="home-footer postion-bottom">
            <ul>
                <li>© 2020 aithentic Inc. </li>
                <li class="borderleftright">
                    <a href="#">Terms of Services </a>
                </li>
                <li>
                    <a href="#">Privacy Policy </a>
                </li>
            </ul>
        </div>
    </div>
</body>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.6/umd/popper.min.js "></script>

<script src="asset('js/bootstrap.min.js')" type="text/javascript "></script>
<script src="asset('js/fontawesome.min.js')" type="text/javascript "></script>
<script type="text/javascript ">
    jQuery(document).ready(function() {
        var sheet = document.createElement('style'),
            $rangeInput = $('.range input'),
            prefs = ['webkit-slider-runnable-track', 'moz-range-track', 'ms-track'];

        document.body.appendChild(sheet);

        var getTrackStyle = function(el) {
            var curVal = el.value,
                val = (curVal - 1) * 11,
                style = '';

            // Set active label
            $('.range-labels li').removeClass('active selected');

            var curLabel = $('.range-labels').find('li:nth-child(' + curVal + ')');

            curLabel.addClass('active selected');
            curLabel.prevAll().addClass('selected');

            // Change background gradient
            for (var i = 0; i < prefs.length; i++) {
                style += '.range {background: linear-gradient(to right, #06EFF7 0%, #06EFF7 ' + val + '%, #fff ' + val + '%, #fff 100%)}';
                style += '.range input::-' + prefs[i] + '{background: linear-gradient(to right, #06EFF7 0%, #06EFF7 ' + val + '%, #b2b2b2 ' + val + '%, #b2b2b2 100%)}';
            }

            return style;
        }

        $rangeInput.on('input', function() {
            sheet.textContent = getTrackStyle(this);
        });

        // Change input value on label click
        $('.range-labels li').on('click', function() {
            var index = $(this).index();

            $rangeInput.val(index + 1).trigger('input');

        });
    });
</script>

</html>
