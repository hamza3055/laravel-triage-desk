<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use LogicException;

final class AiMemo
{
    public function __construct(private Repository $cache) {}

    public function remember(string $scope, string $version, string $input, Closure $generate): string
    {
        if (trim($scope) === '' || trim($version) === '') {
            throw new \InvalidArgumentException('Scope and version are required');
        }
        $store = $this->cache->getStore();
        if (!$store instanceof LockProvider) {
            throw new LogicException('Cache store must support atomic locks');
        }
        $key = 'ai:' . hash('sha256', json_encode([$scope, $version, $input], JSON_THROW_ON_ERROR));
        $hit = $this->cache->get($key);
        if (is_string($hit)) return $hit;

        // Bound the upstream call below the 45s lease. A lease is not exactly-once delivery.
        // If a waiter times out, catch LockTimeoutException and retry later in a queue.
        return $store->lock($key . ':lock', 45)->block(3, function () use ($key, $generate) {
            // Double-check after acquiring the lock: another worker may have filled it.
            return $this->cache->remember($key, 600, function () use ($generate): string {
                $value = $generate();
                if (!is_string($value) || trim($value) === '') {
                    throw new LogicException('Expected a non-empty label');
                }
                return $value;
            });
        });
    }
}