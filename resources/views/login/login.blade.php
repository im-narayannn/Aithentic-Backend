<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/main.css">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Login</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">

                    <img src="images/login-img.png"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span><span class="floatright">New to aithentic? <a href="{{ route('register') }}">Register</a></span></div>
                <div class="login-form-right">
                    <div class="heading-login">Access Your User Account</div>
                    <form method="post" action="{{ Url('login') }}">
                        @csrf
                    @if ($message = Session::get('message'))
                    <div class="alert alert-success">
                    <p>{{ $message }}</p>
                    </div>
                    @endif
                       @if (session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <label>User ID</label>
                            <input type="text" name="email" required>
                        </div>
                        <div class="full-width-field">
                            <label>Password</label>
                            <input type="password" name="password" required>
                            <div class="forgotpassword">
                                <a href="{{ Url('forget-password') }}">Forgot Password </a>
                            </div>
                        </div>
                        <div class="full-width-field">
                            <button class="button-style">Sign In</button>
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
</script>
</html>
