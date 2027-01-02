<?php

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions as ExceptionsFacade;
use Laravel\Pulse\Contracts\ExportsMetrics;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Pulse\Livewire\Cache;
use Laravel\Pulse\Livewire\Card;
use Laravel\Pulse\Livewire\Exceptions;
use Laravel\Pulse\Livewire\Queues;
use Laravel\Pulse\Livewire\Servers;
use Laravel\Pulse\Livewire\SlowJobs;
use Laravel\Pulse\Livewire\SlowOutgoingRequests;
use Laravel\Pulse\Livewire\SlowQueries;
use Laravel\Pulse\Livewire\SlowRequests;
use Laravel\Pulse\Livewire\Usage;
use Laravel\Pulse\Recorders;
use Livewire\Livewire;
use Orchestra\Testbench\Factories\UserFactory;

beforeEach(fn () => Carbon::setTestNow('2000-01-01 13:00:00'));

it('exports cache metrics', function () {
    Config::set('pulse.recorders.'.Recorders\CacheInteractions::class.'.sample_rate', '0.1');
    Pulse::record('cache_hit', 'foo')->count();
    Pulse::record('cache_hit', 'foo')->count();
    Pulse::record('cache_miss', 'foo')->count();
    Pulse::record('cache_miss', 'bar')->count();
    Pulse::ingest();

    Livewire::test(Cache::class, ['lazy' => false])
        ->call('exportMetrics')
        ->assertReturned([
            'card' => 'pulse.cache',
            'period' => '1_hour',
            'metrics' => [
                'sample_rate' => 0.1,
                'hits' => 2,
                'misses' => 2,
                'keys' => [
                    ['key' => 'foo', 'hits' => 2, 'misses' => 1],
                    ['key' => 'bar', 'hits' => 0, 'misses' => 1],
                ],
            ],
        ]);
});

it('exports exception metrics', function () {
    Pulse::record('exception', json_encode(['RuntimeException', 'app/Foo.php:123']), now()->timestamp)->max()->count();
    Pulse::ingest();

    expect(exportedMetrics(Exceptions::class))->toEqual([
        'sample_rate' => 1,
        'exceptions' => [
            ['class' => 'RuntimeException', 'location' => 'app/Foo.php:123', 'latest' => '2000-01-01T13:00:00.000000Z', 'count' => 1],
        ],
    ]);
});

it('exports queue metrics', function () {
    Pulse::record('queued', 'database:default')->count()->onlyBuckets();
    Pulse::record('queued', 'database:default')->count()->onlyBuckets();
    Pulse::record('failed', 'database:default')->count()->onlyBuckets();
    Pulse::ingest();

    $metrics = exportedMetrics(Queues::class);

    expect($metrics['sample_rate'])->toEqual(1);
    expect($metrics['queues'])->toHaveCount(1);
    expect(array_keys($metrics['queues'][0]))->toBe(['queue', 'queued', 'processing', 'processed', 'released', 'failed']);
    expect($metrics['queues'][0]['queue'])->toBe('database:default');
    expect($metrics['queues'][0]['queued'])->toHaveCount(60);
    expect($metrics['queues'][0]['queued']['2000-01-01 13:00:00'])->toBe(2);
    expect($metrics['queues'][0]['queued']['2000-01-01 12:59:00'])->toBeNull();
    expect($metrics['queues'][0]['failed']['2000-01-01 13:00:00'])->toBe(1);
});

it('exports server metrics', function () {
    Pulse::record('cpu', 'web-1', 50)->avg()->onlyBuckets();
    Pulse::record('memory', 'web-1', 1500)->avg()->onlyBuckets();
    Pulse::set('system', 'web-1', json_encode([
        'name' => 'Web 1',
        'memory_used' => 1234,
        'memory_total' => 2468,
        'cpu' => 99,
        'storage' => [['directory' => '/', 'used' => 123, 'total' => 456]],
    ]));
    Pulse::ingest();

    $metrics = exportedMetrics(Servers::class);

    expect(array_keys($metrics))->toBe(['servers']);
    expect($metrics['servers'])->toHaveCount(1);
    expect($metrics['servers'][0])->toMatchArray([
        'name' => 'Web 1',
        'cpu_current' => 99,
        'memory_current' => 1234,
        'memory_total' => 2468,
        'storage' => [['directory' => '/', 'used' => 123, 'total' => 456]],
        'updated_at' => '2000-01-01T13:00:00.000000Z',
        'recently_reported' => true,
    ]);
    expect($metrics['servers'][0]['cpu']['2000-01-01 13:00:00'])->toEqual(50);
    expect($metrics['servers'][0]['memory']['2000-01-01 13:00:00'])->toEqual(1500);
});

