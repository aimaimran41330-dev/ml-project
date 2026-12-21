<?php

declare(strict_types=1);

namespace App;

use PDO;

/** User registration, password login and bearer-token sessions. */
final class AuthService
{
    public const TOKEN_TTL_SECONDS = 86400;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string,string> field => message (empty when valid)
     */
    public static function validateCredentials(string $username, string $password): array
    {
        $errors = [];
        if (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)) {
            $errors['username'] = 'must be 3-32 characters: letters, digits or underscore';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors['password'] = 'must be 8-72 characters';
        }

        return $errors;
    }

    /**
     * @return array{id:int, username:string}|null null when the username is taken
     */
    public function register(string $username, string $password): ?array
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM users WHERE username = :u');
        $exists->execute([':u' => $username]);
        if ($exists->fetchColumn() !== false) {
            return null;
        }
        $insert = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, created_at) VALUES (:u, :p, :c)'
        );
        $insert->execute([
            ':u' => $username,
            ':p' => password_hash($password, PASSWORD_DEFAULT),
            ':c' => gmdate('c'),
        ]);

        return ['id' => (int) $this->pdo->lastInsertId(), 'username' => $username];
    }

    /**
     * @return array{token:string, expires_at:string, username:string}|null null on bad credentials
     */
    public function login(string $username, string $password): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :u');
        $stmt->execute([':u' => $username]);
        $row = $stmt->fetch();
        if (!is_array($row) || !is_string($row['password_hash'] ?? null)
            || !password_verify($password, $row['password_hash'])) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $expires = gmdate('c', time() + self::TOKEN_TTL_SECONDS);
        $insert = $this->pdo->prepare(
            'INSERT INTO tokens (token_hash, user_id, expires_at) VALUES (:h, :id, :e)'
        );
        $insert->execute([':h' => hash('sha256', $token), ':id' => $row['id'], ':e' => $expires]);

        return ['token' => $token, 'expires_at' => $expires, 'username' => (string) $row['username']];
    }

    /**
     * @return array{id:int, username:string}|null
     */
    public function authenticate(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.username, t.expires_at FROM tokens t
             JOIN users u ON u.id = t.user_id WHERE t.token_hash = :h'
        );
        $stmt->execute([':h' => hash('sha256', $token)]);
        $row = $stmt->fetch();
        if (!is_array($row) || strtotime((string) $row['expires_at']) < time()) {
            return null;
        }

        return ['id' => (int) $row['id'], 'username' => (string) $row['username']];
    }

    public function logout(string $token): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM tokens WHERE token_hash = :h');
        $stmt->execute([':h' => hash('sha256', $token)]);
    }
}
