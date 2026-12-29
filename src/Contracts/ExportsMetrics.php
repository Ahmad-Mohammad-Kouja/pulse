<?php

namespace Laravel\Pulse\Contracts;

interface ExportsMetrics
{
    /**
     * The export registry key for this widget.
     */
    public function exportKey(): string;

    /**
     * Export metrics for the current period and filters.
     *
     * @return array<string, mixed>
     */
    public function exportMetrics(): array;

    /**
     * Apply dashboard query parameters to this card before exporting.
     */
    public function hydrateFromExportRequest(): void;
}