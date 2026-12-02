<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property string|null $description
 */
class Role extends SpatieRole
{
    /** Always kept with every permission so nobody can lock everyone out. */
    public const SUPER_ADMIN = 'Platform admin';

    public function isProtected(): bool
    {
        return $this->name === self::SUPER_ADMIN;
    }
}
