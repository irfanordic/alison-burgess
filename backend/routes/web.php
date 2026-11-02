<?php

use App\Http\Controllers\GmailCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Google sends the browser here after its consent screen (through the frontend's /backend
// proxy, so the login cookie comes along). A page visit, not an API call: it needs the
// session to check the OAuth "state", and it answers with a redirect.
Route::get('/gmail/callback', GmailCallbackController::class)->middleware('throttle:20,1');
