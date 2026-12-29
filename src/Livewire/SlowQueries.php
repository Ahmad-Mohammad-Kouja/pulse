<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Recorders\Concerns\Thresholds;
use Laravel\Pulse\Recorders\SlowQueries as SlowQueriesRecorder;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Url;

/**
 * @internal
 */
#[Lazy]
class SlowQueries extends Card
{
    use Thresholds;

    /**
     * Ordering.
     *
     * @var 'slowest'|'count'
     */
    #[Url(as: 'slow-queries')]
    public string $orderBy = 'slowest';

    /**
     * Indicates that SQL highlighting should be disabled.
     */
    public bool $withoutHighlighting = false;

    /**
     * Indicates that SQL highlighting should be disabled.
     *
     * @deprecated
     */
    public bool $disableHighlighting = false;

    public function exportKey(): string
    {
        return 'slow-queries';
    }

    public function hydrateFromExportRequest(): void
    {
        $this->hydrateExportPeriodFromRequest();

        $this->orderBy = $this->hydrateExportQueryOption('slow-queries', $this->orderBy, ['slowest', 'count']);
    }

    public function exportMetrics(): array
    {
        $config = Config::get('pulse.recorders.'.SlowQueriesRecorder::class);

        return $this->exportEnvelope(
            $this->slowQueries()->take(100)->values(),
            ['order_by' => $this->orderBy],
            $config['sample_rate'] ?? null,
        );
    }

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$slowQueries, $time, $runAt] = $this->remember(
            fn () => $this->slowQueries(),
            $this->orderBy,
        );

        return View::make('pulse::livewire.slow-queries', [
            'time' => $time,
            'runAt' => $runAt,
            'config' => Config::get('pulse.recorders.'.SlowQueriesRecorder::class),
            'slowQueries' => $slowQueries,
        ]);
    }

    /**
     * Determine if the view should highlight SQL queries.
     */
    protected function wantsHighlighting(): bool
    {
        return ! ($this->withoutHighlighting || $this->disableHighlighting);
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function slowQueries()
    {
        return $this->aggregate(
            'slow_query',
            ['max', 'count'],
            match ($this->orderBy) {
                'count' => 'count',
                default => 'max',
            },
        )->map(function ($row) {
            [$sql, $location] = json_decode($row->key, flags: JSON_THROW_ON_ERROR);

            return (object) [
                'sql' => $sql,
                'location' => $location,
                'slowest' => $row->max,
                'count' => $row->count,
                'threshold' => $this->threshold($sql, SlowQueriesRecorder::class),
            ];
        });
    }
}