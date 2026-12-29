@props(['widget' => null, 'label' => 'Export'])

@php
    $exportUrl = $widget
        ? route('pulse.export.widget', ['widget' => $widget])
        : route('pulse.export');

    $defaultPlacement = $widget ? 'start' : 'end';
@endphp

<div
    class="relative shrink-0"
    x-data="{
        menu: false,
        copying: false,
        copied: false,
        placement: @js($defaultPlacement),
        exportUrl: @js($exportUrl),
        toggleMenu() {
            this.menu = ! this.menu

            if (! this.menu) {
                return
            }

            this.placement = @js($defaultPlacement)

            this.$nextTick(() => this.adjustPlacement())
        },
        adjustPlacement() {
            const menu = this.$refs.menu

            if (! menu) {
                return
            }

            const rect = menu.getBoundingClientRect()

            if (rect.left < 8) {
                this.placement = 'start'
            } else if (rect.right > window.innerWidth - 8) {
                this.placement = 'end'
            }
        },
        queryString() {
            return window.location.search || '';
        },
        downloadUrl() {
            const params = new URLSearchParams(window.location.search);
            params.set('download', '1');
            const query = params.toString();
            return this.exportUrl + (query ? '?' + query : '');
        },
        async copyJson() {
            this.copying = true;
            this.copied = false;
            try {
                const response = await fetch(this.exportUrl + this.queryString(), {
                    headers: { Accept: 'application/json' },
                });
                if (! response.ok) {
                    throw new Error('Export failed');
                }
                const text = await response.text();
                await navigator.clipboard.writeText(text);
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            } catch (e) {
                alert('Unable to copy JSON. Try downloading instead.');
            } finally {
                this.copying = false;
                this.menu = false;
            }
        },
    }"
    @click.outside="menu = false"
>
    <button
        type="button"
        class="block p-1 rounded hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400 dark:text-gray-600 hover:text-gray-500 dark:hover:text-gray-500"
        :title="@js($label)"
        @click.stop="toggleMenu()"
    >
        <x-pulse::icons.arrow-down-tray class="w-5 h-5" />
    </button>

    <div
        x-show="menu"
        x-ref="menu"
        class="z-50 absolute mt-1 bg-white dark:bg-gray-800 rounded-md ring-1 ring-gray-900/5 dark:ring-gray-700 shadow-xl flex flex-col overflow-hidden min-w-[10rem]"
        :class="placement === 'end' ? 'right-0 origin-top-right' : 'left-0 origin-top-left'"
        style="display: none;"
    >
        <button
            type="button"
            class="flex items-center px-4 py-2 gap-3 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 whitespace-nowrap"
            @click="menu = false; window.location.href = downloadUrl()"
        >
            <x-pulse::icons.arrow-down-tray class="w-4 h-4 shrink-0" />
            Download JSON
        </button>
        <button
            type="button"
            class="flex items-center px-4 py-2 gap-3 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 whitespace-nowrap disabled:opacity-50"
            :disabled="copying"
            @click="copyJson()"
        >
            <x-pulse::icons.clipboard class="w-4 h-4 shrink-0" />
            <span x-text="copied ? 'Copied!' : (copying ? 'Copying…' : 'Copy JSON')"></span>
        </button>
    </div>
</div>