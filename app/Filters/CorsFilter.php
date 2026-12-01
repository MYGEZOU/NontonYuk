<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Minimal CORS layer for the JSON API.
 *
 * The frontend is served by the same origin, but the endpoints stay usable
 * from other origins (Postman, mobile clients) during development.
 */
class CorsFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // Registered globally; only the JSON API needs CORS headers.
        if (! str_starts_with(ltrim($request->getPath(), '/'), 'api/')) {
            return null;
        }

        $response = Services::response();
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-Requested-With, Accept');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->setHeader('Access-Control-Max-Age', '86400');

        // Answer the browser preflight immediately.
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return $response->setStatusCode(204);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (str_starts_with(ltrim($request->getPath(), '/'), 'api/')) {
            $response->setHeader('Access-Control-Allow-Origin', '*');
        }
    }
}
