<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cabeceras de seguridad en todas las respuestas (config/security.php). No pisa las que ya puso la respuesta. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ((array) config('security.headers') as $name => $value) {
            if (filled($value) && ! $response->headers->has($name)) {
                $response->headers->set($name, (string) $value);
            }
        }

        $maxAge = (int) config('security.hsts_max_age');
        if ($maxAge > 0 && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', "max-age={$maxAge}; includeSubDomains");
        }

        return $response;
    }
}
