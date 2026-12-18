<?php

namespace App\Console\Commands;

use App\Models\ActionItemCheck;
use App\Services\ActionMetrics;
use Illuminate\Console\Command;

class MeasureActionChecks extends Command
{
    protected $signature = 'actions:measure {--force : Ook al gemeten checks opnieuw meten}';

    protected $description = 'Meet de 30- en 90-dagenchecks van actiepunten waarvan de checkdatum verstreken is';

    public function handle(ActionMetrics $metrics): int
    {
        $checks = ActionItemCheck::with('actionItem.checks')
            ->due()
            ->when(!$this->option('force'), fn ($q) => $q->whereNull('measured_at'))
            ->get();

        foreach ($checks as $check) {
            $metrics->measureCheck($check);
            $this->line("  #{$check->action_item_id} {$check->actionItem->title}: check na {$check->check_day} dagen gemeten");
        }

        $this->info("{$checks->count()} check(s) gemeten.");

        return self::SUCCESS;
    }
}
