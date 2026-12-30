<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

/*
|--------------------------------------------------------------------------
| OpenAPI documentation (Scramble)
|--------------------------------------------------------------------------
|
| The document is generated from the routes, Form Requests and Resources, so a
| new endpoint is documented without extra work. Only the options that differ
| from the package defaults are listed here; the package merges the rest.
|
*/

return [

    // Documents the versioned endpoints only, leaving the docs routes out.
    'api_path' => 'api/v1',

    'info' => [
        'version' => '1.0.0',
        'description' => 'Soccer management system for a group of friends. '
            .'Sign in through `POST /auth/login` and send the returned token as a bearer token.',
    ],

    'renderer' => 'swagger',

    'renderers' => [
        'swagger' => [
            'view' => 'documentation',
        ],
    ],

    // Open in the local environment only (see RestrictedDocsAccess).
    'middleware' => [
        RestrictedDocsAccess::class,
    ],

    // Marks routes behind `auth:sanctum` as requiring the bearer token.
    'security_strategy' => MiddlewareAuthSecurityStrategy::class,

];
