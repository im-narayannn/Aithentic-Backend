<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePassword;
use App\Services\v8\ForgetPassword;
use Illuminate\Http\Request;
use App\Models\User\User as UserModel;
use Symfony\Component\HttpFoundation\Response;

class ForgetPasswordController extends Controller
{
    protected $forgotPasswordService;
    public function __construct()
    {
        $this->forgotPasswordService = new ForgetPassword();
    }
    public function postEmail(Request $request)
    {
        $validator = $this->getValidationFactory()->make(
            $request->all(),
            ['Email' => 'required|email|max:255|exists:User'],
            [
                'Email.required' => 'Email is required.',
                'Email.exists' => 'You have entered an invalid User ID.',
                'Email.regex' => 'Invalid User ID',
            ]
        );

        if ($validator->fails())
            return response()->json(
                ['status' => Response::HTTP_UNPROCESSABLE_ENTITY, 'message' => $validator->errors()],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );

        try {
            $response = $this->forgotPasswordService->checkUserActive($request->Email);
            if ($response['status'] == UserModel::INACTIVE) {
                return response()->json(
                    ['status' => Response::HTTP_UNAUTHORIZED, 'message' => __('message.account_inactive')],
                    Response::HTTP_UNAUTHORIZED
                );
            } else if ($response['status'] == UserModel::CANCELLED) {
                return response()->json(
                    ['status' => Response::HTTP_UNAUTHORIZED, 'message' => __('message.account_cancelled')],
                    Response::HTTP_UNAUTHORIZED
                );
            }
            $res = $this->forgotPasswordService->sendEmail($request);
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            $message = __('message.something_went_wrong_please_try_again');
            if ($res) {
                $status = Response::HTTP_OK;
                $message = __('message.password_reset_link');
            }
            return response()->json(
                ['status' => $status, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }
    public function updatePassword(UpdatePassword $request)
    {
        try {

            $response = $this->forgotPasswordService->checkUserActive($request->Email);
            if ($response['status'] == UserModel::INACTIVE) {
                return response()->json(
                    ['status' => Response::HTTP_UNAUTHORIZED, 'message' => __('message.account_inactive')],
                    Response::HTTP_UNAUTHORIZED
                );
            } else if ($response['status'] == UserModel::CANCELLED) {
                return response()->json(
                    ['status' => Response::HTTP_UNAUTHORIZED, 'message' => __('message.account_cancelled')],
                    Response::HTTP_UNAUTHORIZED
                );
            }

            $res = $this->forgotPasswordService->updatePassword($request);
            $status = '';
            $message = '';
            if ($res == Response::HTTP_UNAUTHORIZED) {
                $status = Response::HTTP_UNAUTHORIZED;
                $message = __('message.unauthorized_access');
            } else if ($res == Response::HTTP_OK) {
                $status = Response::HTTP_OK;
                $message = __('message.password_changed');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['status' => $status, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }
}
