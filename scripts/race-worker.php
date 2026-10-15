<?php

use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Domain\Staffing;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || ! str_contains(config('database.connections.sqlite.database'), 'cqms-e2e')) {
    exit(2);
}
$payload = json_decode($argv[1], true);
while (microtime(true) < $payload['at']) {
    usleep(1000);
}
try {
    $user = User::findOrFail($payload['user']);
    $op = new Operations($user);
    $staff = new Staffing($user);
    $result = match ($payload['action']) {
        'product-sale' => (new ProductSales($user))->create($payload['data']),
        'purchase-receive' => (new Purchasing($user))->receive($payload['id'], $payload['data']),
        'payment' => $op->payment($payload['id'], $payload['data']),'close' => $op->closeSession($payload['id'], $payload['data']),'open' => $op->openSession($payload['data']),'clock' => $staff->clock('in', $payload['data']),'approve' => $op->reviewRefund($payload['id'], 'approve', $payload['data'])
    };
    echo json_encode(['ok' => true, 'id' => $result]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
