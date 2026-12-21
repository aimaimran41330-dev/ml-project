<?php

declare(strict_types=1);

namespace Tests;

use App\AuthService;
use App\Database;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->auth = new AuthService((new Database(':memory:'))->pdo());
    }

    public function testRegisterAndLogin(): void
    {
        $user = $this->auth->register('aima_01', 'secret-pass');
        $this->assertNotNull($user);
        $session = $this->auth->login('aima_01', 'secret-pass');
        $this->assertNotNull($session);
        $this->assertSame(64, strlen($session['token']));
        $me = $this->auth->authenticate($session['token']);
        $this->assertSame('aima_01', $me['username'] ?? null);
    }

    public function testDuplicateUsernameIsRejected(): void
    {
        $this->auth->register('aima_01', 'secret-pass');
        $this->assertNull($this->auth->register('aima_01', 'another-pass'));
    }

    public function testWrongPasswordAndUnknownUser(): void
    {
        $this->auth->register('aima_01', 'secret-pass');
        $this->assertNull($this->auth->login('aima_01', 'wrong-pass'));
        $this->assertNull($this->auth->login('nobody', 'secret-pass'));
    }

    public function testLogoutInvalidatesToken(): void
    {
        $this->auth->register('aima_01', 'secret-pass');
        $session = $this->auth->login('aima_01', 'secret-pass');
        $this->assertNotNull($session);
        $this->auth->logout($session['token']);
        $this->assertNull($this->auth->authenticate($session['token']));
        $this->assertNull($this->auth->authenticate(null));
    }

    public function testCredentialRules(): void
    {
        $this->assertSame([], AuthService::validateCredentials('good_name', 'longenough'));
        $errors = AuthService::validateCredentials('a b', 'short');
        $this->assertArrayHasKey('username', $errors);
        $this->assertArrayHasKey('password', $errors);
    }
}
