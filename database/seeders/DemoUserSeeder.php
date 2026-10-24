<?php

namespace Database\Seeders;

use App\Domain\WriteTransaction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        DemoDataSeeder::ensureDemoEnvironment();

        WriteTransaction::run(function (): void {
            foreach ([
                ['nour.hassan', 'نور حسن', 'admin', 'DEMO-NOUR'],
                ['mariam.ahmed', 'مريم أحمد', 'manager', 'DEMO-MARIAM'],
                ['salma.ali', 'سلمى علي', 'cashier', 'DEMO-SALMA'],
                ['omar.khaled', 'عمر خالد', 'cashier', 'DEMO-OMAR'],
                ['yasmine.mahmoud', 'ياسمين محمود', 'employee', 'DEMO-YASMINE'],
                ['hana.mostafa', 'هنا مصطفى', 'employee', 'DEMO-HANA'],
                ['ahmed.samir', 'أحمد سمير', 'reviewer', null],
            ] as [$email, $name, $role, $employeeCode]) {
                $user = User::firstOrCreate(['email' => $email.'@cqms.test'], [
                    'name' => $name,
                    'password' => 'CQMS-demo-2026!',
                    'roles' => [$role],
                    'active' => true,
                    'email_verified_at' => now(),
                ]);

                if ($user->wasRecentlyCreated && $employeeCode !== null) {
                    DB::table('employees')->insert([
                        'user_id' => $user->id,
                        'code' => $employeeCode,
                        'name' => $name,
                        'active' => 1,
                    ]);
                }
            }
        });
    }
}
