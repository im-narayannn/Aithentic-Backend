<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Auth;
use App\Clients;
use App\User;
use App\Models\Member;
use Twilio\Rest\Client;

class AuthController extends Controller
{
  public function LoginForm()
  {
    return view('login.login');
  }

  public function Login(Request $request)
  {
    //     $i=User::with('getdata')->get();
    //      $j=collect($i);
    $request->validate([
      'email' => 'required|email',
      'password' => 'required|string',
    ], [
      'email.required' => 'User ID is required',
      'password.required' => 'Password is required',
    ]);

    $credentials = $request->only('email', 'password');
    $userdata = array(
      'email'     => $credentials['email'],
      'password'  => $credentials['password']
    );
    if (Auth::attempt($userdata)) {
      $phone = User::where('email', $userdata['email'])->first();
      $response = $this->SendOtp($phone['phone'], $flag = false);
      $q = collect($response)->toArray();
      if (array_key_exists('0', $q)) {
        if ($response) {
          $mobile = $phone['phone'];
          return redirect()->route('otp', ['mobile' => base64_encode($mobile)])->with('message', 'Please enter otp sent on your mobile number.');
        }
      } else {
        return redirect('login')->with('message', 'Your mobile number is not correct.');
      }
    }
    return redirect('login')->with('message', 'You have entered invalid credentials');
  }
  public function OtpVerify()
  {
    return view('twofactorauth.two-factor');
  }
  public function SendOtp($mob, $flag = true)
  {
    try {
      $response = 0;
      if ($flag == true) {
        $mob = base64_decode($mob);
      }

      $accountSid = config('app.twilio')['TWILIO_ACCOUNT_SID'];
      $authToken  = config('app.twilio')['TWILIO_AUTH_TOKEN'];
      $client = new Client($accountSid, $authToken);
      $random_no = random_int(100000, 999999);
      // Use the client to do fun stuff like send text messages!
      $client->messages->create(
        // the number you'd like to send the message to
        $mob,
        array(
          // A Twilio phone number you purchased at twilio.com/console
          'from' => '+18622474280',
          // the body of the text message you'd like to send
          'body' => $random_no . ' : Please enter this OTP to proceed login'
        )
      );
      $data = Auth::user();
      \Mail::to($data['email'])->send(new \App\Mail\OtpOnMail($random_no));
      if ($flag == true) {
        $response = Clients::saveotp($mob, $random_no);
        return redirect()->route('otp', ['mobile' => base64_encode($mob)])->with('message', 'Please enter otp sent on your mobile number.');
      }
      $response = Clients::saveotp($mob, $random_no);
      return $response;
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return response()->json(
        ['error' => ['message' => $e->getMessage()]],
        Response::HTTP_INTERNAL_SERVER_ERROR
      );
    }
  }
  public function VerifyOtpForm()
  {
    return view('twofactorauth.two-factor');
  }

  public function Logout()
  {
    Auth::logout();
    session()->flush();
    return redirect('login');
  }

  public function VerifyOtp($mobile, Request $req)
  {
    try {
      $otp = $req->one . $req->two . $req->three . $req->four . $req->five . $req->six;
      $matchotp = Clients::where('otp', $otp)->first();
      if (($matchotp !== Null) && !empty($matchotp)) {
        $pretime = explode(":", $matchotp['otp_time']);
        $currtime = explode(":", date("H:i:s"));
        if (($currtime[0] - $pretime[0]) == 0) {
          if (($currtime[1] - $pretime[1]) <= 30) {
            if ($matchotp['is_profile_completed'] == '0') {
              $membertype = Member::all();
              return view('profile.create-profile', ['matchotp' => $matchotp, 'membertype' => $membertype, 'id' => $matchotp['id']]);
            }
            return view('dashboard.dashboard');
          } else {
            return redirect()->route('otp', ['mobile' => $mobile])->with('message', 'Otp is expired.');
          }
        } else {
          return redirect()->route('otp', ['mobile' => $mobile])->with('message', 'Otp is expired.');
        }
      } else {
        return redirect()->route('otp', ['mobile' => $mobile])->with('message', 'Wrong Otp.!');
      }
    } catch (\Exception $e) {
      app('sentry')->captureException($e);
      return response()->json(
        ['error' => ['message' => $e->getMessage()]],
        Response::HTTP_INTERNAL_SERVER_ERROR
      );
    }
  }
}
