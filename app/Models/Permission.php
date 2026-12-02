<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property string|null $module
 * @property string|null $description
 */
class Permission extends SpatiePermission
{
    public function action(): string
    {
        return Str::after($this->name, '.');
    }

    /**
     * @return Collection<int, string>
     */
    public static function modules(): Collection
    {
        return static::query()->whereNotNull('module')->distinct()->orderBy('module')->pluck('module');
    }
}
