<?php

declare(strict_types=1);

namespace App\Services\Accessibility;

class CheckResult
{
    /** @var list<array{check: string, criterion: string, message: string}> */
    public array $failures = [];

    public function fail(string $check, string $criterion, string $message): void
    {
        $this->failures[] = ['check' => $check, 'criterion' => $criterion, 'message' => $message];
    }

    public function passed(): bool
    {
        return $this->failures === [];
    }

    /** @return array{checked_at: string, passed: bool, failures: list<array{check: string, criterion: string, message: string}>} */
    public function toReport(): array
    {
        return [
            'checked_at' => now()->toIso8601String(),
            'passed' => $this->passed(),
            'failures' => $this->failures,
        ];
    }
}
