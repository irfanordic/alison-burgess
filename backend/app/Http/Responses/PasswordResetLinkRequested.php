<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * POST /auth/forgot-password always gets this same answer, whether or not the
 * address has an account (security review, lesson 26).
 *
 * Fortify's default says "We can't find a user with that email address", which
 * lets anyone test whether a given lawyer uses this app ("account enumeration").
 */
class PasswordResetLinkRequested implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public const MESSAGE = 'If that email address has an account, we’ve sent it a link to choose a new password. It works for 60 minutes.';

    /** Fortify passes the broker's status ("passwords.sent", "passwords.user"…); we deliberately ignore it. */
    public function __construct(public string $status = '') {}

    public function toResponse($request): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE]);
    }
}
