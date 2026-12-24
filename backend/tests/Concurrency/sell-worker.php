<?php

/**
 * Child process for the concurrency tests. Boots the app against the test
 * database, waits until a shared start time (so all workers fire together),
 * then tries one sale. Prints "OK <sale id>" or the error code.
 *
 * usage: php sell-worker.php <user_id> <product_id> <qty> <idempotency_key> <start_unix_float>
 */

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\SaleService;

[$_, $userId, $productId, $qty, $key, $startAt] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = User::query()->findOrFail((int) $userId);
$service = $app->make(SaleService::class);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    $result = $service->create($user, [
        'idempotency_key' => $key,
        'payment_method' => 'cash',
        'items' => [['product_id' => (int) $productId, 'qty' => (int) $qty]],
    ]);
    echo 'OK '.$result['sale']->id.($result['replayed'] ? ' replayed' : '');
} catch (BusinessRuleException $e) {
    echo $e->errorCode;
} catch (Throwable $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage();
}
