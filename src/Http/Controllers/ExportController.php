<?php

namespace Laravel\Pulse\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Laravel\Pulse\Contracts\ExportsMetrics;
use Laravel\Pulse\Facades\Pulse;
use Laravel\Pulse\Livewire\Card;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class ExportController
{
    /**
     * Export metrics for all registered widgets.
     */
    public function all(Request $request): JsonResponse|SymfonyResponse
    {
        $widgets = [];

        foreach (Pulse::exportCards() as $key => $class) {
            try {
                $widgets[$key] = $this->exportWidget($key, $class);
            } catch (Throwable $e) {
                $widgets[$key] = [
                    'widget' => $key,
                    'period' => Card::normalizeExportPeriod($request->query('period')),
                    'error' => true,
                    'message' => config('app.debug') ? $e->getMessage() : 'Export failed for this widget.',
                ];
            }
        }

        return $this->respond($request, [
            'exported_at' => now()->toIso8601String(),
            'period' => Card::normalizeExportPeriod($request->query('period')),
            'widgets' => $widgets,
        ], 'pulse-metrics');
    }

    /**
     * Export metrics for a single widget.
     */
    public function widget(Request $request, string $widget): JsonResponse|SymfonyResponse
    {
        $class = Pulse::exportCards()->get($widget);

        if ($class === null) {
            abort(404);
        }

        return $this->respond($request, $this->exportWidget($widget, $class), 'pulse-'.$widget);
    }

    /**
     * @param  class-string  $class
     * @return array<string, mixed>
     */
    protected function exportWidget(string $key, string $class): array
    {
        $card = app($class);

        if (! $card instanceof ExportsMetrics) {
            abort(500, "Widget [{$key}] does not support export.");
        }

        $card->hydrateFromExportRequest();

        return $card->exportMetrics();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function respond(Request $request, array $payload, string $filename): JsonResponse|SymfonyResponse
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($request->boolean('download')) {
            return Response::make($json, 200, [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.json"',
            ]);
        }

        return Response::json($payload);
    }
}