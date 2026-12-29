<div class="space-y-4" aria-hidden="true">
    <flux:skeleton class="h-6 w-64 rounded-lg" animate="shimmer" />
    <flux:skeleton.group animate="shimmer">
        <div class="flex gap-4 overflow-hidden">
            @foreach(range(1, 6) as $i)
                <flux:skeleton class="h-56 w-40 shrink-0 rounded-lg" />
            @endforeach
        </div>
    </flux:skeleton.group>
</div>
