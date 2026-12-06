<?php

/**
 * What an accessibility check collects: App\Services\Accessibility\CheckResult.
 */

declare(strict_types=1);

use App\Services\Accessibility\CheckResult;

it('passes until a check fails', function (): void {
    $result = new CheckResult;

    expect($result->passed())->toBeTrue()
        ->and($result->failures)->toBe([]);

    $result->fail('alt', '1.1.1', 'Image has no alt text');

    expect($result->passed())->toBeFalse();
});

it('keeps every failure in the order it was reported', function (): void {
    $result = new CheckResult;
    $result->fail('alt', '1.1.1', 'Image has no alt text');
    $result->fail('link', '2.4.4', 'Link text is vague');

    expect($result->failures)->toBe([
        ['check' => 'alt', 'criterion' => '1.1.1', 'message' => 'Image has no alt text'],
        ['check' => 'link', 'criterion' => '2.4.4', 'message' => 'Link text is vague'],
    ]);
});

it('reports when it was checked, whether it passed and what failed', function (): void {
    $this->travelTo('2027-03-10 12:00:00');
    $result = new CheckResult;

    expect($result->toReport())->toBe(['checked_at' => '2027-03-10T12:00:00+00:00', 'passed' => true, 'failures' => []]);

    $result->fail('alt', '1.1.1', 'Image has no alt text');

    expect($result->toReport())->toBe([
        'checked_at' => '2027-03-10T12:00:00+00:00',
        'passed' => false,
        'failures' => [['check' => 'alt', 'criterion' => '1.1.1', 'message' => 'Image has no alt text']],
    ]);
});
