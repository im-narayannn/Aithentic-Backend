<?php

namespace App\Services\v8;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Mail\ForgotPassword;
use App\Models\User\User;
use App\Models\User\UserInviteEmail;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ForgetPassword
{
    public function sendEmail($request)
    {
        DB::beginTransaction();
        try {
            $token = Str::random(60);
            $pass = UserInviteEmail::create([
                'Email' => $request->Email,
                'Token' => $token, 'CreatedAt' => Carbon::now('UTC'),
                'CompanyRoleId' => 0,
            ]);
            //User::where('Email', $request->Email)->update(['LinkExpire' => User::UNEXPIRED]);

            if ($pass) {
                Mail::send(new ForgotPassword($request->Email, $token));
                DB::commit();
                return true;
            }
            DB::rollBack();
            return false;
        } catch (Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }

    public function updatePassword($request)
    {
        DB::beginTransaction();
        try {
            $updatePassword = UserInviteEmail::where(['Email' => $request->Email, 'Token' => $request->Token, 'Status' => UserInviteEmail::ACTIVE])->first();
            if (!$updatePassword || Carbon::parse($updatePassword->CreatedAt)->addHours(24)->toDateTimeString() < Carbon::now('UTC')->toDateTimeString()) {
                return Response::HTTP_UNAUTHORIZED;
            }
            $user = User::updatepassword($request->Email, $request->Password);
            $pass = UserInviteEmail::where(['Email' => $request->Email, 'Token' => $request->Token])->update(['Status' => UserInviteEmail::DELETED]);
            if ($user && $pass) {
                DB::commit();
                return Response::HTTP_OK;
            } else {
                DB::rollBack();
                return Response::HTTP_INTERNAL_SERVER_ERROR;
            }
        } catch (Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }


    public function checkUserActive($email)
    {
        $user = User::where('Email', $email)->first();
        if ($user->UserStatus == User::Active) {
            return ['status' => User::Active];
        } else {
            return ['status' => $user->UserStatus ?? ''];
        }
    }
}
