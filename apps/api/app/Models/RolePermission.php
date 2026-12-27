<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RolePermission extends Model
{
    protected $fillable = ['business_id', 'role', 'permission_key', 'allowed'];

    protected function casts(): array
    {
        return ['allowed' => 'boolean'];
    }
}
