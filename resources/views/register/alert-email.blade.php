<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Alert Email</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">

                    <img src="{{ asset('images/login-img.png') }}"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span><span class="floatright">Have an account? <a href="{{ url('login') }}">Sign in</a></span></div>
                <div class="login-form-right">
                    @if ($message = Session::get('message'))
                    <div class="alert alert-success">
                    <p>{{ $message }}</p>
                    </div>
                    @endif

                    <div class="block-email-msg">
                        <div class="img-alert"><img src="images/alert.svg"></div>
                        <p class="paddin-btm-zero text-blue"><b>Alert !</b></p>
                        <p>Sorry, that link has expired! <br>Please select “Register” below to acquire a new link…</p>
                        <div class="register-btn-alert"> <button class="button-style">Register</button></div>
                    </div>
                    <div class="or-text">OR</div>
                    <div class="form-fields-login confirm-email-full-block">
                        <form method="post" action="{{ url('updateemail') }}">
                            @csrf
                        <div class="full-width-field">
                            <label>Business Email</label>
                            <input type="text" name="email" >
                        </div>
                        <div class="full-width-field">
                        <button type="submit" class="button-style">Update Email</button>
                        </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
<script type="text/javascript">
  $(document).ready(function(){
        $(".alert-success").delay(6000).slideUp(500);
    });
</script>
</html>