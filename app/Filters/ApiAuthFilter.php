<?php

namespace App\Filters;

use App\Libraries\Auth;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Bearer-token guard for /api/*.
 *
 * Only the sha256 hash of a token is stored, so the raw token never touches
 * the database. Filter arguments decide the required role: `apiauth:admin`.
 */
class ApiAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $header = $request->getHeaderLine('Authorization');

        if (! preg_match('/^Bearer\s+([A-Fa-f0-9]{64})$/', $header, $matches)) {
            return $this->deny(401, 'Token tidak ditemukan. Silakan masuk terlebih dahulu.');
        }

        $user = db_connect()->table('users')
            ->select('user_id, full_name, email, phone, role')
            ->where('api_token', hash('sha256', $matches[1]))
            ->get()
            ->getRowArray();

        if ($user === null) {
            return $this->deny(401, 'Sesi sudah berakhir. Silakan masuk kembali.');
        }

        $requiredRole = $arguments[0] ?? null;

        if ($requiredRole !== null && $user['role'] !== $requiredRole) {
            return $this->deny(403, 'Akses ditolak. Halaman ini hanya untuk ' . $requiredRole . '.');
        }

        $user['user_id'] = (int) $user['user_id'];

        Auth::set($user);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function deny(int $status, string $message): ResponseInterface
    {
        return Services::response()
            ->setStatusCode($status)
            ->setJSON(['status' => false, 'message' => $message, 'errors' => new \stdClass()]);
    }
}
