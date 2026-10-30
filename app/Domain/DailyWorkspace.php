<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DailyWorkspace
{
    /** @return array<string, mixed> */
    public static function data(User $user): array
    {
        $settings = DB::table('settings')->pluck('value', 'key')->all();
        $employee = null;
        $work = collect();
        $materials = collect();
        $materialReturns = collect();
        if ($user->canDo('work')) {
            $employee = DB::table('employees')->where('user_id', $user->id)->where('active', 1)->first();
            $work = DB::table('order_lines as l')->join('orders as o', 'o.id', '=', 'l.order_id')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->leftJoin('employees as e', 'e.id', '=', 'l.employee_id')->where('o.lifecycle', 'issued')->whereIn('l.state', ['pending', 'in_progress'])->when(! $user->canDo('approve') && ! $user->canDo('orders'), fn ($query) => $query->where('l.employee_id', $employee?->id ?? 0))->select('l.*', 'o.reference', 'c.name as customer_name', 'e.name as employee_name')->orderBy('l.id')->paginate(12, ['*'], 'work_page')->withQueryString();
            $materials = DB::table('stock_items')->where('active', 1)->whereIn('kind', ['material', 'both'])->orderBy('name')->get();
            if ($employee || $user->canDo('approve')) {
                $materialReturns = CommerceWorkspace::returnableMaterials($user)->whereIn('m.service_line_id', $work->pluck('id'))->get()->groupBy('service_line_id');
            }
        }
        $salesLog = SalesLog::entries($user);
        $employees = $user->canDo('orders') ? DB::table('employees')->where('active', 1)->orderBy('name')->get() : collect();
        $openSession = $user->canDo('cash') ? DB::table('cash_sessions')->where('cashier_id', $user->id)->whereNull('closed_at')->first() : null;
        $money = fn (int $amount): string => __($settings['currency'] ?? '').' '.Money::decimal($amount, (int) ($settings['precision'] ?? 2));
        $localNow = now($settings['timezone'] ?? 'Africa/Cairo');
        $firstName = preg_split('/\s+/u', trim($user->name), 2)[0];
        $greeting = match (true) {
            $localNow->hour >= 5 && $localNow->hour < 12 => 'Good morning, :name',
            $localNow->hour >= 12 && $localNow->hour < 17 => 'Good afternoon, :name',
            default => 'Good evening, :name',
        };
        $welcomeMessage = match (true) {
            $user->canDo('approve') => __('Today’s orders and your team’s work are right here. Start whenever you’re ready.'),
            $user->canDo('cash') && $openSession !== null => __('Your drawer is open and ready for your next sale.'),
            $user->canDo('cash') => __('Ready for your next sale? Your shortcuts are right here.'),
            $user->canDo('work') && $work->total() > 0 => __('You have :count services waiting for you.', ['count' => $work->total()]),
            $user->canDo('work') => __('You’re all caught up, :name. No services are waiting for you.', ['name' => $firstName]),
            default => __('Your reports and sales records are ready to review.'),
        };

        $canClockIn = Attendance::canClockIn($user);

        return compact('canClockIn', 'employee', 'user', 'settings', 'work', 'salesLog', 'materials', 'materialReturns', 'employees', 'openSession', 'money', 'localNow', 'firstName', 'greeting', 'welcomeMessage');
    }
}
