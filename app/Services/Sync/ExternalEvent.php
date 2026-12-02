<?php

declare(strict_types=1);

namespace App\Services\Sync;

use Carbon\CarbonImmutable;

/** Provider-neutral representation of one external event (series or single). */
class ExternalEvent
{
    public function __construct(
        public readonly string $uid,
        public readonly string $title,
        public readonly ?string $descriptionHtml,
        public readonly ?string $location,
        public readonly ?string $url,
        public readonly bool $allDay,
        public readonly string $timezone,
        /** @var list<array{start: CarbonImmutable, end: ?CarbonImmutable, canceled: bool}> UTC occurrences */
        public readonly array $occurrences,
        public readonly ?string $onlineUrl = null,
    ) {}
}
