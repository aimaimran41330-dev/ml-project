<?php

declare(strict_types=1);

namespace Tests;

use App\MlClient;

/** Stand-in for the Flask service so PHP logic can be tested without Python. */
final class FakeMlClient implements MlClient
{
    public int $status = 200;
    /** @var list<array<string,int|float|string>> */
    public array $received = [];

    public function health(): array
    {
        return $this->status === 200
            ? ['status' => 200, 'body' => ['status' => 'ok', 'features' => 15]]
            : ['status' => 502, 'body' => ['error' => 'down']];
    }

    public function predict(array $features): array
    {
        $this->received[] = $features;
        if ($this->status !== 200) {
            return ['status' => $this->status, 'body' => ['error' => 'fake failure']];
        }

        return ['status' => 200, 'body' => [
            'prediction' => 1,
            'task' => 'classification',
            'probabilities' => [0.25, 0.75],
            'explanations' => [['feature' => 'delivery_days', 'label' => 'Delivery days', 'contribution' => 0.04, 'direction' => 'happy']],
        ]];
    }
}
