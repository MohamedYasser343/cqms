<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Workspace
{
    public static function data(User $u, string $section): array
    {
        $permission = ['catalog' => 'catalog', 'orders' => 'orders', 'work' => 'work', 'cash' => 'cash', 'schedule' => 'attendance', 'attendance' => 'attendance', 'review' => 'approve', 'reports' => 'reports', 'administration' => 'admin', 'audit' => 'audit'][$section] ?? null;
        if ($permission && ! ($section === 'orders' && Access::allows($u, 'read'))) {
            Access::require($u, $permission);
        }
        $manager = Access::allows($u, 'approve');
        $employee = DB::table('employees')->where('user_id', $u->id)->first();
        $data = ['section' => $section, 'user' => $u, 'manager' => $manager, 'employee' => $employee, 'settings' => DB::table('settings')->pluck('value', 'key')->all()];
        $data['services'] = DB::table('services')->orderBy('name')->get();
        $data['employees'] = ($manager || Access::allows($u, 'orders')) ? DB::table('employees')->where('active', 1)->get() : collect();
        $data['methods'] = Access::allows($u, 'orders') ? DB::table('payment_methods')->where('active', 1)->get() : collect();
        if (in_array($section, ['dashboard', 'orders', 'reports'])) {
            if (Access::allows($u, 'orders') || Access::allows($u, 'reports') || Access::allows($u, 'read')) {
                $cutoff = $section === 'reports' ? Reporting::filters()['end'] : null;
                $data['orders'] = DB::table('orders as o')->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->select('o.*', 'c.name as customer_name')->when($cutoff, fn ($q) => $q->whereNotNull('o.issued_at')->where('o.issued_at', '<=', $cutoff))->when($section === 'orders' && request('search'), fn ($q) => $q->where(fn ($search) => $search->where('o.reference', 'like', '%'.request('search').'%')->orWhere('c.name', 'like', '%'.request('search').'%')->orWhere('c.contact', 'like', '%'.request('search').'%')))->orderByDesc('o.id')->paginate(20, ['*'], 'orders_page')->withQueryString();
                $data['global_balances'] = Reporting::balances();
                $data['totals'] = [];
                foreach ($data['orders'] as $o) {
                    $data['totals'][$o->id] = Ledger::order($o->id, $cutoff);
                }
                $data['customers'] = DB::table('customers')->where('active', 1)->orderBy('name')->get();
            } else {
                $data['orders'] = collect();
                $data['totals'] = [];
            }
        }
        if ($section === 'orders' && request('order')) {
            $o = DB::table('orders')->find((int) request('order'));
            abort_unless($o, 404);
            $data['order'] = $o;
            $data['order_customer'] = $o->customer_id ? DB::table('customers')->find($o->customer_id) : null;
            $data['ledger'] = Ledger::order($o->id);
            $data['payments'] = DB::table('payments as p')->join('payment_methods as m', 'm.id', '=', 'p.method_id')->select('p.*', 'm.name as method_name')->where('p.order_id', $o->id)->get();
            $data['allocations'] = DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->join('order_lines as l', 'l.id', '=', 'a.line_id')->where('p.order_id', $o->id)->select('a.*', 'p.reference', 'l.name')->get();
            $data['requests'] = DB::table('refund_requests')->where('order_id', $o->id)->get();
        }
        if ($section === 'work') {
            $data['work'] = DB::table('order_lines as l')->join('orders as o', 'o.id', '=', 'l.order_id')->where('o.lifecycle', 'issued')->whereIn('l.state', ['pending', 'in_progress'])->when(! $manager, fn ($q) => $q->where('l.employee_id', Access::employee($u)->id))->select('l.*', 'o.reference', 'o.policy')->paginate(25);
        }
        if (in_array($section, ['dashboard', 'cash'])) {
            $data['sessions'] = Access::allows($u, 'cash') ? DB::table('cash_sessions as s')->join('users as u', 'u.id', '=', 's.cashier_id')->join('drawers as d', 'd.id', '=', 's.drawer_id')->when(! $manager, fn ($q) => $q->where('cashier_id', $u->id))->select('s.*', 'u.name as cashier_name', 'd.name as drawer_name')->orderByDesc('s.id')->limit(30)->get() : collect();
            $data['drawers'] = DB::table('drawers')->where('active', 1)->get();
            $data['open_session'] = DB::table('cash_sessions')->where('cashier_id', $u->id)->whereNull('closed_at')->first();
        }
        if (in_array($section, ['dashboard', 'attendance', 'schedule', 'review'])) {
            $data['attendance'] = DB::table('attendance_intervals as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->when(! $manager, fn ($q) => $q->where('e.user_id', $u->id))->select('a.*', 'e.name as employee_name')->orderByDesc('a.id')->limit(30)->get();
            $data['my_open'] = $employee ? DB::table('attendance_intervals')->where('employee_id', $employee->id)->whereNull('effective_out')->first() : null;
            $week = request('week', now(LocalTime::zone())->startOfWeek()->format('Y-m-d'));
            validator(['week' => $week], ['week' => 'date_format:Y-m-d'])->validate();
            $start = LocalTime::dayStartUtc($week);
            $end = LocalTime::dayStartUtc(date('Y-m-d', strtotime($week.' +7 days')));
            $data['week'] = $week;
            $data['schedules'] = DB::table('schedule_entries as s')->join('employees as e', 'e.id', '=', 's.employee_id')->where('s.starts_at', '<', $end)->where('s.ends_at', '>', $start)->when(! $manager, fn ($q) => $q->where('e.user_id', $u->id)->where('s.status', 'published'))->select('s.*', 'e.name as employee_name')->orderBy('s.starts_at')->get();
            $data['templates'] = $manager ? DB::table('shift_templates')->get() : collect();
            $data['corrections'] = DB::table('attendance_corrections as c')->join('attendance_intervals as a', 'a.id', '=', 'c.interval_id')->join('employees as e', 'e.id', '=', 'a.employee_id')->when(! $manager, fn ($q) => $q->where('e.user_id', $u->id))->select('c.*', 'e.name as employee_name')->orderByDesc('c.id')->limit(30)->get();
        }
        if ($section === 'administration') {
            $data['users'] = User::orderBy('name')->get();
            $data['drawers'] = DB::table('drawers')->get();
            $data['methods'] = DB::table('payment_methods')->get();
            $data['backups'] = DB::table('backup_runs')->orderByDesc('id')->limit(10)->get();
        }
        if ($section === 'audit') {
            $data['events'] = DB::table('audit_events as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->select('a.*', 'u.name as actor_name')->when(request('search'), fn ($q) => $q->where('a.action', 'like', '%'.request('search').'%'))->orderByDesc('a.id')->paginate(30);
        }

        return $data;
    }
}
