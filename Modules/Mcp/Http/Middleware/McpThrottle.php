<?php

namespace Modules\Mcp\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

class McpThrottle extends ThrottleRequests
{
    // Laravel 5.5 otherwise shares one counter across all routes on a host.
    protected function resolveRequestSignature($request)
    {
        return sha1('mcp|'.$request->route()->uri().'|'.$request->ip());
    }
}
