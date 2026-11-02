<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Google no longer accepts our refresh token: the member removed the app in
 * their Google account, changed their password, or the token expired from
 * disuse. Only reconnecting fixes it.
 */
class GmailAccessRevoked extends RuntimeException {}
