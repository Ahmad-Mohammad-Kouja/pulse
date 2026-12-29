<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Recorders\Concerns\Thresholds;
use Laravel\Pulse\Recorders\SlowRequests as SlowRequestsRecorder;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Url;

/**
 * @internal
 */
#[Lazy]
class SlowRequests extends Card
{
    use Thresholds;

    /**
     * Ordering.
     *
     * @var 'slowest'|'count'
     */
    #[Url(as: 'slow-requests')]
    public string $orderBy = 'slowest';

    public function exportKey(): string
    {
        return 'slow-requests';
    }

    public function hydrateFromExportRequest(): void
    {
        $this->hydrateExportPeriodFromRequest();

        $this->orderBy = $this->hydrateExportQueryOption('slow-requests', $this->orderBy, ['slowest', 'count']);
    }

    public function exportMetrics(): array
    {
        $config = Config::get('pulse.recorders.'.SlowRequestsRecorder::class);

        return $this->exportEnvelope(
            $this->slowRequests()->take(100)->values(),
            ['order_by' => $this->orderBy],
            $config['sample_rate'] ?? null,
        );
    }

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$slowRequests, $time, $runAt] = $this->remember(
            fn () => $this->slowRequests(),
            $this->orderBy,
        );

        return View::make('pulse::livewire.slow-requests', [
            'time' => $time,
            'runAt' => $runAt,
            'slowRequests' => $slowRequests,
            'config' => [
                'threshold' => Config::get('pulse.recorders.'.SlowRequestsRecorder::class.'.threshold'),
                'sample_rate' => Config::get('pulse.recorders.'.SlowRequestsRecorder::class.'.sample_rate'),
            ],
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function slowRequests()
    {
        return $this->aggregate(
            'slow_request',
            ['max', 'count'],
            match ($this->orderBy) {
                'count' => 'count',
                default => 'max',
            },
        )->map(function ($row) {
            [$method, $uri, $action] = json_decode($row->key, flags: JSON_THROW_ON_ERROR);

            return (object) [
                'uri' => $uri,
                'method' => $method,
                'action' => $action,
                'count' => $row->count,
                'slowest' => $row->max,
                'threshold' => $this->threshold($uri, SlowRequestsRecorder::class),
            ];
        });
    }
}