<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Laravel\Pulse\Recorders\Queues as QueuesRecorder;
use Livewire\Attributes\Lazy;
use Livewire\Livewire;

/**
 * @internal
 */
#[Lazy]
class Queues extends Card
{
    public function exportKey(): string
    {
        return 'queues';
    }

    public function exportMetrics(): array
    {
        $config = Config::get('pulse.recorders.'.QueuesRecorder::class);

        return $this->exportEnvelope(
            $this->queues(),
            [],
            $config['sample_rate'] ?? null,
        );
    }

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$queues, $time, $runAt] = $this->remember(fn () => $this->queues());

        if (Livewire::isLivewireRequest()) {
            $this->dispatch('queues-chart-update', queues: $queues);
        }

        return View::make('pulse::livewire.queues', [
            'queues' => $queues,
            'showConnection' => $queues->keys()->map(fn ($queue) => Str::before($queue, ':'))->unique()->count() > 1,
            'time' => $time,
            'runAt' => $runAt,
            'config' => Config::get('pulse.recorders.'.QueuesRecorder::class),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<string, mixed>
     */
    protected function queues()
    {
        return $this->graph(
            ['queued', 'processing', 'processed', 'released', 'failed'],
            'count',
        );
    }
}