<?php

namespace Werneck\LlmRelay\Console;

use Illuminate\Console\Command;
use Werneck\LlmRelay\Relay;

class ReportCommand extends Command
{
    protected $signature = 'llm-relay:report {--days=1 : How many days to include, counting today}';

    protected $description = 'Show calls, failures, latency, tokens and cost per model';

    public function handle(Relay $relay): int
    {
        $days = max(1, (int) $this->option('days'));
        $stats = $relay->stats();
        $totals = [];
        $cacheHits = 0;

        foreach ($stats->days($days) as $date => $rows) {
            $cacheHits += $stats->cacheHits($date);

            foreach ($rows as $label => $row) {
                foreach ($row as $field => $value) {
                    $totals[$label][$field] = ($totals[$label][$field] ?? 0) + $value;
                }
            }
        }

        if ($totals === []) {
            $this->info('No LLM calls recorded in this period.');

            return self::SUCCESS;
        }

        $tableRows = [];
        $sumCost = 0.0;

        foreach ($totals as $label => $row) {
            $successes = $row['calls'] - $row['failures'];
            $sumCost += $row['cost_usd'];

            $tableRows[] = [
                $label,
                $row['calls'],
                $row['calls'] > 0 ? round($row['failures'] / $row['calls'] * 100, 1).'%' : '-',
                $successes > 0 ? (int) round($row['latency_ms'] / $successes).' ms' : '-',
                number_format($row['prompt_tokens'] + $row['completion_tokens']),
                'US$ '.number_format($row['cost_usd'], 4),
            ];
        }

        $this->table(['Model', 'Calls', 'Failures', 'Avg latency', 'Tokens', 'Cost'], $tableRows);
        $this->line(sprintf(
            'Period: %d day(s) · Cache hits: %d · Total cost: US$ %s',
            $days,
            $cacheHits,
            number_format($sumCost, 4),
        ));

        return self::SUCCESS;
    }
}
