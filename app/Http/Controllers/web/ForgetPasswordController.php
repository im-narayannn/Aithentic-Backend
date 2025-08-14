<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use DB;
use Carbon\Carbon;
use Mail;
use App\User;
use Hash;
use App\Models\PasswordReset;

class ForgetPasswordController extends Controller
{
    public function getEmail()
    {
       return view('forgetpassword.send-password-reset-form');
    }
    public function postEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users',
        ],[ 'email.exists' => 'email does not exist..'
        ]);

        $token = Str::random(60);

        DB::table('password_resets')->insert(
            ['email' => $request->email, 'token' => $token,'date' => date("Y-m-d"),'created_at' => Carbon::now()]
        );

        Mail::send('forgetpassword.verify',['token' => $token,'email'=>$request->email], function($message) use ($request) {
                  $message->from('srivastavavaibhav237@gmail.com');
                  $message->to($request->email);
                  $message->subject('Reset Password Notification');
               });
        return back()->with('status', 'We have e-mailed your password reset link!');
    }
    public function getPassword($token,$email)
    {
          $r = PasswordReset::getdata($token);
          if (!empty($r) && $r !== Null)
          {
          $predate = explode("-",$r['date']);
          $currdate = explode("-",date("Y-m-d"));
            if(($currdate[1]-$predate[1]) == 0 && ($currdate[2]-$predate[2]) <= 2)
            {
          return view('forgetpassword.reset-password-form', ['token' => $token,'email'=>$email]);
            }else{
          return view('forgetpassword.reset-password-form', ['token' => $token,'email'=>$email,'status' => 'Link has expired.']);
            }
          }else{
            return view('forgetpassword.reset-password-form', ['token' => $token,'email'=>$email,'status' => 'This Link has already been used.']);
          }
    }
    public function updatePassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users',
            'password' => 'required|min:6|confirmed',
            'password_confirmation' => 'required',

        ]);
        $updatePassword = DB::table('password_resets')
                            ->where(['email' => $request->email, 'token' => $request->token])
                            ->first();
        if(!$updatePassword)
            return back()->withInput()->with('error', 'Invalid token!');

          $user = User::where('email', $request->email)
                      ->update(['password' => Hash::make($request->password)]);

          DB::table('password_resets')->where(['email'=> $request->email])->delete();

          return redirect('/login')->with('message', 'Your password has been changed.You can login with new credentials.!');

    }
}
