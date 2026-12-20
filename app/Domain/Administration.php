<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Administration
{
    public function __construct(private User $actor) {}

    public function settings(array $data): int
    {
        Access::require($this->actor, 'admin');
        validator($data, ['organization' => 'required|string|max:120', 'currency' => 'required|regex:/^[A-Z]{3}$/', 'precision' => 'required|integer|min:0|max:3', 'timezone' => 'required|timezone', 'receipt_width' => 'required|integer|min:58|max:100'])->validate();

        return WriteTransaction::run(function () use ($data) {
            if (DB::table('payments')->exists()
                || DB::table('orders')->whereNotNull('issued_at')->exists()
                || DB::table('stock_items')->exists()
                || DB::table('services')->exists()
                || DB::table('order_lines')->exists()
                || DB::table('cash_sessions')->exists()) {
                foreach (['currency', 'precision'] as $key) {
                    if ((string) $data[$key] !== DB::table('settings')->where('key', $key)->value('value')) {
                        throw ValidationException::withMessages(['currency' => __('Currency and precision are locked once prices, orders, or cash sessions have been recorded.')]);
                    }
                }
            }foreach (['organization', 'currency', 'precision', 'timezone', 'receipt_width'] as $key) {
                DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $data[$key]]);
            }DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => 'settings.saved', 'entity_type' => 'settings', 'posted_at' => Operations::now()]);

            return 1;
        });
    }

    public function user(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'staff');
        $admin = Access::allows($this->actor, 'admin');
        validator($data, ['name' => 'required|string|max:120', 'email' => 'required|email|max:160', 'roles' => 'required|array|min:1', 'roles.*' => 'in:admin,manager,cashier,employee,reviewer', 'password' => $id ? 'nullable|string|min:12' : 'required|string|min:12', 'active' => 'required|boolean', 'employee_code' => 'nullable|string|max:40'])->validate();

        return WriteTransaction::run(function () use ($data, $id, $admin) {
            $existing = $id ? User::findOrFail($id) : null;
            if (! $admin && array_intersect(['admin', 'manager'], array_merge($existing->roles ?? [], $data['roles']))) {
                abort(403);
            }if (DB::table('users')->where('email', $data['email'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['email' => __('Email already belongs to an account.')]);
            }if ($existing && $existing->id === $this->actor->id && (! $data['active'] || ! in_array('admin', $data['roles']))) {
                throw ValidationException::withMessages(['roles' => __('You cannot remove your own administrator access.')]);
            }$row = array_intersect_key($data, array_flip(['name', 'email', 'roles', 'active']));
            if (! empty($data['password'])) {
                $row['password'] = $data['password'];
            }$user = $existing ?? new User;
            $user->fill($row)->save();
            if (! empty($data['employee_code'])) {
                if (DB::table('employees')->where('code', $data['employee_code'])->where('user_id', '!=', $user->id)->exists()) {
                    throw ValidationException::withMessages(['employee_code' => __('Employee code already exists.')]);
                }DB::table('employees')->updateOrInsert(['user_id' => $user->id], ['code' => $data['employee_code'], 'name' => $data['name'], 'active' => $data['active']]);
            } elseif (DB::table('employees')->where('user_id', $user->id)->exists()) {
                DB::table('employees')->where('user_id', $user->id)->update(['active' => $data['active'], 'name' => $data['name']]);
            } elseif (in_array('employee', $data['roles'])) {
                throw ValidationException::withMessages(['employee_code' => __('An employee code is required for service assignment and scheduling.')]);
            }
            DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => 'user.saved', 'entity_type' => 'users', 'entity_id' => $user->id, 'posted_at' => Operations::now(), 'after_json' => json_encode(array_diff_key($row, ['password' => true]))]);

            return $user->id;
        });
    }

    public function master(string $table, array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'admin');
        abort_unless(in_array($table, ['drawers', 'payment_methods']), 404);
        $rules = ['code' => 'required|string|max:40', 'name' => 'required|string|max:120', 'active' => 'required|boolean'];
        if ($table === 'payment_methods') {
            $rules += ['kind' => 'required|in:cash,noncash', 'reference_required' => 'required|boolean'];
        }validator($data, $rules)->validate();

        return WriteTransaction::run(function () use ($table, $data, $id) {
            $row = array_intersect_key($data, $table === 'drawers' ? array_flip(['code', 'name', 'active']) : array_flip(['code', 'name', 'active', 'kind', 'reference_required']));
            if (DB::table($table)->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['code' => __('Code already exists.')]);
            }if ($id && $table === 'drawers' && ! $data['active'] && DB::table('cash_sessions')->where('drawer_id', $id)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['active' => __('Close the drawer session before deactivation.')]);
            }if ($id) {
                $existing = DB::table($table)->where('id', $id)->first();
                abort_if($existing === null, 404);
                if ($table === 'payment_methods' && $existing->kind !== $data['kind'] && (DB::table('payments')->where('method_id', $id)->exists() || DB::table('refunds')->where('method_id', $id)->exists() || DB::table('commerce_settlements')->where('method_id', $id)->exists())) {
                    throw ValidationException::withMessages(['kind' => __('Payment method kind is locked after the first posting.')]);
                }
                DB::table($table)->where('id', $id)->update($row);
            } else {
                $id = DB::table($table)->insertGetId($row);
            }DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => 'master.saved', 'entity_type' => $table, 'entity_id' => $id, 'posted_at' => Operations::now()]);

            return $id;
        });
    }
}
