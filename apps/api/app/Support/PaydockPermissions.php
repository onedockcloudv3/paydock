<?php

namespace App\Support;

use App\Models\RolePermission;
use App\Models\User;

class PaydockPermissions
{
    public const DEFINITIONS = [
        'pos.access' => 'Access point of sale',
        'pos.refund' => 'Process refunds',
        'products.view' => 'View products',
        'products.manage' => 'Create and edit products',
        'inventory.view' => 'View inventory',
        'inventory.manage' => 'Adjust and transfer stock',
        'customers.view' => 'View customers',
        'customers.manage' => 'Create and edit customers',
        'reports.view' => 'View business reports',
        'staff.view' => 'View team members',
        'staff.invite' => 'Invite team members',
        'staff.manage' => 'Change staff roles and access',
        'branches.manage' => 'Manage branches',
        'settings.manage' => 'Manage business settings',
        'permissions.manage' => 'Manage role permissions',
    ];

    private const DEFAULTS = [
        'admin' => ['pos.access','pos.refund','products.view','products.manage','inventory.view','inventory.manage','customers.view','customers.manage','reports.view','staff.view','staff.invite','staff.manage','branches.manage','settings.manage'],
        'manager' => ['pos.access','pos.refund','products.view','products.manage','inventory.view','inventory.manage','customers.view','customers.manage','reports.view','staff.view'],
        'cashier' => ['pos.access','customers.view','customers.manage'],
        'staff' => ['pos.access','products.view','inventory.view','customers.view'],
    ];

    public function allows(User $user, string $permission): bool
    {
        if ($user->role === 'owner') {
            return true;
        }

        $override = RolePermission::query()
            ->where('business_id', $user->business_id)
            ->where('role', $user->role)
            ->where('permission_key', $permission)
            ->value('allowed');

        if ($override !== null) {
            return (bool) $override;
        }

        return in_array($permission, self::DEFAULTS[$user->role] ?? [], true);
    }

    public function matrix(int $businessId): array
    {
        $overrides = RolePermission::query()->where('business_id', $businessId)->get()
            ->keyBy(fn (RolePermission $item) => $item->role.'.'.$item->permission_key);

        $matrix = [];
        foreach (['admin', 'manager', 'cashier', 'staff'] as $role) {
            foreach (self::DEFINITIONS as $key => $label) {
                $item = $overrides->get($role.'.'.$key);
                $matrix[$role][$key] = [
                    'label' => $label,
                    'allowed' => $item ? (bool) $item->allowed : in_array($key, self::DEFAULTS[$role], true),
                    'custom' => (bool) $item,
                ];
            }
        }

        return $matrix;
    }
}
