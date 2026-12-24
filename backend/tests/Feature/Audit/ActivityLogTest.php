<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('links every entry to the previous one by hash', function () {
    $user = User::factory()->seller()->create();
    $logger = app(ActivityLogger::class);

    $a = $logger->log('test.first', $user, new: ['price' => '10.00'], actor: $user);
    $b = $logger->log('test.second', $user, old: ['price' => '10.00'], new: ['price' => '12.50'], actor: $user);

    expect($b->prev_hash)->toBe($a->hash)
        ->and($a->prev_hash)->toBe(str_repeat('0', 64))
        ->and($logger->verifyChain())->toBeNull();
});

it('detects a forged entry written straight into the table', function () {
    $user = User::factory()->seller()->create();
    $logger = app(ActivityLogger::class);
    $first = $logger->log('test.first', $user, actor: $user);

    // Someone with SQL access inserts an entry without going through the logger.
    $forgedId = DB::table('activity_logs')->insertGetId([
        'user_id' => $user->id, 'action' => 'product.price_changed',
        'new_values' => json_encode(['price' => '1.00']),
        'prev_hash' => $first->hash, 'hash' => hash('sha256', 'made up'),
        'created_at' => now(),
    ]);

    expect($logger->verifyChain())->toBe($forgedId);
});

it('refuses updates and deletes at the database level', function () {
    $user = User::factory()->seller()->create();
    $log = app(ActivityLogger::class)->log('test.entry', $user, actor: $user);

    expect(fn () => DB::table('activity_logs')->where('id', $log->id)->update(['action' => 'x']))
        ->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::table('activity_logs')->where('id', $log->id)->delete())
        ->toThrow(QueryException::class, 'append-only');
});

it('refuses updates and deletes through the model', function () {
    $user = User::factory()->seller()->create();
    $log = app(ActivityLogger::class)->log('test.entry', $user, actor: $user);

    expect(fn () => $log->forceFill(['action' => 'x'])->save())->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);
    expect(ActivityLog::query()->count())->toBe(1);
});
