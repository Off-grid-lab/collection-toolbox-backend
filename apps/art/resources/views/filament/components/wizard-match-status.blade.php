@props([
    'isExisting' => false,
    'fileName' => '',
])

@if ($isExisting)
    <div class="p-3 bg-amber-500/10 border border-amber-500/30 rounded-lg text-amber-700 dark:text-amber-300 font-medium text-sm space-y-1">
        <div>{{ __('art::ui.wizard.updating_existing', ['filename' => $fileName]) }}</div>
        <div class="text-xs text-amber-600 dark:text-amber-400 font-normal">{{ __('art::ui.wizard.settings_prefilled') }}</div>
    </div>
@else
    <div class="p-3 bg-primary-500/10 border border-primary-500/30 rounded-lg text-primary-700 dark:text-primary-300 font-medium text-sm space-y-1">
        <div>{{ __('art::ui.wizard.creating_new', ['filename' => $fileName]) }}</div>
        <div class="text-xs text-primary-600 dark:text-primary-400 font-normal">{{ __('art::ui.wizard.settings_new') }}</div>
    </div>
@endif
