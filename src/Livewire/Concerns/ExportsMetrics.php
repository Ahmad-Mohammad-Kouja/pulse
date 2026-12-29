<?php

namespace Laravel\Pulse\Livewire\Concerns;

use Carbon\CarbonImmutable;
use Laravel\Pulse\Livewire\Card;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;

trait ExportsMetrics
{
    /**
     * Apply the period from the current request.
     */
    protected function hydrateExportPeriodFromRequest(): void
    {
        if (request()->has('period')) {
            $this->period = Card::normalizeExportPeriod(request()->query('period'));
        }
    }

    /**
     * @template T of string
     *
     * @param  T  $default
     * @param  list<T>  $allowed
     * @return T
     */
    protected function hydrateExportQueryOption(string $queryKey, mixed $default, array $allowed): mixed
    {
        if (! request()->has($queryKey)) {
            return $default;
        }

        $value = request()->query($queryKey, $default);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function exportEnvelope(mixed $data, array $filters = [], ?float $sampleRate = null): array
    {
        $payload = [
            'exported_at' => CarbonImmutable::now()->toIso8601String(),
            'period' => $this->period ?? '1_hour',
            'widget' => $this->exportKey(),
            'filters' => $filters,
            'data' => $this->exportSerialize($data),
        ];

        if ($sampleRate !== null) {
            $payload['sample_rate'] = $sampleRate;
        }

        return $payload;
    }

    /**
     * @return mixed
     */
    protected function exportSerialize(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            $serialized = $value->map(fn ($item) => $this->exportSerialize($item))->all();

            return array_is_list($serialized) ? array_values($serialized) : $serialized;
        }

        if ($value instanceof Arrayable) {
            return $this->exportSerialize($value->toArray());
        }

        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->toIso8601String();
        }

        if (is_object($value)) {
            return $this->exportSerialize(get_object_vars($value));
        }

        if (is_array($value)) {
            $serialized = [];

            foreach ($value as $key => $item) {
                $serialized[$key] = $this->exportSerialize($item);
            }

            return $serialized;
        }

        return $value;
    }
}