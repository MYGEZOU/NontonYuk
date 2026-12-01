<?php

namespace App\Controllers\Api;

use App\Libraries\Auth;

class AuthController extends BaseApiController
{
    private const LOGIN_MAX_ATTEMPTS = 10;
    private const LOGIN_WINDOW_SECONDS = 60;

    public function register()
    {
        $input = $this->payload();

        $rules = [
            'full_name' => ['label' => 'Nama lengkap', 'rules' => 'required|min_length[3]|max_length[100]'],
            'email'     => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[100]|is_unique[users.email]'],
            'password'  => ['label' => 'Kata sandi', 'rules' => 'required|min_length[8]|max_length[72]'],
            'phone'     => ['label' => 'Nomor HP', 'rules' => 'permit_empty|min_length[8]|max_length[20]|regex_match[/^[0-9+\-\s]+$/]'],
        ];

        if (! $this->validate($rules, $this->indonesianMessages($rules))) {
            return $this->fail('Data pendaftaran belum lengkap.', $this->validationErrors(), 422);
        }

        $db  = db_connect();
        $now = self::jakartaNow();

        $db->table('users')->insert([
            'full_name'     => trim((string) $input['full_name']),
            'email'         => mb_strtolower(trim((string) $input['email'])),
            'password_hash' => password_hash((string) $input['password'], PASSWORD_BCRYPT),
            'phone'         => trim((string) ($input['phone'] ?? '')) ?: null,
            'role'          => 'customer',
            'created_at'    => $now->format('Y-m-d H:i:s'),
        ]);

        $userId = (int) $db->insertID();

        // Registering also signs the customer in — one less step before booking.
        $token = $this->issueToken($userId);

        return $this->created([
            'token' => $token,
            'user'  => [
                'user_id'   => $userId,
                'full_name' => trim((string) $input['full_name']),
                'email'     => mb_strtolower(trim((string) $input['email'])),
                'role'      => 'customer',
            ],
        ], 'Selamat datang di NontonYuk! Akun kamu sudah aktif.');
    }

    public function login()
    {
        $input = $this->payload();

        $rules = [
            'email'    => ['label' => 'Email', 'rules' => 'required|valid_email'],
            'password' => ['label' => 'Kata sandi', 'rules' => 'required'],
        ];

        if (! $this->validate($rules, $this->indonesianMessages($rules))) {
            return $this->fail('Email dan kata sandi wajib diisi.', $this->validationErrors(), 422);
        }

        $throttleKey = 'login_' . md5((string) $this->request->getIPAddress());
        $attempts    = (int) (cache($throttleKey) ?? 0);

        if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
            return $this->fail('Terlalu banyak percobaan masuk. Coba lagi dalam satu menit.', [], 429);
        }

        $email = mb_strtolower(trim((string) $input['email']));
        $user  = db_connect()->table('users')
            ->select('user_id, full_name, email, phone, role, password_hash')
            ->where('email', $email)
            ->get()
            ->getRowArray();

        if ($user === null || ! password_verify((string) $input['password'], $user['password_hash'])) {
            cache()->save($throttleKey, $attempts + 1, self::LOGIN_WINDOW_SECONDS);

            return $this->fail('Email atau kata sandi salah.', [], 401);
        }

        cache()->delete($throttleKey);

        $token = $this->issueToken((int) $user['user_id']);

        return $this->ok([
            'token' => $token,
            'user'  => [
                'user_id'   => (int) $user['user_id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ],
        ], 'Berhasil masuk. Selamat menonton!');
    }

    public function logout()
    {
        $user = Auth::user();

        db_connect()->table('users')
            ->where('user_id', $user['user_id'])
            ->update(['api_token' => null]);

        return $this->ok(null, 'Kamu sudah keluar.');
    }

    public function me()
    {
        return $this->ok(['user' => Auth::user()], 'Sesi valid');
    }

    /**
     * Creates a 64-character token and stores only its sha256 hash.
     */
    private function issueToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        db_connect()->table('users')
            ->where('user_id', $userId)
            ->update(['api_token' => hash('sha256', $token)]);

        return $token;
    }
}
