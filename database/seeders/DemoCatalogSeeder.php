<?php

namespace Database\Seeders;

use App\Domain\Inventory;
use App\Domain\Money;
use App\Domain\Operations;
use App\Domain\Purchasing;
use App\Domain\WriteTransaction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DemoDataSeeder::ensureDemoEnvironment();
        $actor = User::where('active', true)->get()->first(fn (User $user): bool => $user->canDo('admin'));
        if ($actor === null) {
            throw new RuntimeException('Create an active administrator before seeding the demo catalog.');
        }

        WriteTransaction::run(function () use ($actor): void {
            foreach (['organization' => 'Cyber Queen', 'currency' => 'EGP', 'precision' => '2', 'timezone' => 'Africa/Cairo', 'receipt_width' => '80'] as $key => $value) {
                DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
            }
            DB::table('drawers')->insertOrIgnore(['code' => 'MAIN', 'name' => 'الخزنة الرئيسية', 'active' => 1]);
            foreach ([['CASH', 'نقدي', 'cash', 0], ['CARD', 'بطاقة بنكية', 'noncash', 1], ['BANK', 'تحويل بنكي', 'noncash', 1]] as [$code, $name, $kind, $referenceRequired]) {
                DB::table('payment_methods')->insertOrIgnore(['code' => $code, 'name' => $name, 'kind' => $kind, 'reference_required' => $referenceRequired, 'active' => 1]);
            }

            $precision = (int) DB::table('settings')->where('key', 'precision')->value('value');
            $operations = new Operations($actor);
            foreach ([
                ['DEMO-HAIR-CUT', 'قص وتصفيف الشعر', 'الشعر', '150', 45],
                ['DEMO-HAIR-COLOR', 'صبغة الشعر', 'الشعر', '600', 120],
                ['DEMO-HAIR-CARE', 'حمام كريم للشعر', 'الشعر', '250', 60],
                ['DEMO-FACIAL', 'تنظيف البشرة', 'البشرة', '350', 60],
                ['DEMO-MANICURE', 'مانيكير', 'الأظافر', '120', 30],
                ['DEMO-PEDICURE', 'باديكير', 'الأظافر', '180', 45],
            ] as [$code, $name, $category, $price, $duration]) {
                if (! DB::table('services')->where('code', $code)->exists()) {
                    $operations->service(['code' => $code, 'name' => $name, 'category' => $category, 'price' => Money::parse($price, $precision), 'duration' => $duration, 'policy' => 'after', 'active' => 1]);
                }
            }

            foreach (['دينا إبراهيم', 'آية محمد', 'فاطمة عادل', 'ريم يوسف', 'ندى شريف', 'ملك هشام'] as $index => $name) {
                $contact = 'customer'.($index + 1).'@demo.cqms.test';
                if (! DB::table('customers')->where('contact', $contact)->exists()) {
                    $operations->customer(['name' => $name, 'contact' => $contact, 'notes' => 'بيانات تجريبية']);
                }
            }

            $purchasing = new Purchasing($actor);
            foreach (['خالد عبد الرحمن', 'سارة فؤاد', 'مصطفى جمال'] as $index => $name) {
                $contact = 'supplier'.($index + 1).'@demo.cqms.test';
                if (! DB::table('suppliers')->where('contact', $contact)->exists()) {
                    $purchasing->supplier(['name' => $name, 'contact' => $contact, 'request_key' => (string) Str::uuid()]);
                }
            }

            $inventory = new Inventory($actor);
            foreach ([
                ['DEMO-SHAMPOO', 'شامبو للعناية بالشعر', 'retail', 'عبوة', '180', '90', '20'],
                ['DEMO-CONDITIONER', 'بلسم للشعر', 'retail', 'عبوة', '160', '80', '15'],
                ['DEMO-SERUM', 'سيروم للشعر', 'retail', 'عبوة', '250', '130', '12'],
                ['DEMO-HAIR-MASK', 'كريم حمام الشعر', 'both', 'عبوة', '200', '100', '10'],
                ['DEMO-COLOR', 'صبغة للاستخدام في الخدمات', 'material', 'عبوة', '0', '75', '25'],
                ['DEMO-CLEANSER', 'منظف بشرة للاستخدام في الخدمات', 'material', 'لتر', '0', '120', '5'],
            ] as [$code, $name, $kind, $unit, $price, $cost, $quantity]) {
                if (! DB::table('stock_items')->where('code', $code)->exists()) {
                    $item = $inventory->item(['code' => $code, 'name' => $name, 'kind' => $kind, 'unit' => $unit, 'price' => Money::parse($price, $precision), 'active' => 1, 'request_key' => (string) Str::uuid()]);
                    $inventory->adjust($item, ['direction' => 'in', 'quantity' => $quantity, 'unit_cost' => Money::parse($cost, $precision), 'reason' => 'رصيد افتتاحي تجريبي لا يمثل مشتريات فعلية', 'request_key' => (string) Str::uuid()]);
                }
            }

        });
    }
}
