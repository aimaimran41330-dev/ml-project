<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /**
     * @param array<mixed>|null $body
     * @param array<string,string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly ?array $body = null,
        public readonly array $headers = [],
    ) {
    }

    /**
     * @param array<string,string> $extra
     */
    public function withHeaders(array $extra): self
    {
        return new self($this->status, $this->body, $extra + $this->headers);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->body !== null) {
            echo json_encode($this->body);
        }
    }
}
