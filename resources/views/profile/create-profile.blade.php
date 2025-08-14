<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="{{asset('css/fontawesome-all.css')}}">
    <link rel="stylesheet" href="{{asset('css/bootstrap.min.css')}}">
    <link rel="stylesheet" href="{{asset('css/main.css')}}">
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
     <link rel="stylesheet" href="{{ asset('css/intlTelInput.css') }}">
     <script src="http://ajax.googleapis.com/ajax/libs/jquery/1.9.1/jquery.js"></script>
    <title></title>
</head>

<body>
    <div class="main">
        <div class="topbar-main">
            <div class="container">

                <div class="logo-inner"><img src="images/logo-inner.png"></div>
                <div class="right-topbar-sction">
                    <div class="bell-icon-info"><span><i class="fas fa-bell"></i></span><span><i class="fas fa-info-circle"></i></span></div>
                    <div class="user-profile-topbar">
                        <div class="user-pic">S</div>
                        <div class="user-name-sec">Hi, {{$matchotp['client_first_name']}} <img src="images/dropdwon-top.png"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="container">
        <form action="{{ url('profile') }}" method="post" enctype="multipart/form-data">
            @csrf
             <input type="hidden" name="" id="phone" value="">
             <input type="hidden" name="id" value="{{$matchotp['id']}}">
            <div class="progress-bar-profile">
                <div class="step-done-main">
                    <div class="step-done"><i class="fas fa-check"></i>
                    </div>
                    <span class="done-text">Profile</span>
                </div>
                <div class="step-undone-main">
                    <div class="step-undone">2</div>
                    <span class="done-text">Subscription</span>
                </div>
                <div class="step-undone-main undone-step-3">
                    <div class="step-undone">3</div>
                    <span class="done-text">Process</span>
                </div>

                <div class="progress">
                    <div class="progress-bar" role="progressbar" aria-valuenow="50" aria-valuemin="0" aria-valuemax="100" style="width:50%">

                    </div>
                </div>
                <div class="profile-pic">
                    <div class="profile-pic-img"><img src="images/dummy-pic.png">
                        <div class="upload-pic-pluse"><input type="file" name="profpic"  id="profile-img"> </div><span class="upload-icons"><img src="images/add.svg" id="profile-img-tag" width="200px"></span>
                    </div>

                    <div class="text-profile-pic">Company Logo</div>
                </div>
                <div class="create-profile-form">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Company Name</label>
                                <input type="text" value="{{$matchotp['company_name']}}">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Member Type</label>
                                <select name="member_type">
                                    @foreach($membertype as $membertypes)
                <option value="{{$membertypes['member_id']}}">{{$membertypes['member_type']}}</option>   
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">

                        <div class="col-md-12">
                            <div class="full-width-field">
                                <label>Country</label>
                                <select name="country" class="arrowfull">
                                    <option></option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">

                        <div class="col-md-12">
                            <div class="full-width-field">
                                <label>Address Line 1</label>
                                <input type="text" name="address1">
                            </div>
                        </div>
                    </div>
                    <div class="row">

                        <div class="col-md-12">
                            <div class="full-width-field">
                                <label>Address Line 2</label>
                                <input type="text" name="address1">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>City</label>
                                <input type="text" name="city">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>State</label>
                                <select name="state">
                                    <option></option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Zip Code</label>
                                <input type="text" name="zip">
                            </div>
                        </div>

                    </div>
                    <div class="or-text personal-text">Personal Details</div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>First Name</label>
                                <input type="text" name="fname">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Last Name</label>
                                <input type="text" name="lname">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Business Email</label>
                                <input type="text" name="email">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Mobile Number</label>
                                <input type="tel" name="phone_number[main]" id="phone_number" placeholder=" " />
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Department</label>
                                <input type="text" name="department">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="full-width-field">
                                <label>Position/Title</label>
                                <input type="text" name="position">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="bottom-button-profile">
            <div class="container">
                <button type="submit" class="button-style">Next <img src="images/next.png"></button>
            </div>
        </div>
       
        </form>
    </div>
</body>

<script src="js/bootstrap.min.js " type="text/javascript "></script>
<script src="js/fontawesome.min.js " type="text/javascript "></script>
   <script src="{{ asset('js/intlTelInput.min.js') }}"></script>
    <script src="https://code.jquery.com/jquery-latest.min.js"></script>
    <script src="{{ asset('js/intlTelInput-jquery.js') }}"></script>
<script type="text/javascript">
    function readURL(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            
            reader.onload = function (e) {
                $('#profile-img-tag').attr('src', e.target.result);
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
    $("#profile-img").change(function(){
        readURL(this);
    });
   var phone_number = window.intlTelInput(document.querySelector("#phone_number"), {
  separateDialCode: true,
  preferredCountries:["in"],
  hiddenInput: "full",
  utilsScript: "//cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.3/js/utils.js"
});

</script>
</html>