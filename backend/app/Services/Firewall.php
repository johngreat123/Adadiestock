<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Blocks addresses that attack the shop:
 *  - many failed sign-ins from one address (password guessing across emails),
 *  - known hacking / scanning tools (by their User-Agent),
 *  - probing for files and attacks (.env, .git, wp-admin, SQL injection …).
 *
 * Bans live in the cache and expire on their own; the developer can see
 * and lift them on the Support screen. Each ban is written to the
 * hash-chained activity log.
 */
class Firewall
{
    private const LIST_KEY = 'firewall:bans';

    /** Tools that only attackers point at a small shop's API. */
    public const SCANNER_AGENTS = '/sqlmap|nikto|nmap|masscan|zgrab|acunetix|nessus|openvas|wpscan|dirbuster|dirb\/|gobuster|feroxbuster|ffuf|wfuzz|hydra|medusa|nuclei|whatweb|w3af|havij|netsparker|appscan|jaeles|commix|arachni|skipfish|zap\/|owasp|xsstrike|nettacker|httrack|libwww-perl|masscan|censys|shodan/i';

    /** Paths that only exist on other systems or reveal secrets. */
    public const PROBE_PATHS = '#(^|/)\.(env|git|svn|hg|ht|ds_store|aws|ssh|docker)|wp-(admin|login|content|includes|config)|xmlrpc\.php|phpmyadmin|pma/|myadmin|/cgi-bin/|\.\./|%2e%2e|/etc/passwd|vendor/phpunit|eval-stdin|/actuator|/solr/|/boaform|/shell|\.(php\d?|asp|aspx|jsp|cgi|sql|bak|old|swp)$#i';

    /** Attack strings in the query string (never in normal use of the app). */
    public const ATTACK_QUERY = '/union(\s|\+|%20|\/\*.*?\*\/)+(all(\s|\+|%20)+)?select|sleep\(\s*\d|benchmark\(|information_schema|load_file\(|into(\s|\+|%20)+outfile|<\s*script|javascript:|onerror\s*=|\bor\b(\s|\+|%20)+[\'"]?1[\'"]?(\s|\+|%20)*=(\s|\+|%20)*[\'"]?1|\$\{jndi:|\/etc\/passwd|%00/i';

    public function __construct(private readonly ActivityLogger $logger) {}

    public function enabled(): bool
    {
        return (bool) config('shopstock.firewall.enabled', true);
    }

    public function allowed(string $ip): bool
    {
        return in_array($ip, (array) config('shopstock.firewall.allow_ips', []), true);
    }

    public function isBanned(string $ip): bool
    {
        return Cache::has($this->banKey($ip));
    }

    /**
     * Inspect a request. Returns a reason when it must be refused.
     */
    public function inspect(string $ip, string $path, string $query, string $userAgent): ?string
    {
        if (preg_match(self::SCANNER_AGENTS, $userAgent)) {
            $this->ban($ip, (int) config('shopstock.firewall.ban_hours', 24) * 60, 'Hacking tool detected: '.mb_substr($userAgent, 0, 80));

            return 'scanner';
        }
        if (preg_match(self::PROBE_PATHS, $path) || ($query !== '' && preg_match(self::ATTACK_QUERY, urldecode($query)))) {
            $this->strike($ip, 'Attack pattern in request: '.mb_substr('/'.ltrim($path, '/').($query !== '' ? '?'.$query : ''), 0, 120));

            return 'probe';
        }

        return null;
    }

    /** Called on every failed sign-in (unknown email or wrong password). */
    public function recordLoginFailure(string $ip): void
    {
        if (! $this->enabled() || $this->allowed($ip)) {
            return;
        }
        $limit = (int) config('shopstock.firewall.login_failures_per_ip', 15);
        $count = $this->bump("firewall:loginfail:{$ip}", 15);
        if ($count >= $limit) {
            $this->ban($ip, (int) config('shopstock.firewall.login_ban_minutes', 60), "{$count} failed sign-ins in 15 minutes");
        }
    }

    public function strike(string $ip, string $reason): void
    {
        Log::warning('Firewall: blocked request', ['ip' => $ip, 'reason' => $reason]);
        $strikes = $this->bump("firewall:strike:{$ip}", 60);
        if ($strikes >= (int) config('shopstock.firewall.strikes', 3)) {
            $this->ban($ip, (int) config('shopstock.firewall.ban_hours', 24) * 60, $reason);
        }
    }

    public function ban(string $ip, int $minutes, string $reason): void
    {
        if (! $this->enabled() || $this->allowed($ip) || $this->isBanned($ip)) {
            return;
        }
        $until = now()->addMinutes($minutes);
        Cache::put($this->banKey($ip), true, $until);
        $list = array_filter((array) Cache::get(self::LIST_KEY, []), fn ($b) => strtotime($b['until']) > time() && $b['ip'] !== $ip);
        $list[] = ['ip' => $ip, 'reason' => $reason, 'at' => now()->toIso8601String(), 'until' => $until->toIso8601String()];
        Cache::forever(self::LIST_KEY, array_values($list));
        app(Notifier::class)->send('security.blocked', "Blocked {$ip}", "Reason: {$reason}. Unblock it in Support if this is a mistake.", '/support', [\App\Enums\Role::Developer]);

        Log::warning('Firewall: address blocked', ['ip' => $ip, 'reason' => $reason, 'minutes' => $minutes]);
        try {
            $this->logger->log('security.ip_blocked', new: ['ip' => $ip, 'reason' => $reason, 'minutes' => $minutes]);
        } catch (Throwable) {
            // Never let logging stop the block.
        }
    }

    public function unban(string $ip): void
    {
        Cache::forget($this->banKey($ip));
        Cache::forget("firewall:loginfail:{$ip}");
        Cache::forget("firewall:strike:{$ip}");
        Cache::forever(self::LIST_KEY, array_values(array_filter((array) Cache::get(self::LIST_KEY, []), fn ($b) => $b['ip'] !== $ip)));
        $this->logger->log('security.ip_unblocked', new: ['ip' => $ip]);
    }

    /** @return list<array{ip: string, reason: string, at: string, until: string}> */
    public function bans(): array
    {
        return array_values(array_filter((array) Cache::get(self::LIST_KEY, []), fn ($b) => strtotime($b['until']) > time() && $this->isBanned($b['ip'])));
    }

    private function bump(string $key, int $windowMinutes): int
    {
        Cache::add($key, 0, now()->addMinutes($windowMinutes));

        return (int) Cache::increment($key);
    }

    private function banKey(string $ip): string
    {
        return 'firewall:ban:'.$ip;
    }
}
