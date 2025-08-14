<?php

namespace App\Services\v8;

use App\Models\Enquiry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use App\Mail\EnquiryMail;
use App\Mail\SendContactUsMail;

class Assistance
{

    public function create($req)
    {
        try {
            DB::beginTransaction();
            $enq = Enquiry::create($req->all());
            if ($enq) {
                $token = Str::random(60);
                Mail::send(new EnquiryMail($req->Email, $token));
                getHelperFunctions()->logEmailSent('EnquiryMail-Assistance-create', $req->Email, null);
                Mail::send(new SendContactUsMail(config('app.support_email'), $req, $token));
                getHelperFunctions()->logEmailSent('SendContactUsMail-Assistance-create', config('app.support_email'), null);
                DB::commit();
                return true;
            } else {
                DB::rollback();
                return false;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }
}
