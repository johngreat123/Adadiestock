<?php

use App\Enums\Role;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function phoneInfo(string $uid, array $extra = []): array
{
    return array_merge(['uid' => $uid, 'type' => 'phone', 'os' => 'Android', 'os_version' => '14', 'brand' => 'Samsung', 'model' => 'SM-A145F',
        'browser' => 'Chrome', 'installed' => true, 'screen' => '393x873', 'app_version' => '1.1.0'], $extra);
}

it('gives each device an id and code, and keeps it on later visits', function () {
    $ama = actingAsRole(Role::Seller);
    $uid = (string) Str::uuid();
    $r = $this->postJson('/api/v1/devices/register', phoneInfo($uid))->assertOk();
    $code = $r->json('data.code');
    expect($code)->toMatch('/^D-\d{4}$/')->and($r->json('data.label'))->toBe('Samsung SM-A145F · Android 14 · Chrome')
        ->and($r->json('data.user_code'))->toBe(sprintf('U-%04d', $ama->id));

    // Same phone again (app reopened, now in the browser): same device, details updated.
    $this->postJson('/api/v1/devices/register', phoneInfo($uid, ['installed' => false]))->assertOk()->assertJsonPath('data.code', $code)->assertJsonPath('data.installed', false);
    expect(Device::count())->toBe(1);

    $this->postJson('/api/v1/devices/register', phoneInfo('not-a-uuid'))->assertStatus(422);
});

it('lets the developer list devices and message one person or one device', function () {
    $ama = actingAsRole(Role::Seller);
    $phone = (string) Str::uuid();
    $tablet = (string) Str::uuid();
    $this->postJson('/api/v1/devices/register', phoneInfo($phone))->assertOk();
    $this->postJson('/api/v1/devices/register', phoneInfo($tablet, ['type' => 'tablet', 'brand' => 'Apple', 'model' => 'iPad', 'os' => 'iPadOS']))->assertOk();
    $tabletId = Device::where('uid', $tablet)->value('id');

    $dev = actingAsRole(Role::Developer);
    $this->getJson('/api/v1/system/devices')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.installed', 2)
        ->assertJsonFragment(['label' => 'Apple iPad · iPadOS 14 · Chrome', 'type' => 'tablet']);
    $this->postJson('/api/v1/system/messages', ['user_id' => $ama->id, 'title' => 'Hello Ama', 'body' => 'Please count the soap today.'])
        ->assertOk()->assertJsonPath('data.to', "{$ama->name} (all devices)");
    $this->postJson('/api/v1/system/messages', ['user_id' => $ama->id, 'device_id' => $tabletId, 'title' => 'Tablet only'])
        ->assertOk();
    // A device of someone else is refused.
    $this->postJson('/api/v1/system/messages', ['user_id' => $dev->id, 'device_id' => $tabletId, 'title' => 'x y'])->assertStatus(422);

    // The phone sees the message to everyone, not the tablet's; the tablet sees both.
    Sanctum::actingAs(User::find($ama->id));
    $onPhone = collect($this->withHeaders(['X-Device-Id' => $phone])->getJson('/api/v1/notifications')->json('data'))->where('type', 'dev.message')->pluck('title');
    $onTablet = collect($this->withHeaders(['X-Device-Id' => $tablet])->getJson('/api/v1/notifications')->json('data'))->where('type', 'dev.message')->pluck('title');
    expect($onPhone->all())->toBe(['Hello Ama'])->and($onTablet->sort()->values()->all())->toBe(['Hello Ama', 'Tablet only']);

    // Reading everything on the phone leaves the tablet's message unread.
    $this->withHeaders(['X-Device-Id' => $phone])->postJson('/api/v1/notifications/read')->assertOk();
    $this->withHeaders(['X-Device-Id' => $tablet])->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 1);

    // Only the developer.
    $this->getJson('/api/v1/system/devices')->assertForbidden();
});
