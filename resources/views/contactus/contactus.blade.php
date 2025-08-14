<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/main.css">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <title>Contact Us</title>
</head>

<body>
    <div class="main">
        <div class="loginfull ">
            <div class="login-left">
                <div class="login-img">
                    <img src="images/login-img.png"> </div>
            </div>
            <div class="login-right">
                <div class="upper-section"><span>Go to <a href="{{ route('contactus') }}">Home Page</a></span></div>
                <form method="post" action="{{ url('createassistance')  }}" onsubmit="if(document.getElementById('agree').checked) { return true; } else { alert('Please Accept Privacy Policy.'); return false; }">
                    @csrf
                <div class="login-form-right contact-us-form-full">
                    <div class="heading-login">How can we assist you?</div>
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
                                <label>First Name</label>
                                <input type="text" name="fname" required>
                            </div>
                            <div class="right50width">
                                <label>Last Name</label>
                                <input type="text" name="lname" required>
                            </div>
                        </div>
                        <div class="full-width-field">
                            <label>Company Name</label>
                            <input type="text" name="cname" required>
                        </div>
                        <div class="full-width-field">
                            <label>Member Type</label>
                            <select name="member_type" required>
                                <option disabled selected value> -- Select Member Type -- </option>
                                @foreach($membertype as $membertypes)
                                <option value="{{$membertypes->member_id}}">{{$membertypes->member_type}}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="full-width-field">
                            <label>Business Email</label>
                            <input type="text" name="email" required>

                        </div>
                        <div class="full-width-field">
                            <label>What business problem are you trying to solve?</label>
                            <select name="problem" required>
                                <option disabled selected value> -- Select Business Problem-- </option>
                                <option>Wasting hours on asset control</option>
                            <option>Spreadsheets are delaying business decisions</option>
                                <option>Burning money-losing assets</option>
                                <option>Audit or compliance issues</option>
                                <option>All of the above</option>
                                <option>Other</option>
                            </select>

                        </div>
                        <div class="full-width-field">
                            <label>More detail information would be helpful…</label>
                            <textarea name="detail_info" required></textarea>

                        </div>
                        <div class="customcheckboxmain"><label class="customcheckbox">I agree to the aithentic <a target ="_blank" href="{{route('privacy_policy')}}">Privacy Policy </a>
                            <input type="checkbox" id="agree">
                            <span class="checkmark"></span>
                          </label></div>
                        <div class="full-width-field">
                            <button class="button-style">Submit</button>
                        </div>
                    </div>
                </div>
                </form>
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
