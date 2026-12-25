<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Support\Maintenance;

function liveStream($test, string $query = ''): string
{
    $r = $test->get('/api/v1/notifications/stream?once=1'.$query);
    $r->assertOk();

    return $r->streamedContent();
}

/** The JSON of every event of one kind in a stream body. */
function liveEvents(string $body, string $event): array
{
    preg_match_all('/event: '.preg_quote($event, '/').'\ndata: (.*)\n/', $body, $m);

    return array_map(fn ($j) => json_decode($j, true), $m[1]);
}

it('tells the phone straight away when maintenance starts and keeps the stream open during it', function () {
    $me = actingAsRole(Role::Seller);
    expect(liveEvents(liveStream($this), 'maintenance'))->toBe([null]);

    Setting::put(Maintenance::KEY, ['on' => true, 'everyone' => true, 'message' => 'Counting stock, back at 2'], null);
    $this->getJson('/api/v1/products')->assertStatus(503);
    $on = liveEvents(liveStream($this), 'maintenance');
    expect($on[0]['message'])->toBe('Counting stock, back at 2');

    Setting::put(Maintenance::KEY, ['on' => false], null);
    expect(liveEvents(liveStream($this), 'maintenance'))->toBe([null]);
});

it('sends every shop activity live, but never sign-ins or addresses', function () {
    $me = actingAsRole(Role::Seller);
    $start = (int) ActivityLog::query()->max('id');
    $log = app(ActivityLogger::class);
    $log->log('sale.created', new: ['total' => 10]);
    $log->log('auth.login_failed', new: ['reason' => 'unknown account']);
    $log->log('goods.received');

    $body = liveStream($this, "&activity={$start}");
    $actions = array_column(liveEvents($body, 'activity'), 'action');
    expect($actions)->toBe(['sale.created', 'goods.received'])
        ->and($body)->not->toContain('auth.login_failed')->not->toContain('127.0.0.1')->not->toContain('"total"');
});

it('says when the account changed so the phone reloads who it is', function () {
    $me = actingAsRole(Role::Seller);
    $v = liveEvents(liveStream($this), 'account')[0]['v'];
    expect(liveEvents(liveStream($this, "&account={$v}"), 'account'))->toBe([]);

    $me->forceFill(['hidden_tabs' => ['history']])->save();
    $next = liveEvents(liveStream($this, "&account={$v}"), 'account');
    expect($next)->toHaveCount(1)->and($next[0]['v'])->not->toBe($v)->and($next[0]['active'])->toBeTrue();
});
