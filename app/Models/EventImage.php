<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * An image attached to an event: the `event_image` row, with the image's place
 * in the event's order.
 *
 * @property int $position
 */
class EventImage extends Pivot {}
