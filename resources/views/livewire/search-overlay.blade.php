<div
    class="relative"
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape="open = false"
    x-on:keydown.meta.k.document.prevent="$el.querySelector('input').focus()"
    x-on:keydown.ctrl.k.document.prevent="$el.querySelector('input').focus()"
>
    <form wire:submit="showAllResults" role="search">
        <flux:input
            type="search"
            size="sm"
            icon="magnifying-glass"
            wire:model.live.debounce.250ms="q"
            x-on:focus="open = true"
            x-on:input="open = true"
            placeholder="Search for ElePHPants"
            aria-label="Search for ElePHPants"
            aria-keyshortcuts="Meta+K Control+K"
            autocomplete="off"
            class="w-40 sm:w-64"
        />
    </form>

    <div
        x-show="open && $wire.q.trim().length >= 2"
        x-transition.opacity
        style="display: none"
        @class([
            'absolute right-0 top-full z-50 mt-2 max-h-[calc(100dvh-5rem)] overflow-y-auto rounded-xl border border-zinc-200 bg-white p-4 shadow-lg dark:border-zinc-700 dark:bg-zinc-900',
            'w-[min(28rem,calc(100vw-2rem))]',
            'lg:w-[min(60rem,calc(100vw-2rem))]' => $hasTwoColumns,
        ])
    >
        <div
            wire:loading.class="opacity-50"
            wire:target="q, applySuggestion"
            class="space-y-4 transition-opacity"
            aria-live="polite"
        >
            <div class="[&>div]:m-0">
                @include('partials._search_suggestions')
            </div>

            <div @class(['grid gap-x-8 gap-y-4', 'lg:grid-cols-2' => $hasTwoColumns])>
            @if($results->isNotEmpty())
                <div class="space-y-4">
                <flux:heading size="sm" class="text-zinc-600 dark:text-zinc-400">ElePHPants</flux:heading>
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach($results as $elephpant)
                        <li wire:key="search-result-{{ $elephpant->id }}">
                            <a
                                href="{{ route('elephpants.index', ['q' => $elephpant->name]) }}"
                                wire:navigate
                                class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-accent"
                            >
                                <x-elephpant-image :elephpant="$elephpant" class="size-12 shrink-0 rounded-md object-cover" />
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-zinc-800 dark:text-white">{{ $elephpant->formattedName() }}</span>
                                    <span class="block truncate text-sm text-zinc-600 dark:text-zinc-400">{{ $elephpant->sponsor }} · {{ $elephpant->year }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <div class="flex items-center justify-between gap-3">
                    <flux:text class="text-sm">Showing {{ $results->count() }} of {{ $totalResults }}</flux:text>
                    <flux:button size="sm" variant="primary" wire:click="showAllResults">Show all results</flux:button>
                </div>
                </div>
            @endif

            @if($traders->isNotEmpty() || $collectors->isNotEmpty())
            <div class="space-y-4">
            @if($traders->isNotEmpty())
                <flux:heading size="sm" class="text-zinc-600 dark:text-zinc-400">Traders with a double for you</flux:heading>
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach($traders as $trader)
                        <li wire:key="search-trader-{{ $trader->id }}">
                            <a
                                href="{{ route('herds.show', ['username' => $trader->username]) }}"
                                wire:navigate
                                class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-accent"
                            >
                                <flux:avatar size="sm" name="{{ $trader->name }}" color="auto" :color:seed="$trader->id" class="shrink-0" />
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-zinc-800 dark:text-white">{{ $trader->name }}</span>
                                    <span class="block truncate text-sm text-zinc-600 dark:text-zinc-400">Can give: {{ $trader->elephpantsToTrade->map->formattedName()->join(', ') }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <div class="flex justify-end">
                    <flux:button size="sm" variant="ghost" icon:trailing="arrow-right" href="{{ route('trades.index', ['q' => trim($q)]) }}" wire:navigate>Open Trade Area</flux:button>
                </div>
            @endif

            @if($collectors->isNotEmpty())
                <flux:heading size="sm" class="text-zinc-600 dark:text-zinc-400">Collectors</flux:heading>
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach($collectors as $collector)
                        <li wire:key="search-collector-{{ $collector->id }}">
                            <a
                                href="{{ route('herds.show', ['username' => $collector->username]) }}"
                                wire:navigate
                                class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-accent"
                            >
                                <flux:avatar size="sm" name="{{ $collector->name }}" color="auto" :color:seed="$collector->id" class="shrink-0" />
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-zinc-800 dark:text-white">{{ $collector->name }}</span>
                                    <span class="block truncate text-sm text-zinc-600 dark:text-zinc-400">{{ '@'.$collector->username }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            </div>
            @endif
            </div>

            @if($isSearching && $results->isEmpty() && $collectors->isEmpty())
                <flux:text>Nothing matches your search.</flux:text>
            @endif

            <div class="flex justify-end">@include('partials._powered_by_batteryincluded')</div>
        </div>
    </div>
</div>
