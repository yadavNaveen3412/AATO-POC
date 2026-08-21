<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| SCORM player
|--------------------------------------------------------------------------
|
| A web route rather than an API one, because it returns the runtime itself:
| an HTML page that defines window.API and frames the course beneath it.
|
| SCORM content locates the LMS by walking up window.parent, so there has to be
| a parent window holding that object. This is the difference cmi5 removes —
| and the reason SCORM content cannot be served from an isolated origin, since
| the browser only lets it reach a same-origin parent.
|
| Outside the Sanctum group: the learner's browser opens it directly, holding a
| single-use launch token rather than their own session.
*/
Route::get('/scorm/play', [\App\Http\Controllers\ScormPlayerController::class, 'show'])
    ->name('scorm.play');
