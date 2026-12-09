@props([
    'isExisting' => false,
    'fileName' => '',
])

@if ($isExisting)
    <div class="p-3 bg-amber-500/10 border border-amber-500/30 rounded-lg text-amber-700 dark:text-amber-300 text-sm">
        {{ __('art::ui.wizard.updating_existing', ['filename' => $fileName]) }}
    </div>
@else
    <div class="p-3 bg-primary-500/10 border border-primary-500/30 rounded-lg text-primary-700 dark:text-primary-300 text-sm">
        {{ __('art::ui.wizard.creating_new', ['filename' => $fileName]) }}
    </div>
@endif
