<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'E-Learning Platform API',
        'status' => 'ok',
        'docs' => '/api',
    ]);
});
