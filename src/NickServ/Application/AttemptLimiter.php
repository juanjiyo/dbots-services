<?php

declare(strict_types=1);

namespace Dbots\NickServ\Application;

use Closure;

use function array_filter;
use function array_values;
use function count;
use function time;

/**
 * Stops guessing of passwords and codes: after too many failures inside the
 * window a key is blocked until the oldest failures age out. Kept in memory, so
 * a restart forgets it; that is enough against someone typing guesses.
 */
final class AttemptLimiter
{
    /** @var array<string, list<int>> */
    private array $failures = [];

    /** @param (Closure(): int)|null $clock */
    public function __construct(
        private readonly int $maxFailures = 5,
        private readonly int $windowSeconds = 300,
        private readonly ?Closure $clock = null,
    ) {
    }

    public function isBlocked(string $key): bool
    {
        return count($this->recent($key)) >= $this->maxFailures;
    }

    public function recordFailure(string $key): void
    {
        $this->failures[$key] = [...$this->recent($key), $this->now()];
    }

    public function reset(string $key): void
    {
        unset($this->failures[$key]);
    }

    /** @return list<int> */
    private function recent(string $key): array
    {
        $limit = $this->now() - $this->windowSeconds;
        $recent = array_values(array_filter($this->failures[$key] ?? [], static fn (int $at): bool => $at > $limit));

        if ([] === $recent) {
            unset($this->failures[$key]);
        }

        return $recent;
    }

    private function now(): int
    {
        return null === $this->clock ? time() : ($this->clock)();
    }
}
