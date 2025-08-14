<?php

namespace App\Services\v8\ComponentCache;

interface ComponentCacheable
{
    public function generate(int $clientId): array;
    public function key(int $clientId): string;
    public function ttl(): int;
}
