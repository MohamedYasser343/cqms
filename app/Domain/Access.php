<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Access
{
    private const GRANTS = [
        'admin' => ['*'],
        'manager' => ['customers', 'catalog', 'orders', 'work', 'approve', 'cash', 'schedule', 'view_schedule', 'reports', 'audit', 'staff', 'inventory', 'purchasing', 'product_sales'],
        'cashier' => ['customers', 'orders', 'work', 'cash', 'view_schedule', 'product_sales', 'purchasing'],
        'employee' => ['work', 'view_schedule'],
        'reviewer' => ['customers', 'read', 'reports', 'audit'],
    ];

    public static function allows(User $user, string $permission): bool
    {
        if (! $user->active) {
            return false;
        }
        foreach ($user->roles ?? [] as $role) {
            $grants = self::GRANTS[$role] ?? [];
            if (in_array('*', $grants) || in_array($permission, $grants)) {
                return true;
            }
        }

        return false;
    }

    public static function require(User $user, string $permission): void
    {
        abort_unless(self::allows($user, $permission), 403, __('You do not have permission for this action.'));
    }

    public static function employee(User $user): object
    {
        $employee = DB::table('employees')->where('user_id', $user->id)->where('active', 1)->first();
        abort_unless($user->active && $employee, 403, __('An active employee account is required.'));

        return $employee;
    }

    public static function ownEmployee(User $user, int $id): void
    {
        abort_unless(self::allows($user, 'schedule') || self::employee($user)->id === $id, 403);
    }
}
