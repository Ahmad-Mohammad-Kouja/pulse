<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Contracts\ExportsMetrics;
use Laravel\Pulse\Recorders\CacheInteractions as CacheInteractionsRecorder;
use Livewire\Attributes\Lazy;

/**
 * @internal
 */
#[Lazy]
class Cache extends Card implements ExportsMetrics
{
    use Concerns\HasPeriod, Concerns\RemembersQueries;

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$cacheInteractions, $allTime, $allRunAt] = $this->cacheInteractions();

        [$cacheKeyInteractions, $keyTime, $keyRunAt] = $this->cacheKeyInteractions();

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

    /**
     * Retrieve the metrics that should be included when the card is downloaded.
     */
    public function metrics(): array
    {
        [$cacheInteractions] = $this->cacheInteractions();

        [$cacheKeyInteractions] = $this->cacheKeyInteractions();

        return [
            'sample_rate' => (float) Config::get('pulse.recorders.'.CacheInteractionsRecorder::class.'.sample_rate', 1),
            'hits' => $cacheInteractions->hits,
            'misses' => $cacheInteractions->misses,
            'keys' => $cacheKeyInteractions->take(100),
        ];
    }

    /**
     * Retrieve the total cache interactions.
     *
     * @return array{0: mixed, 1: float, 2: string}
     */
    protected function cacheInteractions(): array
    {
        return $this->remember(
            fn () => with(
                $this->aggregateTotal(['cache_hit', 'cache_miss'], 'count'),
                fn ($results) => (object) [
                    'hits' => $results['cache_hit'] ?? 0,
                    'misses' => $results['cache_miss'] ?? 0,
                ]
            ),
            'all'
        );
    }

    /**
     * Retrieve the cache interactions for each key.
     *
     * @return array{0: mixed, 1: float, 2: string}
     */
    protected function cacheKeyInteractions(): array
    {
        return $this->remember(
            fn () => $this->aggregateTypes(['cache_hit', 'cache_miss'], 'count')
                ->map(function ($row) {
                    return (object) [
                        'key' => $row->key,
                        'hits' => $row->cache_hit ?? 0,
                        'misses' => $row->cache_miss ?? 0,
                    ];
                }),
            'keys'
        );
    }
}
