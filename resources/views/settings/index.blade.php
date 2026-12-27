@extends('layouts.app')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 py-6 md:py-8 mb-6 md:mb-8">
            <div>
                <flux:heading size="xl" level="1">{{ __('Settings') }}</flux:heading>
                <flux:text class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Choose how the site works for you.</flux:text>
            </div>
        </div>

        {{-- Theme --}}
        <div class="flex flex-col sm:flex-row sm:gap-12 gap-6">
            <div class="sm:w-48 shrink-0">
                <flux:heading size="lg" class="text-zinc-900 dark:text-zinc-100">{{ __('Theme') }}</flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">System follows your device. Saved in this browser only.</flux:text>
            </div>
            <div class="flex-1 min-w-0">
                <flux:radio.group x-data x-model="$flux.appearance" variant="segmented" class="max-w-md" aria-label="{{ __('Theme') }}">
                    <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
                    <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
                    <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
                </flux:radio.group>
            </div>
        </div>
    </div>
@endsection