it('exports slow metrics', function (string $card, string $type, string $name, mixed $key, array $expected) {
    Pulse::record($type, is_string($key) ? $key : json_encode($key), 1234)->max()->count();
    Pulse::record($type, is_string($key) ? $key : json_encode($key), 2468)->max()->count();
    Pulse::ingest();

    expect(exportedMetrics($card))->toEqual([
        'sample_rate' => 1,
        $name => [
            [...$expected, 'slowest' => 2468, 'count' => 2, 'threshold' => 1000],
        ],
    ]);
})->with([
    'jobs' => [SlowJobs::class, 'slow_job', 'slow_jobs', 'App\Jobs\MyJob', ['job' => 'App\Jobs\MyJob']],
    'outgoing requests' => [SlowOutgoingRequests::class, 'slow_outgoing_request', 'slow_outgoing_requests', ['GET', 'https://laravel.com'], ['method' => 'GET', 'uri' => 'https://laravel.com']],
    'queries' => [SlowQueries::class, 'slow_query', 'slow_queries', ['select * from `users`', 'app/Foo.php:123'], ['sql' => 'select * from `users`', 'location' => 'app/Foo.php:123']],
    'requests' => [SlowRequests::class, 'slow_request', 'slow_requests', ['GET', '/users', 'Closure'], ['method' => 'GET', 'uri' => '/users', 'action' => 'Closure']],
]);

it('exports usage metrics without avatars', function (string $usage, string $type, string $recorder) {
    Config::set("pulse.recorders.{$recorder}.sample_rate", 0.5);
    $user = ExportedUser::factory()->create();
    Pulse::record($type, $user->id)->count();
    Pulse::ingest();

    $expected = [
        'type' => $usage,
        'sample_rate' => 0.5,
        'users' => [
            ['id' => (string) $user->id, 'name' => $user->name, 'extra' => $user->email, 'count' => 1],
        ],
    ];

    expect(exportedMetrics(Usage::class, ['type' => $usage]))->toEqual($expected);
    expect(exportedMetrics(Usage::class, ['usage' => $usage]))->toEqual($expected);
})->with([
    ['requests', 'user_request', Recorders\UserRequests::class],
    ['slow_requests', 'slow_user_request', Recorders\SlowRequests::class],
    ['jobs', 'user_job', Recorders\UserJobs::class],
]);

it('exports empty lists when there is no data', function (string $card, array $lists) {
    $metrics = exportedMetrics($card);

    foreach ($lists as $list) {
        expect($metrics[$list])->toBe([]);
    }
})->with([
    [Cache::class, ['keys']],
    [Exceptions::class, ['exceptions']],
    [Queues::class, ['queues']],
    [Servers::class, ['servers']],
    [SlowJobs::class, ['slow_jobs']],
    [SlowOutgoingRequests::class, ['slow_outgoing_requests']],
    [SlowQueries::class, ['slow_queries']],
    [SlowRequests::class, ['slow_requests']],
    [Usage::class, ['users']],
]);

it('exports the selected period and order', function () {
    Carbon::setTestNow('2000-01-01 10:00:00');
    Pulse::record('slow_job', 'Old', 9000)->max()->count();
    Carbon::setTestNow('2000-01-01 13:00:00');
    Pulse::record('slow_job', 'Slow', 5000)->max()->count();
    Pulse::record('slow_job', 'Frequent', 1000)->max()->count();
    Pulse::record('slow_job', 'Frequent', 1000)->max()->count();
    Pulse::ingest();

    $jobs = fn (array $params) => array_column(exportedMetrics(SlowJobs::class, $params)['slow_jobs'], 'job');

    expect($jobs([]))->toBe(['Slow', 'Frequent']);
    expect($jobs(['orderBy' => 'count']))->toBe(['Frequent', 'Slow']);
    expect($jobs(['period' => '6_hours']))->toBe(['Old', 'Slow', 'Frequent']);

    Livewire::test(SlowJobs::class, ['lazy' => false, 'period' => '6_hours'])
        ->call('exportMetrics')
        ->assertReturned(fn ($export) => $export['period'] === '6_hours');
});

