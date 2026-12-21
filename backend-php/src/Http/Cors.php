<?php

declare(strict_types=1);

namespace App\Http;

/** Cross-Origin Resource Sharing: only origins listed in CORS_ORIGINS may call the API from a browser. */
final class Cors
{
    /** @var list<string> */
    private array $allowed;

    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(array $allowedOrigins)
    {
        $this->allowed = $allowedOrigins;
    }

    public static function fromEnv(?string $value): self
    {
        $list = array_values(array_filter(array_map('trim', explode(',', $value ?? ''))));

        return new self($list);
    }

    public function apply(Request $request, Response $response): Response
    {
        $origin = $request->header('origin');
        if ($origin === null || !in_array($origin, $this->allowed, true)) {
            return $response;
        }

        return $response->withHeaders([
            'Access-Control-Allow-Origin' => $origin,
            'Vary' => 'Origin',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Max-Age' => '600',
        ]);
    }
}
