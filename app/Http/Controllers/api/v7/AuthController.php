<?php

namespace App\Http\Controllers\api\v7;

use App\Services\v7\{
    Authenticate as AuthService,
    KeycloakService,
};
use App\Http\Controllers\Controller;
use JWTAuth;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\{
    RefreshToken,
    User\User as UserModel
};
use App\Models\Transaction\Subscription;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;
use OpenTelemetry\API\Globals;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;

class AuthController extends Controller
{
    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var
     */
    protected $startExecutionTime;
    protected $auth;

    /**
	 * @var \App\Services\v7\KeycloakService
	 *
	 */
	protected $keycloakService;

    /**
     * Create a new AuthController instance.
     */
    public function __construct()
    {
        $this->auth = new AuthService();
        $this->keycloakService = new KeycloakService();
        $this->startExecutionTime = microtime(true);
    }

    public function login(Request $request)
    {
        try {
            $this->response = $this->auth->check($request);

            // Handling different responses based on status
            if ($this->response['status'] == UserModel::INVALID_CREDENTIALS) {
                $this->message = __(UserModel::INVALID_CREDENTIALS);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } elseif ($this->response['status'] == UserModel::INACTIVE) {
                $this->message = __('message.account_inactive');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } elseif ($this->response['status'] == UserModel::CANCELLED || $this->response['status'] == UserModel::DELETED) {
                $this->message = __('message.account_request', ['name' => 'Cancelled']);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } elseif ($this->response['subscriptionStatus'] == Subscription::DELETED || $this->response['subscriptionStatus'] == Subscription::INACTIVE) {
                $this->message = __('message.subscription_expired');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else {
                // Prepare response
                $res = [];
                $res['emailEnabled'] = $this->response['emailEnabled'];
                $res['phoneEnabled'] = $this->response['phoneEnabled'];
                $res['enableMFA'] = $this->response['enableMFA'];
                $this->message = __('message.login_successfully');

                // Return response
                return $this->sendResponse(
                    $this->message,
                    $this->status,
                    $res,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    public function mobileLogin(Request $request)
    {
        try {
            $this->response = $this->auth->check($request, true);
            if ($this->response['status'] == UserModel::INVALID_CREDENTIALS) {
                $this->message =  __(UserModel::INVALID_CREDENTIALS);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } elseif ($this->response['status'] == UserModel::INACTIVE) {
                $this->message = __('message.account_inactive');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } elseif ($this->response['status'] == UserModel::CANCELLED) {
                $this->message = __('message.account_request', ['name' => 'Cancelled']);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else {
                $res = $this->respondWithToken($this->response['token']);
                $res['emailEnabled'] = $this->response['emailEnabled'];
                $res['phoneEnabled'] = $this->response['phoneEnabled'];
                $res['refreshToken'] = $this->response['refreshToken'];
                $res['details'] = json_decode($this->response['details']);
                $this->message = __('message.login_successfully');
                return  $this->sendResponse(
                    $this->message,
                    $this->status,
                    $res,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    /**
     * Get the authenticated User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAuthUser(Request $request)
    {
        try {
            return $this->auth->getUserInfo();
        } catch (TokenExpiredException $e) {
            return $this->sendError(__('message.token_expired'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (TokenInvalidException $e) {
            return $this->sendError(__('message.token_invalid'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (JWTException $e) {
            return $this->sendError(__('message.token_absent'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    /**
     * Get the authenticated User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function user(Request $request) {
        try {
            return $this->auth->user();
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    public function company(Request $request) {
        try {
            return $this->auth->company();
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    public function subscription(Request $request) {
        try {
            return $this->auth->subscription();
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    public function permission(Request $request) {
        try {
            return $this->auth->permission();
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    public function otherInfo(Request $request) {
        try {
            return $this->auth->otherInfo();
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    /**
     * Log the user out (Invalidate the token).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {
        try {
            $user = UserModel::find($request->userId);
            if ($user) {
                Redis::del('userClientStatus:' . $user->UserId, $user->userClientLink->userClient->ClientStatus);
            }

            $this->keycloakService->logout($request);

            $this->message = __('message.logout');
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $request, $e->getCode());
        }
    }

    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        try {
            $payload = auth('api')->payload();
            return $this->respondWithToken(auth('api')->setTTL(config('jwt.ttl'))->tokenById($payload['sub']));
        } catch (TokenExpiredException $e) {
            return $this->sendError(__('message.token_expired'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (TokenInvalidException $e) {
            return $this->sendError(__('message.token_invalid'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (JWTException $e) {
            return $this->sendError(__('message.token_absent'), Response::HTTP_UNAUTHORIZED, microtime(true) - $this->startExecutionTime);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * This used to respond with Auth Token
     * @param $token
     * @return array
     */
    protected function respondWithToken($token)
    {
        return array(
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => (int)config('jwt.ttl')
        );
    }

    /**
     * This is used to delete Refresh Token
     * @Param $userId
     * @Param $deviceId
     */
    public function deleteRefreshToken($request, $UserId)
    {
        $deleteToken = RefreshToken::where('UserId', $UserId)
            ->where('DeviceId', $request->DeviceId)
            ->Delete();
    }
}
