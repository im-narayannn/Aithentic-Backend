<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Reset Password</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">

                    <img src="{{ asset('images/login-img.png') }}"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span></div>
                <div class="login-form-right">
                    <div class="heading-login">Reset My Account Password</div>
                    @if(!empty($status))
                         <div class="alert alert-success" role="alert">
                           </br></br> <strong>{{ $status }}</strong>
                        </div>
                        @endif
                    <form method="post" action="{{ url('reset-password') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <label>User ID</label>
                            <input type="text" name="email" value="{{ $email}}">
                        </div>

                        <div class="full-width-field">
                            <label>Create Password</label>
                            <input type="password" name="password">
                @if ($errors->has('password'))
                    <span class="text-danger">{{ $errors->first('password') }}</span>
                @endif
                        </div>
                        <div class="full-width-field">
                            <label>Confirm Password</label>
                            <input type="password" name="password_confirmation">
                @if ($errors->has('password_confirmation'))
                    <span class="text-danger">{{ $errors->first('password_confirmation') }}</span>
                @endif
                        </div>

                        <div class="full-width-field">
                            <button type="submit" class="button-style">Reset Password</button>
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