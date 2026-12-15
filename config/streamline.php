<?php

return [
    'class_namespace' => 'App\\Streams',
    'class_postfix' => 'Stream',
    'route' => 'api/streamline',
    'flat_route' => 'api/streamline',
    // Applied per request (via StreamlineGate) to every non-guest stream.
    'middleware' => ['auth:sanctum'],

    // Streams reachable without auth — by slug ...
    'guest_streams' => [
        'auth/guest',
    ],

    // ... or by resolved Stream class (FQCN).
    'guest_classes' => [],
];
