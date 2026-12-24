<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;

it('blocks an address after many failed sign-ins across different emails', function () {
    config(['shopstock.firewall.login_failures_per_ip' => 4]);
    User::factory()->seller()->create(['email' => 'ama@shop.test']);

    foreach (['a@x.com', 'b@x.com', 'ama@shop.test', 'c@x.com'] as $email) {
        $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Guess#1234']);
    }

    expectApiError($this->postJson('/api/v1/auth/login', ['email' => 'ama@shop.test', 'password' => 'Shop@2026']), 403, 'IP_BLOCKED');
    expectApiError($this->getJson('/api/v1/health'), 403, 'IP_BLOCKED');
    expect(ActivityLog::query()->where('action', 'security.ip_blocked')->exists())->toBeTrue();
});

it('bans hacking tools on their first request', function (string $agent) {
    expectApiError($this->withHeaders(['User-Agent' => $agent])->getJson('/api/v1/health'), 403, 'REQUEST_BLOCKED');
    // Same address with a normal browser is now refused too.
    expectApiError($this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Linux; Android 14)'])->getJson('/api/v1/health'), 403, 'IP_BLOCKED');
})->with(['sqlmap/1.8#stable (https://sqlmap.org)', 'Mozilla/5.00 (Nikto/2.5.0)', 'Nuclei - Open-source project', 'WPScan v3.8', 'gobuster/3.6', 'Fuzz Faster U Fool v2.1.0 ffuf']);

it('blocks attack probes and bans after three', function () {
    expectApiError($this->getJson('/api/v1/products?q=1%27%20UNION%20SELECT%20password%20FROM%20users--'), 403, 'REQUEST_BLOCKED');
    expectApiError($this->get('/.env', ['Accept' => 'application/json']), 403, 'REQUEST_BLOCKED');
    $this->getJson('/api/v1/health')->assertOk(); // two strikes: not yet banned
    expectApiError($this->get('/wp-login.php', ['Accept' => 'application/json']), 403, 'REQUEST_BLOCKED');

    expectApiError($this->getJson('/api/v1/health'), 403, 'IP_BLOCKED');
});

it('lets normal searches through, including quotes and odd words', function () {
    actingAsRole(Role::Seller);

    $this->getJson("/api/v1/products?q=Johnson's%20baby%20oil")->assertOk();
    $this->getJson('/api/v1/products?q=select%20union%20soap')->assertOk(); // words, not SQL
    $this->getJson('/api/v1/health')->assertOk();
});

it('never blocks an allow-listed address', function () {
    config(['shopstock.firewall.allow_ips' => ['127.0.0.1']]);

    $this->withHeaders(['User-Agent' => 'sqlmap/1.8'])->getJson('/api/v1/health')->assertOk();
});

it('shows blocked addresses to the developer, who can lift a block', function () {
    $this->withHeaders(['User-Agent' => 'sqlmap/1.8'])->getJson('/api/v1/health');
    config(['shopstock.firewall.allow_ips' => ['127.0.0.1']]); // the developer's own session must get through
    actingAsRole(Role::Developer);

    $status = $this->getJson('/api/v1/system/status')->assertOk()->json('data.security');
    expect($status['blocked'][0]['ip'])->toBe('127.0.0.1')->and($status['blocked'][0]['reason'])->toContain('Hacking tool');

    $this->postJson('/api/v1/system/unblock', ['ip' => '127.0.0.1'])->assertOk()->assertJsonPath('data.blocked', []);
    config(['shopstock.firewall.allow_ips' => []]);
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Linux; Android 14)'])->getJson('/api/v1/health')->assertOk();
});
