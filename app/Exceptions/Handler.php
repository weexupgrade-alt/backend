<?php

namespace App\Exceptions;

use ElfSundae\BearyChat\Laravel\Jobs\SendBearyChat;
use Exception;
use Throwable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;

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
        LogicException::class,
        InventoryException::class,
        ChargeException::class,
    ];

    /**
     * Report or log an exception.
     *
     * This is a great spot to send exceptions to Sentry, Bugsnag, etc.
     *
     * @param  \Exception  $exception
     * @return void
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);

        if (app()->environment('production') && $this->shouldReport($exception)) {
            dispatch(
                (new SendBearyChat)
                    ->client('default')
                    ->text('New Exception!')
                    ->notification('New Exception: ' . get_class($exception))
                    ->markdown(false)
                    ->add(str_limit($exception, 3000), get_class($exception), null, '#a0a0a0')
            );
        }
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Exception  $exception
     * @return \Illuminate\Http\Response
     */
    public function render($request, Throwable $exception)
    {
        if ($exception instanceof LogicException || $exception instanceof InventoryException || $exception instanceof ChargeException) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->getCode(),
            ], 422);
        }
        //
        if ($exception instanceof TokenMismatchException) {
            return redirect($request->fullUrl())->with('csrf_error', "Oops! Seems you couldn't submit form for a long time. Please try again.");
        }

        return parent::render($request, $exception);
    }

    /**
     * Convert an authentication exception into an unauthenticated response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Auth\AuthenticationException  $exception
     * @return \Illuminate\Http\Response
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        $redirectUrl = route('login');

        if (in_array('admin', $exception->guards())) {
            $redirectUrl = route('admin.login');
        }

        return redirect()->guest($redirectUrl);
    }
}
