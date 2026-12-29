@foreach($filterOptions as $property => $filter)
    @php
        $selectedCount = count($this->{$property});
        $hasCounts = array_key_exists($property, $facetCounts);
    @endphp
    <flux:dropdown wire:key="filter-{{ $property }}">
        <flux:button size="sm" icon:trailing="chevron-down" :variant="$selectedCount > 0 ? 'primary' : 'outline'">
            {{ $filter['label'] }}{{ $selectedCount > 0 ? " ({$selectedCount})" : '' }}
        </flux:button>
        <flux:menu class="max-h-80 overflow-y-auto">
            <flux:menu.checkbox.group wire:model.live="{{ $property }}">
                @foreach($filter['options'] as $value => $label)
                    @php
                        $matchCount = $facetCounts[$property][(string) $value] ?? 0;
                        $isSelected = in_array((string) $value, array_map('strval', $this->{$property}), true);
                    @endphp
                    <flux:menu.checkbox
                        wire:key="filter-{{ $property }}-{{ $value }}"
                        value="{{ $value }}"
                        keep-open
                        :disabled="$disableEmptyOptions && $hasCounts && $matchCount === 0 && ! $isSelected"
                    >{{ $label }}{{ $hasCounts ? " ({$matchCount})" : '' }}</flux:menu.checkbox>
                @endforeach
            </flux:menu.checkbox.group>
        </flux:menu>
    </flux:dropdown>
@endforeach
@if($activeFilterCount > 0)
    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters" :loading="false">Clear filters</flux:button>
@endif
<div wire:loading.flex wire:target="q, years, colors, sizes, ownership, clearFilters, applySuggestion" role="status" class="items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
    <flux:icon.loading class="size-4" />
    Updating results…
</div>
