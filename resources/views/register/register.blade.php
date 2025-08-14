<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/main.css') }}">
    <link rel="stylesheet" href="{{ asset('css/intlTelInput.css') }}">
    <link rel="stylesheet" href="{{asset('css/backend.css')}}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Register</title>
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
                <form id="form" method="post" action="{{ route('registerform') }}">
                    @csrf

                <div class="login-form-right">

                    <div class="heading-login">Become a Registered Member</div>
                    <div class="alert vital-status-error dismissible hide">
                    <div class="alert-message">
                    </div>
                    </div></br></br>
                    @if ($message = Session::get('success'))
                    <div class="alert alert-success">
                    <p>{{ $message }}</p>
                    </div>
                    @endif

                    @if ($message = Session::get('error'))
                    <div class="alert alert-success">
                    <p>{{ $message }}</p>
                    </div>
                    @endif
                    <div class="form-fields-login">
                        <div class="full-width-field">
                            <div class="left50width">
                                <label>First Name*</label>
                                <input type="text" name="fname" id="fname"required>
                                 <span class="error red-color"></span>
                            </div>
                            <div class="right50width">
                                <label>Last Name*</label>
                                <input type="text" id="lname" name="lname" required>
                                 <span class="error red-color"></span>
                            </div>
                        </div>
                        <div class="full-width-field">
                            <label>Company Name*</label>
                            <input type="text" name="cname" id="cname" required>
                             <span class="error red-color"></span>
                        </div>
                        <div class="full-width-field">
                            <label>Member Type*</label>
                            <select name="member_type" id="member_type" required>
                               <option disabled selected value> -- Select Member Type -- </option>
                                @foreach($membertype as $membertypes)
                                <option value="{{$membertypes->member_id}}">{{$membertypes->member_type}}</option>
                                @endforeach
                            </select>

                        </div>
                        <div class="full-width-field">
                            <label>Business Email*</label>
                            <input type="text" name="email" id="email" required>
                             <span class="error red-color"></span>
                        @if ($errors->has('email'))
                            <span class="text-danger red-color">{{ $errors->first('email') }}</span>
                        @endif
                                </div>
                        <div class="full-width-field">
                            <label>Mobile Number*</label>
                            <input type="text" name="phone_number[main]" id="phone_number" placeholder=" " onkeypress="return isNumber(event)" required />
                            <span id="phone-error" class="error red-color"></span>
                        </div>
                       
                        <div class="full-width-field">
                            <button class="button-style" id="saveBtn">Register</button>
                        </div>
                    </div>
                </div>
                </form>
            </div>
        </div>
    </div>
</body>
    <script src="{{ asset('js/intlTelInput.min.js') }}"></script>
    <script src="https://code.jquery.com/jquery-latest.min.js"></script>
    <script src="{{ asset('js/intlTelInput-jquery.js') }}"></script>
    <script src="{{ asset('js/waitMe.js') }}"></script>
 <script>
     $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        beforeSend:function(){
            $('body').waitMe();
        },
        complete:function(){
            $('body').waitMe('hide');
        }});
   var phone_number = window.intlTelInput(document.querySelector("#phone_number"), {
  separateDialCode: true,
  preferredCountries:["in"],
  hiddenInput: "full",
  utilsScript: "//cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.3/js/utils.js"
});
   function isNumber(evt) {
    evt = (evt) ? evt : window.event;
    var charCode = (evt.which) ? evt.which : evt.keyCode;
    if (charCode > 31 && (charCode < 48 || charCode > 57)) {
        return false;
    }
    return true;
}
  </script>
</html>
