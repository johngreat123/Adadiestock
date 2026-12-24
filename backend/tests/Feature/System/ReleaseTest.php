<?php

use App\Enums\Role;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\Release;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->releaseFile = tempnam(sys_get_temp_dir(), 'rel');
    Release::$file = $this->releaseFile;
    Cache::flush();
});

afterEach(function () {
    Release::$file = null;
    @unlink($this->releaseFile);
});

function writeRelease(string $file, string $version, string $built): void
{
    file_put_contents($file, json_encode(['version' => $version, 'built' => $built]));
}

it('tells every user once when a new version is uploaded', function () {
    $a = User::factory()->role(Role::Seller)->create()->fresh();
    $b = User::factory()->role(Role::Seller)->create()->fresh();
    writeRelease($this->releaseFile, '1.2.0', '2026-12-24T10:00:00Z');

    Release::announceIfNew();
    Release::announceIfNew(); // second request: nothing new

    foreach ([$a, $b] as $u) {
        expect(AppNotification::where('user_id', $u->id)->where('type', 'app.update')->count())->toBe(1);
    }

    // The next upload is announced again.
    writeRelease($this->releaseFile, '1.3.0', '2026-12-25T10:00:00Z');
    Release::announceIfNew();
    expect(AppNotification::where('user_id', $a->id)->where('type', 'app.update')->count())->toBe(2)
        ->and(Release::settings()['announced'])->toBe('2026-12-25T10:00:00Z');
});

it('tells phones the version and whether they update by themselves', function () {
    writeRelease($this->releaseFile, '1.2.0', '2026-12-24T10:00:00Z');
    $this->getJson('/api/v1/release')->assertOk()
        ->assertJsonPath('data.version', '1.2.0')->assertJsonPath('data.auto_update', true);
});

it('shows the developer which version each phone runs', function () {
    writeRelease($this->releaseFile, '1.2.0', 'NEW');
    $dev = actingAsRole(Role::Developer);
    $seller = User::factory()->role(Role::Seller)->create()->fresh();

    // The seller's phone calls the API with an old build.
    $this->actingAs($seller)->withHeaders(['X-App-Build' => 'OLD', 'X-App-Version' => '1.1.0'])->getJson('/api/v1/auth/me')->assertOk();
    $this->actingAs($dev)->withHeaders(['X-App-Build' => 'NEW', 'X-App-Version' => '1.2.0'])->getJson('/api/v1/system/release')->assertOk();

    $rows = collect($this->actingAs($dev)->getJson('/api/v1/system/release')->json('data.users'))->keyBy('id');
    expect($rows[$seller->id]['version'])->toBe('1.1.0')->and($rows[$seller->id]['latest'])->toBeFalse()
        ->and($rows[$dev->id]['latest'])->toBeTrue();
});

it('lets the developer switch automatic updates, push the update and refresh everyone', function () {
    writeRelease($this->releaseFile, '1.2.0', 'B1');
    $dev = actingAsRole(Role::Developer);
    $seller = User::factory()->role(Role::Seller)->create()->fresh();

    $this->putJson('/api/v1/system/release', ['auto_update' => false, 'notes' => 'New credit sales screen'])->assertOk()
        ->assertJsonPath('data.auto_update', false)->assertJsonPath('data.notes', 'New credit sales screen');

    $this->postJson('/api/v1/system/release/push')->assertOk();
    expect(AppNotification::where('user_id', $seller->id)->where('type', 'app.update')->value('body'))->toBe('New credit sales screen');

    $this->postJson('/api/v1/system/release/refresh')->assertOk();
    $signal = AppNotification::where('user_id', $seller->id)->where('type', 'app.refresh')->first();
    expect($signal)->not->toBeNull()->and($signal->read_at)->not->toBeNull(); // silent: no bell count

    $this->actingAs($seller)->getJson('/api/v1/system/release')->assertForbidden();
    $this->actingAs($seller)->postJson('/api/v1/system/release/push')->assertForbidden();
});
