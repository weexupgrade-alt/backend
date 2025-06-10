<?php

namespace App\Exceptions;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that should not be reported.
     *
     * @var array
     */
    protected $dontReport = [
        \Illuminate\Auth\AuthenticationException::class,
        \Illuminate\Auth\Access\AuthorizationException::class,
        \Symfony\Component\HttpKernel\Exception\HttpException::class,
        \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        \Illuminate\Session\TokenMismatchException::class,
        \Illuminate\Validation\ValidationException::class,
        \Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException::class,
        LogicException::class,
        ApiV3Exception::class,
        InventoryException::class,
        TransferException::class
    ];

    /**
     * Report or log an exception.
     *
     * This is a great spot to send exceptions to Sentry, Bugsnag, etc.
     *
     * @param \Exception $exception
     *
     * @return void
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);

        if (!app()->environment('local') && $this->shouldReport($exception)) {
            \App\Services\Internal\Notify\Feishu::sendNotifyText(str_limit($exception, 3000), Feishu::LEVEL_ERROR, [
                Feishu::TAG_EXCEPTION
            ]);
        }
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Exception               $exception
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\Response
     */
    public function render($request, Throwable $exception)
    {
        if ($exception instanceof LogicException || $exception instanceof InventoryException) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->getCode(),
            ], 422);
        } elseif ($exception instanceof \Tymon\JWTAuth\Exceptions\TokenExpiredException) {
            return response()->json([
                'message' => 'Token Expired.',
                'code' => $exception->getCode(),
            ], 401);
        } elseif ($exception instanceof \Tymon\JWTAuth\Exceptions\TokenInvalidException) {
            return response()->json([
                'message' => 'Invalid Token.',
                'code' => $exception->getCode(),
            ], 401);
        } elseif ($exception instanceof \Illuminate\Validation\ValidationException) {
            $message = collect($exception->errors())->first()[0] ?? '';

            return response()->json([
                'message' => $message,
                'code' => 400,
            ], 400);
        } elseif ($exception instanceof ApiV3Exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code'    => $exception->getCode(),
            ], 422);
        } elseif ($exception instanceof TransferException) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code'    => $exception->getCode(),
            ], 422);
        }

        if ($exception instanceof TokenMismatchException) {
            return redirect($request->fullUrl())->with('csrf_error', "Oops! Seems you couldn't submit form for a long time. Please try again.");
        } elseif ($exception instanceof \Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException) {
            return $request->expectsJson() ?
            response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->getCode(),
            ], 401) : redirect(Helper::frontendUrl());
        }

        return parent::render($request, $exception);
    }

    /**
     * Convert an authentication exception into an unauthenticated response.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\Response
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        return response()->json(['errors' => Helper::trans('auth.common.unauthenticated')], 401);
    }
}
