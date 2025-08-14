<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Clients;
use App\User;
use Illuminate\Support\Str;
use App\Member_type;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\CreateAccountRequest;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;

class RegisterController extends Controller
{
    public function RegisterForm()
    {
        $membertype=Member_type::all();
        return view('register.register',compact('membertype'));
    }

    public function Register(RegisterRequest $req)
    {
  		if($req->member_type !== null && $req->email !== null)
      	{
      		$user = new User;
      		$user->name = $req->fname.' '.$req->lname;
      		$user->email = $req->email;
              $user->phone=$req->phone_number['full'];
      		if($user->save()){
      		$data = new Clients;
      		$details['token'] = Str::random(20);
      		$data->secret_token = $details['token'];
      		$data->client_first_name = $req->fname;
      		$data->client_last_name = $req->lname;
      		$data->company_name = $req->cname;
      		$data->phone = $req->phone_number['full'];
      		$data->date = date("Y-m-d");
      		$data->user_id = $user->id;
      		$data->client_role = $req->member_type;
      		$data->client_email = $req->email;
      		}
              $arr=[];
              $arr['email'] = $data['client_email'];
              $arr['msg'] = 'Please Verify your email id.';
      		if ($data->save())
      		{
      			\Mail::to($req->email)->send(new \App\Mail\RegisterMail($details));
      			return redirect()->route('confirm-email',['email'=>$arr['email']])->with('message','Link has been sent your email. Please Verify your email id.');
      		}else{
      		return Redirect()->back()->with('message','Something went wronng.Please Try Again.');
      		}
      	}
    }
    public function ConfirmMailForm()
    {
        return view('register.confirm-email-form');
    }

    public function VerifyMail($id,Request $req)
    {
      if (!empty($id) && $id !== Null)
      {
        $decrypted_id = base64_decode($id);
        if (empty($decrypted_id)) {
        return $this->sendError('Something went wrong.Please try again', 500);
        }else{
            $r = Clients::getdata($decrypted_id);
              if ($r!==Null && !empty($r)) {
              $predate = explode("-",$r['date']);
              $currdate = explode("-",date("Y-m-d"));
                if(($currdate[0]-$predate[0]) == 0 && ($currdate[1]-$predate[1]) == 0)
                    {
                     if (($currdate[2]-$predate[2]) <= 3)
                     {
                     $result['token'] = $decrypted_id;
                     $r->client_status=1;
                     $r->save();
                     return view('register.create-account',compact('r'));
                     }else{
                    return redirect()->route('alertemailform')->with('message','Link has been expired.');
                    }
                    }else{
                    return redirect()->route('alertemailform')->with('message','Link has been expired.');
                    }
            }else{
            return redirect()->route('alertemailform')->with('message','Link has already been used.');
            }
         }
        }

    }
    public function ResendEmail($email,Request $req)
    {
        $details=Clients::where('client_email',$email)->first();
        if ($details) {
            \Mail::to($req->email)->send(new \App\Mail\RegisterMail($details));
                $user = User::where('email', $req->email)->first();
                if($user)
                {
                $user->update(['reset_status' => 0]);
            return redirect()->route('confirm-email',['email'=>$details['client_email']])->with('message','Link has been sent to this Email.');
                }
        }else{
        return Redirect()->back()->with('message','Something went wrong.Please try again.');
    }
    }
    public function AlertEmail()
    {
        return view('register.alert-email');
    }
    public function UpdateEmail(Request $req)
    {
            $req->validate([
             'email' => 'required|email|max:255|unique:users|regex:/(.*)yopmail\.com$/i'
        ],[
            'email.required' => 'Email is required.',
            'email.unique' => 'This Email is already registered.',
            'email.regex' => 'Only Business Email Are Authorised For Registeration!',
            ]);
            $details=Clients::where('client_email',$req->mail)->first();
            if(($req->email) !== Null && !empty($req->email)) {
                $response = Clients::where('client_email', $req->mail)->update(array('client_email' => $req->email));
                $user = User::where('email', $req->mail)->update(array('email' => $req->email));
                if ($response) {
                    \Mail::to($req->email)->send(new \App\Mail\RegisterMail($details));
                    $arr=[];
            $arr['email'] = $req->email;
            $arr['msg'] = 'Email updated successfully.';
                return redirect()->route('confirm-email',['email'=>$arr['email']])->with('success',$arr);
                    }else{
                return Redirect()->back()->with('message','Please enter correct email.');
              }
            }else{
                return Redirect()->back()->with('message','Something went wronng.Please Try Again.');
            }
    }

    public function CreateAccount($email,CreateAccountRequest $req)
    {
            if($email !== Null && !empty($email))
            {
                $data = Clients::where('client_email', $email)->update(array('password' => bcrypt($req->password)));
                $user = User::where('email', $email)->update(array('password' => bcrypt($req->password)));
                $details=User::where('email', $email)->first();
                    if($details && $details['reset_status'] == 1)
                    {
                    return view('error.404');
                    }
                if ($data && $user) {
                    User::where('email', $email)->update(array('reset_status' =>1));
                     return redirect()->route('login')->with('message','Account created successfully.You can Login.');
                } else{
                return Redirect::back()->with(['message', 'Something went wronng.Please Try Again.']);
              }
            }else{
                return Redirect()->back()->with(['message','Something went wronng.Please Try Again.']);
            }
        }

    public function SaveProfile(Request $req)
    {
        $data=Clients::find($req->id);
        $data->client_first_name = $req->fname;
        $data->client_last_name = $req->lname;
        $data->company_name = $req->cname;
        //$data->country_code = $req->country_code;
        $data->phone = $req->phone_number['full'];
        $data->client_email = $req->email;
        $data->client_role = $req->member_type;
        //$data->country_code = $req->country_code;
       // $data->country_id = $req->country;
        //$data->state_id = $req->state;
        $data->is_profile_completed = '1';
        if (!empty($req->profpic)) {
                if (Storage::disk('public')->exists($data->profpic)) {
                    $file = public_path('storage/') . $data->profpic;
                    unlink($file);
                }
                if (request()->has('profpic')) {
                    $data->profpic = request()->profpic->store('profiles', 'public');
                    $img_path = public_path('storage/uploads/') . $data->profpic;
                    $image = Image::make($req->file('profpic')->getRealPath())->resize('200', '200');
                    $image->save();
                }
            }
        if ($data->save()) {
            return redirect('dashboard');
        }
    }
    public function Dashboard()
    {
        return view('dashboard.dashboard');
    }
}
