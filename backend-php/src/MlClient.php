<?php

declare(strict_types=1);

namespace App;

/** Gateway to the Python research-model microservice. */
interface MlClient
{
    /**
     * @return array{status:int, body:array<string,mixed>}
     */
    public function health(): array;

    /**
     * @param array<string,int|float|string> $features
     * @return array{status:int, body:array<string,mixed>}
     */
    public function predict(array $features): array;
}
