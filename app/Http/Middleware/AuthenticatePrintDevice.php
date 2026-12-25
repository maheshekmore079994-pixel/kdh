<?php

namespace App\Http\Middleware;

use App\Services\PrintAgent\PrintAgentException;
use App\Services\PrintAgent\PrintAgentService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opaque per-device bearer credential (hash compared). The request never carries a device id of its own. */
class AuthenticatePrintDevice
{
    public function __construct(private PrintAgentService $agent) {}

    public function handle(Request $request, Closure $next): Response
    {
        $device = $this->agent->authenticate($request->bearerToken());
        if ($device === null) {
            throw PrintAgentException::unauthenticated();
        }
        if ($device->isRevoked()) {
            throw PrintAgentException::forbidden('device revoked');
        }
        $request->attributes->set('print_device', $device);

        return $next($request);
    }
}
