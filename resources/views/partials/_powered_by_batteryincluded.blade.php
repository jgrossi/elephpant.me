@if(config('batteryincluded.driver') === 'batteryincluded')
    <a
        href="https://batteryincluded.ai?utm_source=elephpant.me"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-2 text-xs text-zinc-600 opacity-80 transition hover:opacity-100 dark:text-zinc-400"
    >
        <span>Search powered by</span>
        <span class="inline-flex rounded-md bg-zinc-900 px-2 py-1 dark:bg-transparent dark:p-0">
            <img src="{{ asset('img/batteryincluded-logo.webp') }}" alt="BatteryIncluded" width="77" height="18" loading="lazy" class="h-[18px] w-auto">
        </span>
    </a>
@endif
