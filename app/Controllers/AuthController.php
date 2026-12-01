<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuthService;
use App\Validation\Input;

final class AuthController
{
    public function show(): void
    {
        render('login', ['title' => 'Selamat datang']);
    }

    public function login(array $data): never
    {
        $user = (new AuthService())->login(
            Input::text($data['username'] ?? '', 'Username', 50),
            Input::text($data['password'] ?? '', 'Password', 255),
            $_SERVER['REMOTE_ADDR'] ?? 'local',
        );
        unset($_SESSION['old'], $_SESSION['flash']);
        redirect($user['is_owner'] ? '/dashboard' : '/pos');
    }

    public function logout(): never
    {
        (new AuthService())->logout();
        redirect('/login');
    }
}
