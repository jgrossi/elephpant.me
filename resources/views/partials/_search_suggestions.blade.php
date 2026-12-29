@if($suggestions !== [] || $similarQueries !== [])
    <div class="flex flex-wrap items-center gap-2 -mt-3 mb-6" aria-live="polite">
        <flux:text class="text-sm text-zinc-600 dark:text-zinc-400">{{ $similarQueries !== [] ? 'Did you mean:' : 'Suggestions:' }}</flux:text>
        @foreach($suggestions as $suggestion)
            <flux:button
                type="button"
                size="xs"
                variant="filled"
                wire:key="suggestion-{{ $suggestion['value'] }}"
                wire:click="applySuggestion({{ \Illuminate\Support\Js::from($suggestion['value']) }})"
                :loading="false"
                class="[&_mark]:bg-transparent [&_mark]:font-semibold [&_mark]:text-inherit"
            >{!! $suggestion['highlighted'] !!}</flux:button>
        @endforeach
        @foreach($similarQueries as $similarQuery)
            <flux:button
                type="button"
                size="xs"
                variant="filled"
                wire:key="similar-{{ $similarQuery }}"
                wire:click="applySuggestion({{ \Illuminate\Support\Js::from($similarQuery) }})"
                :loading="false"
            >{{ $similarQuery }}</flux:button>
        @endforeach
    </div>
@endif
