<div>
    @if($slides->isNotEmpty())
        <section class="space-y-4" aria-labelledby="missing-elephpants-heading" x-data>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <flux:heading size="lg" id="missing-elephpants-heading">ElePHPants you don't have yet</flux:heading>
                    <flux:text class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $missingCount }} still missing in your herd.
                        @if($canTrade)
                            The ones most collectors could trade with you come first.
                        @else
                            The ones most collectors have a double of come first.
                        @endif
                    </flux:text>
                </div>
                <div class="flex items-center gap-2">
                    @include('partials._powered_by_batteryincluded')
                    <flux:button size="sm" icon="chevron-left" aria-label="Previous elePHPants" x-on:click="$refs.track.scrollBy({ left: -$refs.track.clientWidth * 0.8, behavior: 'smooth' })" />
                    <flux:button size="sm" icon="chevron-right" aria-label="Next elePHPants" x-on:click="$refs.track.scrollBy({ left: $refs.track.clientWidth * 0.8, behavior: 'smooth' })" />
                </div>
            </div>

            <ul x-ref="track" class="flex snap-x snap-mandatory gap-4 overflow-x-auto pb-2" tabindex="0" aria-label="ElePHPants you don't have yet">
                @foreach($slides as $elephpant)
                    @php $giverCount = $givers[$elephpant->id] ?? 0; @endphp
                    <li class="w-40 shrink-0 snap-start" wire:key="missing-elephpant-{{ $elephpant->id }}">
                        <flux:card class="flex h-full flex-col p-0">
                            <x-elephpant-image :elephpant="$elephpant" class="aspect-square w-full rounded-t-lg object-cover" />
                            <div class="flex flex-1 flex-col gap-2 p-3">
                                <div>
                                    <flux:heading size="sm" class="truncate" title="{{ $elephpant->formattedName() }}">{{ $elephpant->formattedName() }}</flux:heading>
                                    <flux:text class="text-xs">{{ $elephpant->year }}</flux:text>
                                </div>
                                <div class="mt-auto">
                                    @if($giverCount > 0 && $canTrade)
                                        <flux:button size="xs" variant="primary" href="{{ route('trades.senders', ['elephpantId' => $elephpant->id]) }}" wire:navigate>
                                            {{ $giverCount }} {{ \Illuminate\Support\Str::plural('trader', $giverCount) }}
                                        </flux:button>
                                    @elseif($giverCount > 0)
                                        <flux:badge size="sm" color="purple">{{ $giverCount }} with a double</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">No double yet</flux:badge>
                                    @endif
                                </div>
                            </div>
                        </flux:card>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
