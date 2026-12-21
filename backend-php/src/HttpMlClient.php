<?php

declare(strict_types=1);

namespace App;

/** Calls the Flask ML service over HTTP (Docker network name: ml-service). */
final class HttpMlClient implements MlClient
{
    public function __construct(private readonly string $baseUrl, private readonly int $timeout = 30)
    {
    }

    public function health(): array
    {
        return $this->request('GET', '/health');
    }

    public function predict(array $features): array
    {
        return $this->request('POST', '/predict', json_encode($features, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{status:int, body:array<string,mixed>}
     */
    private function request(string $method, string $path, ?string $json = null): array
    {
        $ch = curl_init(rtrim($this->baseUrl, '/') . $path);
        if ($ch === false) {
            return ['status' => 502, 'body' => ['error' => 'Model service unavailable']];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $output = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($output)) {
            return ['status' => 502, 'body' => ['error' => 'Model service unavailable']];
        }
        $data = json_decode($output, true);
        if (!is_array($data)) {
            return ['status' => 502, 'body' => ['error' => 'Invalid response from model service']];
        }

        /** @var array<string,mixed> $data */
        return ['status' => $status, 'body' => $data];
    }
}
