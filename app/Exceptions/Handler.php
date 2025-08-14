<?php

namespace App\Exceptions;

use App\Models\User\User;
use Illuminate\Auth\AuthenticationException;
use KeycloakGuard\Exceptions\TokenException;
use KeycloakGuard\Exceptions\ResourceAccessNotAllowedException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use KeycloakGuard\Exceptions\UserNotFoundException;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use Throwable;
use PDOException;
use Illuminate\Support\Facades\Log;
use App\Exceptions\CustomException;

class Handler extends ExceptionHandler
{

    use ExceptionTrait;

    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Report or log an exception.
     *
     * @param  \Throwable  $exception
     * @return void
     *
     * @throws \Throwable
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $exception
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws \Throwable
     */
    public function render($request, Throwable $exception)
    {

        if ($exception instanceof \Illuminate\Session\TokenMismatchException) {
            return redirect()->route('login')->with('error', __('auth.session_expired'));
        }

        if ($exception instanceof TokenException) {
            return response()->json(['error' => ['message' => __('message.unauthenticated')]], HttpFoundationResponse::HTTP_UNAUTHORIZED);
        }

        if ($exception instanceof ResourceAccessNotAllowedException) {
            return response()->json(['error' => ['message' => __('message.invalid_credentials')]], HttpFoundationResponse::HTTP_UNAUTHORIZED);
        }

        if ($exception instanceof UserNotFoundException) {
            return response()->json(['error' => ['message' => __('message.invalid_credentials')]], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($exception instanceof \Illuminate\Routing\Exceptions\UrlGenerationException) {
            return response()->json(['error' => ['message' => $exception->getMessage()]], HttpFoundationResponse::HTTP_UNAUTHORIZED);
        }

        if ($exception instanceof \Exception && (str_contains($exception->getMessage(), 'column') || str_contains($exception->getMessage(), 'Duplicate entry'))) {
            Log::channel('database_error')->error($exception->getMessage());
            return response()->json(['error' => ['message' => __('message.something_went_wrong_please_try_again')]], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($exception instanceof PDOException) {
            Log::channel('database_error')->error($exception->getMessage() . "PDO EXCEPTION");
            return response()->json(['error' => ['message' => __('message.something_went_wrong_please_try_again')]], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($request->expectsJson()) {
            if ($exception instanceof AuthenticationException || $exception instanceof TokenException) {
                return response()->json(['error' => ['message' => $exception->getMessage()]], HttpFoundationResponse::HTTP_UNAUTHORIZED);
            }
            return $this->apiException($request, $exception);
        }

        if ($exception instanceof CustomException) {
            return response()->json(['message' => $exception->getMessage()], $exception->getCode());
        }
        return parent::render($request, $exception);
    }
}
