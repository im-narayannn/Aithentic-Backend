<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Assistance, Enquiry, Member};
use App\Models\Clients\ClientRole;

class AssistanceController extends Controller
{
    public function ContactusForm()
    {
    	$membertype=ClientRole::all();
        return view('contactus.contactus',compact('membertype'));
    }

    public function CreateAssistance(Request $req)
    {
    	if($req->member_type !== null && $req->email !== null)
    	{
    		$data = new Enquiry;
    		$data->client_first_name = $req->fname;
    		$data->client_last_name = $req->lname;
    		$data->company_name = $req->cname;
    		$data->country_code = $req->ccode;
    		$data->phone = $req->phone;
    		$data->client_role = $req->member_type;
    		$data->client_email = $req->email;
    		$data->problem_reported = $req->problem;
    		$data->detail_info = $req->detail_info;
            $data->status = 0;
    		if ($data->save())
    		{
    		return redirect()->back()->with('success', 'Thank you for your interest in aithentic. We appreciate your inquiry. One of our support staff will respond back by email shortly.');
    		}else{
    		return redirect()->back()->with(['error', 'Something went wronng.Please Try Again.']);
    		}
    	}
    }
}
