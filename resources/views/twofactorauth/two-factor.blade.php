<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Two Factor Authentication</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">

                    <img src="{{ asset('images/login-img.png') }}"></div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span></div>
                <div class="login-form-right">
                    <div class="heading-login">Two-Factor Authentication</div>
                </br></br>
                @if ($message = Session::get('message'))
                <div class="alert alert-success">
                <p>{{ $message }}</p>
                </div>
                @endif

                @if ($message = Session::get('error'))
                <div class="alert alert-success">
                <p>{{ $message }}</p>
                </div>
                @endif
                    <div class="bottom-text-heading">Your account has been configured to use Two-Factor Authentication. Please enter the 6-digit code from via your Email/Mobile Device to continue...</div>
                    <form method="post" action="{{ url('verifyotp',request()->get('mobile'))  }}">
                        @csrf
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <div class="two-factor-input">
                                <input type="text" class="inputs" maxlength="1" name="one" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            <input type="text" class="inputs" maxlength="1" name="two" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            <input type="text" class="inputs" maxlength="1" name="three" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            <input type="text" class="inputs" maxlength="1" name="four" oninput="this.value=this.value.replace(/[^0-9]/g,'');" >
                            <input type="text" class="inputs" maxlength="1" name="five" oninput="this.value=this.value.replace(/[^0-9]/g,'');" >
                            <input type="text" class="inputs" maxlength="1"name="six" oninput="this.value=this.value.replace(/[^0-9]/g,'');" >
                            </div>
                            <div class="forgotpassword resendotp">
                                <a href="{{ url('resendotp',request()->get('mobile')) }}">Resend OTP </a>
                            </div>
                        </div>

                        <div class="full-width-field">
                            <button type="submit" class="button-style">Verify</button>
                        </div>
                    </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
<script type="text/javascript">
  $(document).ready(function(){
        $(".alert-success").delay(6000).slideUp(500);
    });
$(".inputs").keyup(function() {
if (this.value.length == this.maxLength) {
$(this).next('.inputs').focus();
}
});

</script>
</html>