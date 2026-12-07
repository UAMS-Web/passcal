<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A user's membership in a group: the `group_user` row, with the role the user
 * holds there.
 *
 * @property string $role
 */
class GroupUser extends Pivot {}
