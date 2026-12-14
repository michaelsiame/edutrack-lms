<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // "Page Expired" (419): the form was opened in an earlier session, usually
        // a phone tab left open for hours. Instead of a dead-end error page, send
        // the person back to the page with what they typed (never passwords) and
        // a plain note, so tapping the button again works. Exam answers survive
        // too: the exam page restores them from the phone.
        $this->renderable(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            // Usually the same page the form is on (the login form posts to /login).
            // The redirect is a GET, which never fails this check, so it cannot loop.
            $back = url()->previous() ?: url('/');

            return redirect()->to($back)
                ->withInput($request->except(array_merge($this->dontFlash, ['_token'])))
                ->with('warning', 'This page had been open for a long time, so it was refreshed. Please try again.');
        });
    }
}
