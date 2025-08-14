<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Account Password Reset</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">
                    <img src="{{ asset('images/login-img.png') }}"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span><span class="floatright">New to aithentic? <a href="{{route('register')}}">Register</a></span></div>
                <div class="login-form-right">
                    <div class="heading-login">Account Password Reset</div>
                    <div class="bottom-text-heading">Forgot your account password, let’s setup a new one…</div> </br></br>
                    @if (session('status'))
                         <div class="alert alert-success" role="alert">
                           </br></br> {{ session('status') }}
                        </div>
                    @endif
                 @if (session('error'))
                         <div class="alert alert-success" role="alert">
                           </br></br> {{ session('status') }}
                        </div>
                    @endif
                        <form method="POST" action="{{ url('forget-password') }}">
                        @csrf
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <label>User ID</label>
                            <input type="text" name="email" required>
                            @if ($errors->has('email'))
                         <span class="text-danger">{{ $errors->first('email') }}</span>
                            @endif
                        </div>
                        <div class="full-width-field">
                            <div class="register-note">*Please enter your company email address used to register the account. Password reset instructions will be sent to this email address.
                            </div>

                        </div>
                        <div class="full-width-field">
                            <div class="register-note">Can’t see the email: check your spam filter folder!</div>

                        </div>
                        <div class="full-width-field">
                            <button class="button-style">Submit</button>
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