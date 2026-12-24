<?php

namespace App\Console\Commands;

use App\Services\SecurityCheck;
use Illuminate\Console\Command;

/** The go-live checklist. Exit code 1 while anything still fails. */
class SecurityCheckCommand extends Command
{
    protected $signature = 'shopstock:security-check';

    protected $description = 'Check production settings before going live';

    public function handle(SecurityCheck $check): int
    {
        $items = $check->run();
        foreach ($items as $i) {
            $this->line(($i['ok'] ? '<info>  ✓</info> ' : '<error>  ✗</error> ').$i['label'].($i['ok'] ? '' : "  <comment>→ {$i['fix']}</comment>"));
        }
        $failed = count(array_filter($items, fn ($i) => ! $i['ok']));
        $this->newLine();
        $failed === 0 ? $this->info('Ready for production.') : $this->warn("{$failed} item(s) to fix before going live.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
