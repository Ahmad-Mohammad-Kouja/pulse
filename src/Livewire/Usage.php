<?php

namespace Laravel\Pulse\Livewire;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Laravel\Pulse\Contracts\ExportsMetrics;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Pulse\Recorders\SlowRequests;
use Laravel\Pulse\Recorders\UserJobs;
use Laravel\Pulse\Recorders\UserRequests;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Url;

/**
 * @internal
 */
#[Lazy]
class Usage extends Card implements ExportsMetrics
{
    /**
     * The type of usage to show.
     *
     * @var 'requests'|'slow_requests'|'jobs'|null
     */
    public ?string $type = null;

    /**
     * The usage type.
     *
     * @var 'requests'|'slow_requests'|'jobs'
     */
    #[Url]
    public string $usage = 'requests';

    /**
     * Render the component.
     */
    public function render(): Renderable
    {
        [$userRequestCounts, $time, $runAt] = $this->userRequestCounts();

        return View::make('pulse::livewire.usage', [
            'time' => $time,
            'runAt' => $runAt,
            'userRequestsConfig' => Config::get('pulse.recorders.'.UserRequests::class),
            'slowRequestsConfig' => Config::get('pulse.recorders.'.SlowRequests::class),
            'jobsConfig' => Config::get('pulse.recorders.'.UserJobs::class),
            'userRequestCounts' => $userRequestCounts,
        ]);
    }

    /**
     * Retrieve the metrics that should be included when the card is downloaded.
     */
    public function metrics(): array
    {
        [$userRequestCounts] = $this->userRequestCounts();

        $type = $this->type ?? $this->usage;

        return [
            'type' => $type,
            'sample_rate' => (float) Config::get('pulse.recorders.'.match ($type) {
                'requests' => UserRequests::class,
                'slow_requests' => SlowRequests::class,
                'jobs' => UserJobs::class,
            }.'.sample_rate', 1),
            'users' => $userRequestCounts->map(fn ($row) => [
                'id' => $row->key,
                'name' => $row->user->name,
                'extra' => $row->user->extra ?? null,
                'count' => $row->count,
            ]),
        ];
    }

    /**
     * Retrieve the top users for the selected usage type.
     *
     * @return array{0: mixed, 1: float, 2: string}
     */
    protected function userRequestCounts(): array
    {
        $type = $this->type ?? $this->usage;

        return $this->remember(
            function () use ($type) {
                $counts = $this->aggregate(
                    match ($type) {
                        'requests' => 'user_request',
                        'slow_requests' => 'slow_user_request',
                        'jobs' => 'user_job',
                    },
                    'count',
                    limit: 10,
                );

                $users = Pulse::resolveUsers($counts->pluck('key'));

                return $counts->map(fn ($row) => (object) [
                    'key' => $row->key,
                    'user' => $users->find($row->key),
                    'count' => (int) $row->count,
                ]);
            },
            $type
        );
    }
}
