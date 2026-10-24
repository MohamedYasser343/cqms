<?php

namespace Database\Seeders;

use App\Domain\WriteTransaction;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    public static function ensureDemoEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo data is only available in local and testing environments.');
        }
    }

    public function run(): void
    {
        self::ensureDemoEnvironment();

        WriteTransaction::run(function (): void {
            $this->call([DemoUserSeeder::class, DemoCatalogSeeder::class]);
        });
    }
}
