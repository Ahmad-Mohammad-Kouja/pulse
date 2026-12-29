<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Pulse\Livewire\Card;

it('authorizes export routes', function ($environment, $status) {
    Gate::define('viewPulse', fn ($user = null) => $this->app->environment('local'));

    $this->app['env'] = $environment;

    $this->get('/pulse/export')->assertStatus($status);
    $this->get('/pulse/export/slow-queries')->assertStatus($status);
})->with([
    'local' => ['local', 200],
    'other' => ['other', 403],
]);

it('returns 404 for unknown widgets', function () {
    $this->getJson('/pulse/export/unknown-widget')->assertNotFound();
});

it('normalizes invalid period values on export', function () {
    $this->getJson('/pulse/export/slow-queries?period=not-valid')
        ->assertOk()
        ->assertJsonPath('period', '1_hour');
});

it('exports using the requested period', function () {
    $this->getJson('/pulse/export/slow-queries?period=6_hours')
        ->assertOk()
        ->assertJsonPath('period', '6_hours');
});

it('exports a single widget as json', function () {
    Carbon::setTestNow('2000-01-01 13:00:00');
    $query = json_encode(['select 1', 'app/Foo.php:1']);

    Pulse::record('slow_query', $query, 1000)->max()->count();
    Pulse::ingest();

    $response = $this->getJson('/pulse/export/slow-queries');

    $response->assertOk()
        ->assertJsonPath('widget', 'slow-queries')
        ->assertJsonPath('period', '1_hour')
        ->assertJsonPath('filters.order_by', 'slowest')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sql', 'select 1');
});

it('respects export query filters', function () {
    Carbon::setTestNow('2000-01-01 13:00:00');
    $query = json_encode(['select 1', null]);

    Pulse::record('slow_query', $query, 100)->max()->count();
    Pulse::record('slow_query', $query, 100)->max()->count();
    Pulse::record('slow_query', $query, 100)->max()->count();
    Pulse::ingest();

    $this->getJson('/pulse/export/slow-queries?slow-queries=count')
        ->assertOk()
        ->assertJsonPath('filters.order_by', 'count');
});

it('can download export as attachment', function () {
    $this->get('/pulse/export/slow-queries?download=1')
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename="pulse-slow-queries.json"');
});

it('exports usage metrics for the selected usage type', function () {
    Carbon::setTestNow('2000-01-01 13:00:00');
    Pulse::record('user_job', '42')->count();
    Pulse::ingest();

    $this->getJson('/pulse/export/usage?usage=jobs')
        ->assertOk()
        ->assertJsonPath('filters.usage', 'jobs')
        ->assertJsonPath('data.0.key', '42')
        ->assertJsonPath('data.0.count', 1);
});

it('exports servers keyed by slug', function () {
    Carbon::setTestNow('2000-01-01 13:00:00');
    Pulse::set('system', 'web-1', json_encode([
        'name' => 'Web 1',
        'memory_used' => 1234,
        'memory_total' => 2468,
        'cpu' => 99,
        'storage' => [],
    ]));
    Pulse::ingest();

    $response = $this->getJson('/pulse/export/servers')->assertOk();

    expect($response->json('data'))->toHaveKey('web-1')
        ->and($response->json('data.web-1.name'))->toBe('Web 1');
});

it('exports queues keyed by queue name', function () {
    Carbon::setTestNow('2000-01-01 13:00:00');
    Pulse::record('queued', 'database:default')->count()->onlyBuckets();
    Pulse::ingest();

    $response = $this->getJson('/pulse/export/queues')->assertOk();

    expect($response->json('widget'))->toBe('queues')
        ->and($response->json('data'))->toHaveKey('database:default')
        ->and($response->json('data.database:default'))->toHaveKey('queued');
});

it('exports all registered widgets', function () {
    $response = $this->getJson('/pulse/export');

    $response->assertOk()
        ->assertJsonStructure([
            'exported_at',
            'period',
            'widgets' => [
                'servers',
                'usage',
                'queues',
                'cache',
                'slow-queries',
                'exceptions',
                'slow-requests',
                'slow-jobs',
                'slow-outgoing-requests',
            ],
        ]);
});

it('includes export controls on the dashboard', function () {
    $this->get('/pulse')
        ->assertOk()
        ->assertSee('Download JSON', false)
        ->assertSee('Export all widgets', false);
});

it('registers custom export cards', function () {
    Pulse::exportCard('custom-metrics', CustomExportCard::class);

    expect(Pulse::exportCards()->get('custom-metrics'))->toBe(CustomExportCard::class);

    $this->getJson('/pulse/export/custom-metrics')
        ->assertOk()
        ->assertJsonPath('widget', 'custom-metrics')
        ->assertJsonPath('data.message', 'custom');
});

it('includes custom widgets in export all', function () {
    Pulse::exportCard('custom-metrics', CustomExportCard::class);

    $this->getJson('/pulse/export')
        ->assertOk()
        ->assertJsonPath('widgets.custom-metrics.widget', 'custom-metrics')
        ->assertJsonPath('widgets.custom-metrics.data.message', 'custom');
});

it('continues export all when a widget fails', function () {
    Pulse::exportCard('failing-widget', FailingExportCard::class);

    $this->getJson('/pulse/export')
        ->assertOk()
        ->assertJsonPath('widgets.failing-widget.error', true)
        ->assertJsonPath('widgets.slow-queries.widget', 'slow-queries');
});

class FailingExportCard extends Card
{
    public function exportKey(): string
    {
        return 'failing-widget';
    }

    public function exportMetrics(): array
    {
        throw new RuntimeException('Export failed.');
    }

    public function render()
    {
        return '<div></div>';
    }
}

class CustomExportCard extends Card
{
    public function exportKey(): string
    {
        return 'custom-metrics';
    }

    public function exportMetrics(): array
    {
        return $this->exportEnvelope(['message' => 'custom']);
    }

    public function render()
    {
        return '<div></div>';
    }
}