<?php

namespace App\Http\Controllers\api\v1;

use App\Services\v1\{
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

    /**
     * Create a new AuthController instance.
     */
    public function __construct()
    {
        $this->auth = new AuthService();
        $this->startExecutionTime = microtime(true);
    }

    /**
     * Login Todo
     * @OA\Post (
     *     path="/login",
     *     tags={"Login"},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="Email",
     *                          type="string"
     *                      ),
     *                      @OA\Property(
     *                          property="Password",
     *                          type="string"
     *                      )
     *                 ),
     *                 example={
     *                     "email":"heyyo@yopmail.com",
     *                     "Password":"11111111a@A"
     *                }
     *             )
     *         )
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="success",
     *          @OA\JsonContent(
     *              @OA\Property(property="status", type="boolean", example=true),
     *              @OA\Property(property="execution_time", type="string", example="0.23013496398926"),
     *              @OA\Property(property="content_size", type="integer", example=48),
     *              @OA\Property(property="status_code", type="integer", example=200),
     *              @OA\Property(property="message", type="string", example="You are logged In successfully."),
     *             @OA\Property(
     *                 type="object",
     *                 property="data",
     *                  @OA\Property(
     *                  property="access_token",
     *                  type="string",
     *                  example="token"
     *                 ),
     *                  @OA\Property(
     *                  property="token_type",
     *                  type="string",
     *                  example="bearer"
     *                 ),
     *                 @OA\Property(
     *                  property="expires_in",
     *                  type="integer",
     *                  example=3600
     *                 ),
     *                 @OA\Property(
     *                  property="emailEnabled",
     *                  type="integer",
     *                  example=0
     *                 ),
     *                 @OA\Property(
     *                  property="phoneEnabled",
     *                  type="integer",
     *                  example=0
     *                 )
     *              )
     *          )
     *      ),
     *      @OA\Response(
     *          response=400,
     *          description="invalid",
     *          @OA\JsonContent(
     *              @OA\Property(property="msg", type="string", example="Bad request"),
     *          )
     *      )
     * )
     */
    public function login(Request $request)
    {
        try {
            $this->response = $this->auth->check($request);
            if ($this->response['status'] == UserModel::INVALID_CREDENTIALS) {
                $this->message =  __(UserModel::INVALID_CREDENTIALS);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else if ($this->response['status'] == UserModel::INACTIVE) {
                $this->message = __('message.account_inactive');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else if ($this->response['status'] == UserModel::CANCELLED || $this->response['status'] == UserModel::DELETED) {
                $this->message = __('message.account_request', ['name' => 'Cancelled']);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else if ($this->response['subscriptionStatus'] == Subscription::DELETED || $this->response['subscriptionStatus'] == Subscription::INACTIVE) {
                $this->message = __('message.subscription_expired');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else {
                // return array_push($this->respondWithToken($response['token']), ['EmailEnabled' => 1]);
                //$res = $this->respondWithToken($this->response['token'])->getOriginalContent();
                // $res = $this->respondWithToken($this->response['token']);
                $res = [];
                $res['emailEnabled'] = $this->response['emailEnabled'];
                $res['phoneEnabled'] = $this->response['phoneEnabled'];
                // $res['refreshToken'] = $this->response['refreshToken'];
                //return $res;
                $this->message = __('message.login_successfully');
                return  $this->sendResponse(
                    $this->message,
                    $this->status,
                    $res,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Login Todo
     * @OA\Post (
     *     path="/login",
     *     tags={"Login"},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="Email",
     *                          type="string"
     *                      ),
     *                      @OA\Property(
     *                          property="Password",
     *                          type="string"
     *                      )
     *                 ),
     *                 example={
     *                     "email":"heyyo@yopmail.com",
     *                     "Password":"11111111a@A"
     *                }
     *             )
     *         )
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="success",
     *          @OA\JsonContent(
     *              @OA\Property(property="status", type="boolean", example=true),
     *              @OA\Property(property="execution_time", type="string", example="0.23013496398926"),
     *              @OA\Property(property="content_size", type="integer", example=48),
     *              @OA\Property(property="status_code", type="integer", example=200),
     *              @OA\Property(property="message", type="string", example="You are logged In successfully."),
     *              @OA\Property(
     *                 type="object",
     *                 property="data",
     *                  @OA\Property(
     *                  property="access_token",
     *                  type="string",
     *                  example="token"
     *                 ),
     *                  @OA\Property(
     *                  property="token_type",
     *                  type="string",
     *                  example="bearer"
     *                 ),
     *                 @OA\Property(
     *                  property="expires_in",
     *                  type="integer",
     *                  example=3600
     *                 ),
     *                 @OA\Property(
     *                  property="emailEnabled",
     *                  type="integer",
     *                  example=0
     *                 ),
     *                 @OA\Property(
     *                  property="phoneEnabled",
     *                  type="integer",
     *                  example=0
     *                 )
     *              ),
     *              @OA\Property(
     *                 type="object",
     *                 property="details"
     *              )
     *      ),
     *      @OA\Response(
     *          response=400,
     *          description="invalid",
     *          @OA\JsonContent(
     *              @OA\Property(property="msg", type="string", example="Bad request"),
     *          )
     *      )
     * )
     */
    public function mobileLogin(Request $request)
    {
        try {
            $this->response = $this->auth->check($request, true);
            if ($this->response['status'] == UserModel::INVALID_CREDENTIALS) {
                $this->message =  __(UserModel::INVALID_CREDENTIALS);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else if ($this->response['status'] == UserModel::INACTIVE) {
                $this->message = __('message.account_inactive');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else if ($this->response['status'] == UserModel::CANCELLED) {
                $this->message = __('message.account_request', ['name' => 'Cancelled']);
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                return $this->sendError($this->message, $this->status);
            } else {
                // return array_push($this->respondWithToken($response['token']), ['EmailEnabled' => 1]);
                //$res = $this->respondWithToken($this->response['token'])->getOriginalContent();
                $res = $this->respondWithToken($this->response['token']);
                $res['emailEnabled'] = $this->response['emailEnabled'];
                $res['phoneEnabled'] = $this->response['phoneEnabled'];
                $res['refreshToken'] = $this->response['refreshToken'];
                $res['details'] = json_decode($this->response['details']);
                //return $res;
                $this->message = __('message.login_successfully');
                return  $this->sendResponse(
                    $this->message,
                    $this->status,
                    $res,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
        } catch (\Exception $e) {
            return $this->apiException($e);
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
            return $this->apiException($e);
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

            KeycloakService::logout($request);

            $this->message = __('message.logout');
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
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
