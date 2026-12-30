@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2">
    <div class="space-y-2">
        <flux:heading size="xl" class="text-slate-900 dark:text-white">{{ $title }}</flux:heading>
        <flux:subheading class="!text-slate-600 dark:!text-slate-300">{{ $description }}</flux:subheading>
    </div>
</div>
