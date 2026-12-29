<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Recorders\Concerns\Thresholds;
use Laravel\Pulse\Recorders\SlowOutgoingRequests as SlowOutgoingRequestsRecorder;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Url;

/**
 * @internal
 */
#[Lazy]
class SlowOutgoingRequests extends Card
{
    use Thresholds;

    /**
     * Ordering.
     *
     * @var 'slowest'|'count'
     */
    #[Url(as: 'slow-outgoing-requests')]
    public string $orderBy = 'slowest';

    public function exportKey(): string
    {
        return 'slow-outgoing-requests';
    }

    public function hydrateFromExportRequest(): void
    {
        $this->hydrateExportPeriodFromRequest();

        $this->orderBy = $this->hydrateExportQueryOption('slow-outgoing-requests', $this->orderBy, ['slowest', 'count']);
    }

    public function exportMetrics(): array
    {
        $config = Config::get('pulse.recorders.'.SlowOutgoingRequestsRecorder::class);

        return $this->exportEnvelope(
            $this->slowOutgoingRequests()->take(100)->values(),
            ['order_by' => $this->orderBy],
            $config['sample_rate'] ?? null,
        );
    }

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$slowOutgoingRequests, $time, $runAt] = $this->remember(
            fn () => $this->slowOutgoingRequests(),
            $this->orderBy,
        );

        return View::make('pulse::livewire.slow-outgoing-requests', [
            'time' => $time,
            'runAt' => $runAt,
            'config' => Config::get('pulse.recorders.'.SlowOutgoingRequestsRecorder::class),
            'slowOutgoingRequests' => $slowOutgoingRequests,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function slowOutgoingRequests()
    {
        return $this->aggregate(
            'slow_outgoing_request',
            ['max', 'count'],
            match ($this->orderBy) {
                'count' => 'count',
                default => 'max',
            },
        )->map(function ($row) {
            [$method, $uri] = json_decode($row->key, flags: JSON_THROW_ON_ERROR);

            return (object) [
                'method' => $method,
                'uri' => $uri,
                'slowest' => $row->max,
                'count' => $row->count,
                'threshold' => $this->threshold($uri, SlowOutgoingRequestsRecorder::class),
            ];
        });
    }
}