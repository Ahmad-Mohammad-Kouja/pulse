<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Recorders\CacheInteractions as CacheInteractionsRecorder;
use Livewire\Attributes\Lazy;

/**
 * @internal
 */
#[Lazy]
class Cache extends Card
{
    use Concerns\HasPeriod, Concerns\RemembersQueries;

    public function exportKey(): string
    {
        return 'cache';
    }

    public function exportMetrics(): array
    {
        $config = Config::get('pulse.recorders.'.CacheInteractionsRecorder::class);

        return $this->exportEnvelope(
            [
                'totals' => $this->cacheTotals(),
                'keys' => $this->cacheKeyInteractions()->take(100)->values(),
            ],
            [],
            $config['sample_rate'] ?? null,
        );
    }

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$cacheInteractions, $allTime, $allRunAt] = $this->remember(
            fn () => $this->cacheTotals(),
            'all'
        );

        [$cacheKeyInteractions, $keyTime, $keyRunAt] = $this->remember(
            fn () => $this->cacheKeyInteractions(),
            'keys'
        );

        return View::make('pulse::livewire.cache', [
            'allTime' => $allTime,
            'allRunAt' => $allRunAt,
            'allCacheInteractions' => $cacheInteractions,
            'keyTime' => $keyTime,
            'keyRunAt' => $keyRunAt,
            'cacheKeyInteractions' => $cacheKeyInteractions,
            'config' => Config::get('pulse.recorders.'.CacheInteractionsRecorder::class),
        ]);
    }

    protected function cacheTotals(): object
    {
        return with(
            $this->aggregateTotal(['cache_hit', 'cache_miss'], 'count'),
            fn ($results) => (object) [
                'hits' => $results['cache_hit'] ?? 0,
                'misses' => $results['cache_miss'] ?? 0,
            ]
        );
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function cacheKeyInteractions()
    {
        return $this->aggregateTypes(['cache_hit', 'cache_miss'], 'count')
            ->map(function ($row) {
                return (object) [
                    'key' => $row->key,
                    'hits' => $row->cache_hit ?? 0,
                    'misses' => $row->cache_miss ?? 0,
                ];
            });
    }
}