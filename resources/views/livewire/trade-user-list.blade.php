<div>
    <div class="space-y-3 mb-6">
        <div class="flex flex-wrap items-center gap-2">
            <flux:input
                type="search"
                icon="magnifying-glass"
                wire:model.live.debounce.300ms="q"
                placeholder="Search traders or ElePHPants"
                aria-label="Search traders or ElePHPants"
                class="w-full sm:w-72 sm:flex-none"
            />
            <flux:select wire:model.live="country" id="country" class="min-w-[200px] max-w-[280px]">
                <option value="">-- All Traders --</option>
                @foreach($this->countryOptions as $code => $current)
                    <option value="{{ $code }}" wire:key="country-{{ $code }}">{{ $current['name'] ?? '' }}{{ isset($current['traders']) ? ' ('.$current['traders'].')' : '' }}</option>
                @endforeach
            </flux:select>
            <div wire:loading.flex wire:target="q, country, clearSearch" role="status" class="items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                <flux:icon.loading class="size-4" />
                Updating results…
            </div>
            <div class="ml-auto">@include('partials._powered_by_batteryincluded')</div>
        </div>
        @if($country && !isset($this->countries[$country]))
            <flux:callout variant="danger">This country is not in our records.</flux:callout>
        @endif
    </div>

    @if($this->users === null)
        <flux:callout variant="info">You don't have any double elePHPant to trade yet.</flux:callout>
    @elseif($this->users->count() === 0)
        @if($this->isSearching())
            <flux:callout
                variant="info"
                heading="No traders match your search."
                text="Nobody you can trade with has that name or a matching elePHPant to give."
            />
            <flux:button size="sm" wire:click="clearSearch" class="mt-3">Clear search</flux:button>
        @else
            <flux:callout variant="info">No users found that can trade with you.</flux:callout>
        @endif
    @else
        <flux:callout variant="info" icon="information-circle" heading="Found {{ $this->userCount }} {{ \Illuminate\Support\Str::plural('user', $this->userCount) }} that can trade with you." class="mb-4" />
        <div class="flex justify-end mt-4 mb-4">
            {{ $this->users->links() }}
        </div>
        <div class="space-y-4">
            @foreach($this->users as $user)
                <flux:card class="space-y-0">
                    <div class="px-4 py-3 border-b border-zinc-200 dark:border-zinc-700">
                        @include('trade._user', ['user' => $user, 'countries' => $this->countries])
                    </div>
                    <div class="p-4">
                        @include('trade._possible_deal', ['user' => $user, 'highlightedElephpantIds' => $this->matchingElephpantIds])
                    </div>
                </flux:card>
            @endforeach
        </div>
        <div class="flex justify-end mt-6">
            {{ $this->users->links() }}
        </div>
    @endif
</div>
