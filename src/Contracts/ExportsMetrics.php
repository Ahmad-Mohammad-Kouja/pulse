<?php

namespace Laravel\Pulse\Contracts;

interface ExportsMetrics
{
    /**
     * Retrieve the metrics that should be included when the card is downloaded.
     *
     * @return array<string, mixed>
     */
    public function metrics(): array;
}
