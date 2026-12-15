<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Logs in through the real login form and returns the session that carries the cookie.
 */
final class Login
{
    public static function session(string $email, string $password): ?Session
    {
        $session = Session::make();
        $page = $session->get('/login');
        $token = Page::csrf($page->body);
        if ($page->status !== 200 || $token === '') {
            return null;
        }
        $answer = $session->postForm('/login', ['_token' => $token, 'email' => $email, 'password' => $password]);
        if ($answer->status !== 302 || str_contains($answer->locationPath(), '/login')) {
            return null;
        }

        return $session;
    }
}
