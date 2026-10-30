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
            foreach (['organization' => 'Queen Library', 'currency' => 'EGP', 'precision' => '2', 'timezone' => 'Africa/Cairo', 'receipt_width' => '80'] as $key => $value) {
                DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
            }
            DB::table('drawers')->insertOrIgnore(['code' => 'MAIN', 'name' => 'الخزنة الرئيسية', 'active' => 1]);
            foreach ([['CASH', 'نقدي', 'cash', 0], ['CARD', 'بطاقة بنكية', 'noncash', 1], ['BANK', 'تحويل بنكي', 'noncash', 1]] as [$code, $name, $kind, $referenceRequired]) {
                DB::table('payment_methods')->insertOrIgnore(['code' => $code, 'name' => $name, 'kind' => $kind, 'reference_required' => $referenceRequired, 'active' => 1]);
            }

            $precision = (int) DB::table('settings')->where('key', 'precision')->value('value');
            $operations = new Operations($actor);
            $inventory = new Inventory($actor);
            $this->retireLegacyCatalog($operations, $inventory, $precision);
            foreach ([
                ['DEMO-PRINT-BW', 'طباعة أبيض وأسود — صفحة A4', 'الطباعة والتصوير', '2', 1],
                ['DEMO-PRINT-COLOR', 'طباعة ألوان — صفحة A4', 'الطباعة والتصوير', '10', 2],
                ['DEMO-COPY', 'تصوير مستند — صفحة A4', 'الطباعة والتصوير', '1.50', 1],
                ['DEMO-CV', 'كتابة وتنسيق سيرة ذاتية', 'الكتابة والتنسيق', '100', 45],
                ['DEMO-TYPING', 'كتابة وتنسيق — صفحة A4', 'الكتابة والتنسيق', '20', 10],
                ['DEMO-LAMINATION', 'تغليف حراري — ورقة A4', 'التغليف والتجليد', '15', 5],
                ['DEMO-BINDING', 'تجليد سلك بلاستيك — ملف', 'التغليف والتجليد', '25', 10],
            ] as [$code, $name, $category, $price, $duration]) {
                if (! DB::table('services')->where('code', $code)->exists()) {
                    $operations->service(['code' => $code, 'name' => $name, 'category' => $category, 'price' => $this->sampleAmount($price, $precision), 'duration' => $duration, 'policy' => 'after', 'active' => 1]);
                }
            }

            foreach (['دينا إبراهيم', 'آية محمد', 'فاطمة عادل', 'ريم يوسف', 'ندى شريف', 'ملك هشام'] as $index => $name) {
                $contact = 'customer'.($index + 1).'@demo.cqms.test';
                if (! DB::table('customers')->where('contact', $contact)->exists()) {
                    $operations->customer(['name' => $name, 'contact' => $contact, 'notes' => 'بيانات تجريبية']);
                }
            }

            $purchasing = new Purchasing($actor);
            foreach (['النور لتوريدات الورق', 'المصرية للأدوات المكتبية', 'الأمانة لأحبار ومستلزمات الطباعة'] as $index => $name) {
                $contact = 'supplier'.($index + 1).'@demo.cqms.test';
                if (! DB::table('suppliers')->where('contact', $contact)->exists()) {
                    $purchasing->supplier(['name' => $name, 'contact' => $contact, 'request_key' => (string) Str::uuid()]);
                }
            }

            foreach ([
                ['DEMO-PEN', 'قلم جاف أزرق', 'retail', 'قطعة', '7', '4', '100'],
                ['DEMO-PENCIL', 'قلم رصاص HB', 'retail', 'قطعة', '5', '3', '100'],
                ['DEMO-NOTEBOOK', 'كشكول 60 ورقة', 'retail', 'قطعة', '25', '17', '50'],
                ['DEMO-ERASER', 'أستيكة', 'retail', 'قطعة', '5', '2', '50'],
                ['DEMO-RULER', 'مسطرة 30 سم', 'retail', 'قطعة', '10', '6', '30'],
                ['DEMO-FOLDER', 'دوسيه بلاستيك', 'retail', 'قطعة', '12', '7', '40'],
                ['DEMO-PAPER-A4', 'ورق A4 أبيض 80 جرام', 'both', 'ورقة', '0.50', '0.25', '5000'],
                ['DEMO-TONER', 'تونر أسود للطباعة', 'material', 'جرام', '0', '1.50', '1000'],
                ['DEMO-SPIRAL', 'سلك تجليد بلاستيك', 'both', 'قطعة', '10', '4', '100'],
                ['DEMO-LAMINATION-POUCH', 'كيس تغليف حراري A4', 'both', 'قطعة', '7', '3', '100'],
            ] as [$code, $name, $kind, $unit, $price, $cost, $quantity]) {
                if (! DB::table('stock_items')->where('code', $code)->exists()) {
                    $item = $inventory->item(['code' => $code, 'name' => $name, 'kind' => $kind, 'unit' => $unit, 'price' => $this->sampleAmount($price, $precision), 'active' => 1, 'request_key' => (string) Str::uuid()]);
                    $inventory->adjust($item, ['direction' => 'in', 'quantity' => $quantity, 'unit_cost' => $this->sampleAmount($cost, $precision), 'reason' => 'رصيد افتتاحي تجريبي لا يمثل مشتريات فعلية', 'request_key' => (string) Str::uuid()]);
                }
            }

        });
    }

    private function sampleAmount(string $price, int $precision): int
    {
        $minor = Money::parse($price, 2);
        if ($precision >= 2) {
            return $minor * (10 ** ($precision - 2));
        }

        $scale = 10 ** (2 - $precision);

        return $minor === 0 ? 0 : max(1, intdiv($minor + intdiv($scale, 2), $scale));
    }

    private function retireLegacyCatalog(Operations $operations, Inventory $inventory, int $precision): void
    {
        foreach ([
            ['DEMO-HAIR-CUT', 'قص وتصفيف الشعر', 'الشعر', '150', 45],
            ['DEMO-HAIR-COLOR', 'صبغة الشعر', 'الشعر', '600', 120],
            ['DEMO-HAIR-CARE', 'حمام كريم للشعر', 'الشعر', '250', 60],
            ['DEMO-FACIAL', 'تنظيف البشرة', 'البشرة', '350', 60],
            ['DEMO-MANICURE', 'مانيكير', 'الأظافر', '120', 30],
            ['DEMO-PEDICURE', 'باديكير', 'الأظافر', '180', 45],
        ] as [$code, $name, $category, $price, $duration]) {
            $original = ['code' => $code, 'name' => $name, 'category' => $category, 'price' => Money::parse($price, $precision), 'duration' => $duration, 'policy' => 'after', 'deposit_kind' => 'fixed', 'deposit_value' => 0, 'active' => 1];
            $id = DB::table('services')->where($original)->value('id');
            if ($id !== null) {
                $operations->service(array_replace($original, ['active' => 0]), (int) $id);
            }
        }

        foreach ([
            ['DEMO-SHAMPOO', 'شامبو للعناية بالشعر', 'retail', 'عبوة', '180'],
            ['DEMO-CONDITIONER', 'بلسم للشعر', 'retail', 'عبوة', '160'],
            ['DEMO-SERUM', 'سيروم للشعر', 'retail', 'عبوة', '250'],
            ['DEMO-HAIR-MASK', 'كريم حمام الشعر', 'both', 'عبوة', '200'],
            ['DEMO-COLOR', 'صبغة للاستخدام في الخدمات', 'material', 'عبوة', '0'],
            ['DEMO-CLEANSER', 'منظف بشرة للاستخدام في الخدمات', 'material', 'لتر', '0'],
        ] as [$code, $name, $kind, $unit, $price]) {
            $original = ['code' => $code, 'name' => $name, 'kind' => $kind, 'unit' => $unit, 'price' => Money::parse($price, $precision), 'active' => 1];
            $id = DB::table('stock_items')->where($original)->value('id');
            if ($id !== null) {
                $inventory->item(array_replace($original, ['active' => 0, 'request_key' => (string) Str::uuid()]), (int) $id);
            }
        }
    }
}