it('limits exports to the rows shown on the card', function () {
    foreach (range(1, 101) as $i) {
        Pulse::record('slow_job', "Job{$i}", 1000 + $i)->max()->count();
    }
    Pulse::ingest();

    $jobs = exportedMetrics(SlowJobs::class)['slow_jobs'];

    expect($jobs)->toHaveCount(100);
    expect($jobs[0]['job'])->toBe('Job101');
    expect($jobs[99]['job'])->toBe('Job2');
});

it('exports custom cards', function () {
    Pulse::record('sale', 'Ada')->count();
    Pulse::ingest();

    Livewire::component('top-sellers', ExportableCard::class);

    Livewire::test('top-sellers')
        ->assertSeeHtml('title="Download metrics"')
        ->call('exportMetrics')
        ->assertReturned([
            'card' => 'top-sellers',
            'period' => '1_hour',
            'metrics' => ['sellers' => [['key' => 'Ada', 'count' => 1]]],
        ]);
});

it('does not export custom cards that have not opted in', function () {
    Livewire::test(NonExportableCard::class)
        ->assertDontSeeHtml('title="Download metrics"')
        ->call('exportMetrics')
        ->assertNotFound();
});

it('reports the error when a card fails to export', function () {
    ExceptionsFacade::fake();
    Livewire::component('failing-card', FailingCard::class);

    Livewire::test('failing-card')
        ->call('exportMetrics')
        ->assertReturned(['card' => 'failing-card', 'period' => '1_hour', 'error' => true]);

    ExceptionsFacade::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Whoops!');
});

it('marks exportable cards so that the dashboard can find them', function () {
    expect(Livewire::test(ExportableCard::class)->snapshot['memo'])->toHaveKey('exportsMetrics', true);
    expect(Livewire::test(Cache::class)->snapshot['memo'])->toMatchArray(['exportsMetrics' => true, 'lazyLoaded' => false]);
    expect(Livewire::test(NonExportableCard::class)->snapshot['memo'])->not->toHaveKey('exportsMetrics');
});

it('includes a download button on every card', function (string $card) {
    Pulse::set('system', 'web-1', json_encode(['name' => 'Web 1', 'memory_used' => 1, 'memory_total' => 2, 'cpu' => 3, 'storage' => []]));
    Pulse::ingest();

    $html = Livewire::test($card, ['lazy' => false])->html();

    expect(substr_count($html, 'title="Download metrics"'))->toBe(1);
})->with([
    Cache::class,
    Exceptions::class,
    Queues::class,
    Servers::class,
    SlowJobs::class,
    SlowOutgoingRequests::class,
    SlowQueries::class,
    SlowRequests::class,
    Usage::class,
]);

it('includes a download button in the dashboard header', function () {
    Pulse::cspNonce('the-nonce');

    $html = $this->get('/pulse')->assertOk()->getContent();

    expect(substr_count($html, 'title="Download all metrics"'))->toBe(1);
    expect($html)->toMatch('/<script\s+nonce="the-nonce"\s*>\s*window\.downloadMetrics = /');
});

/**
 * @return array<string, mixed>
 */
function exportedMetrics(string $card, array $params = []): array
{
    return Livewire::test($card, ['lazy' => false, ...$params])
        ->call('exportMetrics')
        ->effects['returns'][0]['metrics'];
}

class ExportedUser extends AuthUser
{
    use HasFactory;

    protected $table = 'users';

    protected static function newFactory()
    {
        return new class extends UserFactory
        {
            protected $model = ExportedUser::class;
        };
    }
}

class ExportableCard extends Card implements ExportsMetrics
{
    public function metrics(): array
    {
        return ['sellers' => $this->aggregate('sale', 'count')];
    }

    public function render()
    {
        return <<<'HTML'
            <x-pulse::card><x-pulse::card-header name="Top Sellers" /></x-pulse::card>
            HTML;
    }
}

class NonExportableCard extends Card
{
    public function render()
    {
        return <<<'HTML'
            <x-pulse::card><x-pulse::card-header name="Custom" /></x-pulse::card>
            HTML;
    }
}

class FailingCard extends Card implements ExportsMetrics
{
    public function metrics(): array
    {
        throw new RuntimeException('Whoops!');
    }

    public function render()
    {
        return '<div></div>';
    }
}
