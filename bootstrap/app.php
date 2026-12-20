<?php

use App\Ai\Exceptions\CostCeilingExceeded;
use App\Extraction\Exceptions\InvalidDocument;
use App\Extraction\Exceptions\NoTextLayer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn ($request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(fn (NoTextLayer $error, Request $request) => response()->json([
            'error' => 'no_text_layer',
            'message' => $error->getMessage(),
        ], 422));

        $exceptions->render(fn (InvalidDocument $error, Request $request) => response()->json([
            'error' => 'invalid_document',
            'message' => $error->getMessage(),
        ], 422));

        $exceptions->render(fn (CostCeilingExceeded $error, Request $request) => response()->json([
            'error' => 'cost_ceiling_exceeded',
            'message' => $error->getMessage(),
        ], 422));
    })->create();
