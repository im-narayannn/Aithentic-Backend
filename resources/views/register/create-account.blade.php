<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="stylesheet" href="{{ asset('css/backend.css') }}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Create Account</title>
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
                    <div class="heading-login">Create your user account</div>
                    @if ($message = Session::get('message'))
                    <div class="alert alert-success">
                    <p>{{ $message }}</p>
                    </div>
                    @endif
             <form method="post" action="{{ url('create/'.$r['client_email']) }}" onsubmit="if(document.getElementById('agree').checked) { return true; } else { alert('Please Accept Terms of use and Privacy Policy.'); return false; }">
                        @csrf
                <input type="hidden" name="email" value="{{$r['client_email']}}">
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <label>User ID</label>
                         <input type="text" name="" value="{{$r['client_email']}}" disabled="disabled">
                        </div>
                        <div class="full-width-field">
                            <label>Password*</label>
                            <input type="password" name="password">
                        @if ($errors->has('password'))
                            <span class="text-danger red-color">{{ $errors->first('password') }}</span>
                        @endif
                        </div>
                        <div class="full-width-field">
                            <label>Confirm Password*</label>
                            <input type="password" name="password_confirm">
                        @if ($errors->has('password_confirm'))
                            <span class="text-danger red-color">{{ $errors->first('password_confirm') }}</span>
                        @endif
                        </div>
                        <div class="customcheckboxmain"><label class="customcheckbox">I agree to the aithentic <a target ="_blank" href="{{route('terms_and_conditions')}}">Terms of Use</a> and <a target ="_blank" href="{{route('privacy_policy')}}">Privacy Policy </a>
                            <input type="checkbox" id="agree">
                            <span class="checkmark"></span>
                          </label></div>
                        <div class="full-width-field">
                            <button class="button-style">Create Account</button>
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
