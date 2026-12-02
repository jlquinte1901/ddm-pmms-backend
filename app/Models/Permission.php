<?php

namespace App\Models;

use App\Enums\PermissionName;
use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * The application's permissions are Spatie permissions. The module is derived
 * from the PermissionName enum because the Spatie schema stores only the name.
 */
class Permission extends SpatiePermission
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;

    protected static function newFactory(): PermissionFactory
    {
        return PermissionFactory::new();
    }

    public function getModuleAttribute(): string
    {
        $known = PermissionName::tryFrom($this->name);

        if ($known !== null) {
            return $known->module();
        }

        return str_contains($this->name, '.')
            ? explode('.', $this->name)[0]
            : 'shared';
    }
}
