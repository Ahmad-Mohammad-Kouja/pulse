@use('Laravel\Pulse\Facades\Pulse')
@props(['all' => false])
@if ($all)
<script @if (Pulse::cspNonce()) nonce="{{ Pulse::cspNonce() }}" @endif>
window.downloadMetrics = async (components, name = null) => {
    // Livewire 3 never settles the promise of a failed call, so we need to listen for the failure.
    const attempt = (component, callback) => {
        let forget

        return new Promise((resolve, reject) => {
            forget = Livewire.hook('commit', ({ component: { id }, fail }) => {
                if (id === component.id) {
                    fail(() => reject(new Error(`Unable to export [${component.name}].`)))
                }
            })

            Promise.resolve(callback()).then(resolve, reject)
        }).finally(() => forget())
    }

    const cards = []

    // Cards are exported one at a time so that a failing card cannot affect the others.
    for (const component of components) {
        try {
            if (component.snapshot.memo.lazyLoaded === false) {
                const load = component.el.getAttribute('x-intersect') ?? component.el.getAttribute('x-init')

                await attempt(component, () => new Promise((resolve) => Alpine.evaluateLater(component.el, load)(resolve)))
            }

            cards.push(await attempt(component, () => component.$wire.exportMetrics()))
        } catch (e) {
            cards.push({ card: component.name, period: component.$wire.period, error: true })
        }
    }

    const exportedAt = new Date().toISOString().replace(/\.\d+Z$/, 'Z')
    const filename = [
        'pulse',
        name?.replace(/^pulse\./, '').replace(/[^\w-]+/g, '-'),
        name ? cards[0].period : (new URLSearchParams(window.location.search).get('period') ?? '1_hour'),
        exportedAt.replace(/[-:Z]/g, '').replace('T', '-'),
    ].filter(Boolean).join('-')

    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob(
        [JSON.stringify({ exported_at: exportedAt, cards }, null, 2)],
        { type: 'application/json' }
    ))
    link.download = `${filename}.json`
    link.click()
    setTimeout(() => URL.revokeObjectURL(link.href))
}
</script>
@endif

<button
    type="button"
    title="{{ $all ? 'Download all metrics' : 'Download metrics' }}"
    {{ $attributes->merge(['class' => 'block p-1 rounded hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400 dark:text-gray-600 hover:text-gray-500 focus:text-gray-500 dark:hover:text-gray-500 dark:focus:text-gray-500']) }}
    x-data="{ downloading: false }"
    :class="downloading && 'animate-pulse'"
    :disabled="downloading"
    @if ($all)
        @click="downloading = true; downloadMetrics(Livewire.all().filter(({ snapshot }) => snapshot.memo.exportsMetrics)).finally(() => downloading = false)"
    @else
        @click="downloading = true; downloadMetrics([$wire.__instance], $wire.__instance.name).finally(() => downloading = false)"
    @endif
>
    <x-pulse::icons.arrow-down-tray class="w-5 h-5" />
</button>
