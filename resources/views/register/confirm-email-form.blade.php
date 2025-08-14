<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="css/main.css">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
<link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title>Confirm Email</title>
</head>

<body>
    <div class="main">
        <div class="loginfull">
            <div class="login-left">
                <div class="login-img">

                    <img src="images/login-img.png"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span><span class="floatright">Have an account? <a href="{{ url('login') }}">Sign in</a></span></div>
                <div class="login-form-right">
                    <div class="heading-login">Become a Registered Member</div>
                    @if ($message = Session::get('success'))
                    <div class="bottom-text-heading">
                        <div class="alert alert-success">
                        <p>{{ $message['msg'] }}</p>
                        </div>
                    </div>
                    @endif
                    @if ($message = Session::get('message'))
                    <div class="bottom-text-heading">
                        <div class="alert alert-success">
                        <p>{{ $message }}</p>
                        </div>
                    </div>
                    @endif
                    <div class="block-email-msg">
                        <p class="paddin-btm-zero"><b>Greetings Sam,</b></p>
                        <p>An email verification has been generated and sent to <a href="#">{{ request()->get('email') }}</a>, Click the link in the email to confirm your email address to continue the registration process</p>
                        <p class="paragraph-email">Can’t see the email: check your spam filter folder! <a href="{{url('resendemail',request()->get('email'))}}">Resend Email</a></p>
                    </div>
                    
                    <div class="full-width-field">
                        <div class="register-note confirm-email-reg">*Please verify that your company email you submitted is correct listed in the paragraph to the top. If you made a mistake and need to update your email address, please do so here!
                        </div>

                    </div>

                    <form method="post" action="{{ url('updateemail') }}">
                        @csrf
                    <input type="hidden" name="mail" value="{{ request()->get('email') }}">
                    <div class="form-fields-login confirm-email-full-block">
                        <div class="full-width-field">
                            <label>Business Email</label>
                            <input type="text" name="email">
                                @error('email')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                        </div>
                        <div class="full-width-field">
                            <button class="button-style">Update Email</button>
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