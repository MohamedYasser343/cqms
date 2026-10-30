<?php

use App\Domain\Administration;
use App\Domain\DeploymentReadiness;
use App\Domain\Operations;
use App\Domain\Recovery;
use App\Domain\WriteTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('cqms:install', function () {
    if (User::exists()) {
        $this->error('Accounts already exist; use Administration to manage them.');

        return 1;
    }
    $name = $this->ask('Administrator name');
    $email = $this->ask('Administrator email');
    $password = $this->secret('Administrator password (minimum 12 characters)');
    $currency = strtoupper($this->ask('Currency code (e.g. EGP)'));
    $precision = $this->ask('Currency decimal places', '2');
    validator(compact('name', 'email', 'password', 'currency', 'precision'), ['name' => 'required', 'email' => 'required|email', 'password' => 'required|min:12', 'currency' => 'required|regex:/^[A-Z]{3}$/', 'precision' => 'integer|min:0|max:3'])->validate();
    WriteTransaction::run(function () use ($name, $email, $password, $currency, $precision) {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'roles' => ['admin'], 'active' => true]);
        (new Administration($user))->settings(['organization' => 'Queen Library', 'currency' => $currency, 'precision' => $precision, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('drawers')->insert(['code' => 'MAIN', 'name' => 'Main drawer']);
        DB::table('payment_methods')->insert([['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash', 'reference_required' => 0], ['code' => 'CARD', 'name' => 'Card (manual)', 'kind' => 'noncash', 'reference_required' => 1], ['code' => 'BANK', 'name' => 'Bank transfer (manual)', 'kind' => 'noncash', 'reference_required' => 1]]);
    });
    $this->info('Setup complete. Log in at /admin/login.');
});
Artisan::command('cqms:backup {--directory=}', function () {
    try {
        $this->info(Recovery::backup($this->option('directory')));
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
});
Artisan::command('cqms:restore {snapshot} {target}', function () {
    try {
        Recovery::restore($this->argument('snapshot'), $this->argument('target'));
        $this->info('Verified isolated restore: '.$this->argument('target'));
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
});
Artisan::command('cqms:check {--json : Output machine-readable readiness checks}', function () {
    $result = DeploymentReadiness::check();
    if ($this->option('json')) {
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    } else {
        foreach ($result['checks'] as $name => $passed) {
            $this->line(($passed ? 'PASS ' : 'FAIL ').$name);
        }
        foreach ($result['manual_acceptance'] as $requirement) {
            $this->line('MANUAL '.$requirement);
        }
        $this->line('Technical checks do not certify staff, printer or production workload acceptance.');
    }

    return $result['technical_ready'] ? 0 : 1;
})->purpose('Read-only production configuration, reconciliation and recovery checks');
Schedule::command('cqms:backup')->dailyAt('02:00')->timezone('Africa/Cairo')->withoutOverlapping();
Artisan::command('cqms:test-seed', function () {
    if (! app()->environment('testing') || ! str_contains(config('database.connections.sqlite.database'), 'cqms-e2e')) {
        $this->error('This command requires testing environment and cqms-e2e database path.');

        return 1;
    }
    foreach ([['admin', ['admin']], ['manager', ['manager']], ['cashier', ['cashier']], ['cashier2', ['cashier']], ['employee', ['employee']], ['employee2', ['employee']], ['reviewer', ['reviewer']]] as [$name,$roles]) {
        $u = User::create(['name' => ucfirst($name), 'email' => $name.'@cqms.test', 'password' => 'CQMS-testing-only-2026!', 'roles' => $roles, 'active' => true]);
        if ($name !== 'reviewer') {
            DB::table('employees')->insert(['user_id' => $u->id, 'code' => strtoupper($name), 'name' => $u->name]);
        }
    }
    DB::table('drawers')->insert([['code' => 'MAIN', 'name' => 'Main drawer'], ['code' => 'SECOND', 'name' => 'Second drawer']]);
    DB::table('payment_methods')->insert([['code' => 'CASH', 'name' => 'Cash', 'kind' => 'cash', 'reference_required' => 0], ['code' => 'CARD', 'name' => 'Card (manual)', 'kind' => 'noncash', 'reference_required' => 1]]);
    $admin = User::where('email', 'admin@cqms.test')->first();
    (new Administration($admin))->settings(['organization' => 'Queen Library Test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
    $op = new Operations($admin);
    $op->service(['code' => 'A', 'name' => 'Service A', 'price' => 60000, 'policy' => 'deposit', 'active' => 1]);
    $op->service(['code' => 'B', 'name' => 'Service B', 'price' => 40000, 'policy' => 'deposit', 'active' => 1]);
    $op->customer(['name' => 'Test Customer', 'contact' => '01000000000']);
    $this->info('Isolated E2E fixtures created.');
});
