<?php

declare(strict_types=1);

namespace App\Http;

final class Request
{
    /**
     * @param array<string,string> $headers lower-case header names
     * @param array<string,string> $query
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $query = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($value) && str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $query = [];
        foreach ($_GET as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $query[$key] = $value;
            }
        }
        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
        $body = file_get_contents('php://input');

        return new self(
            strtoupper($method),
            self::normalizePath(is_string($path) ? $path : '/'),
            $headers,
            $body === false ? '' : $body,
            $query,
        );
    }

    public static function normalizePath(string $path): string
    {
        return '/' . trim($path, '/');
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');
        if ($header === null || !preg_match('/^Bearer\s+([A-Fa-f0-9]{64})$/', $header, $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * @return array<string,mixed>|null null when the body is not a JSON object
     */
    public function json(): ?array
    {
        $data = json_decode($this->body, true);
        if (!is_array($data)) {
            return null;
        }
        if ($data !== [] && array_is_list($data)) {
            return null;
        }

        /** @var array<string,mixed> $data */
        return $data;
    }
}
