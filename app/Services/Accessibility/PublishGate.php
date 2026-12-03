<?php

declare(strict_types=1);

namespace App\Services\Accessibility;

use App\Models\Event;

/**
 * The hard block (decision D4): an event cannot reach `published` unless the
 * Layer-2 content checks pass. No override path exists by design — a quiet
 * override becomes the default path. Imported legacy events keep their
 * `legacy` status until first edited, at which point they're held to the gate
 * like everything else.
 */
class PublishGate
{
    public function __construct(private readonly ContentChecker $checker) {}

    /**
     * Run the gate and persist the verdict. Returns the result; callers must
     * not publish when passed() is false.
     */
    public function evaluate(Event $event): CheckResult
    {
        $result = $this->checker->check($event);

        $event->forceFill([
            'a11y_status' => $result->passed() ? 'passed' : 'failed',
            'a11y_report' => $result->toReport(),
        ])->save();

        return $result;
    }

    /** Attempt to publish: gate first, status change only on pass. */
    public function publish(Event $event): CheckResult
    {
        $result = $this->evaluate($event);

        if ($result->passed()) {
            $event->forceFill(['status' => 'published'])->save();
        } elseif ($event->status === 'published') {
            // Editing a published event into a failing state pulls it back to pending.
            $event->forceFill(['status' => 'pending'])->save();
        }

        return $result;
    }
}
