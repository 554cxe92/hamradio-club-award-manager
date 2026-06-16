---
name: laravel-ui
description: Laravel frontend and UI development using Blade templates, Livewire, Alpine.js, Tailwind CSS, responsive design, forms, tables, modals, and accessibility best practices
---

## What I do

- Build Blade templates with layouts, components, and slots
- Create Livewire components for interactive UIs without full page reloads
- Use Alpine.js for lightweight client-side interactivity
- Style with Tailwind CSS following utility-first patterns
- Build responsive data tables with sorting, filtering, and pagination
- Create accessible forms with validation feedback
- Design dashboard layouts, navigation, and sidebar patterns
- Implement modals, toasts, dropdowns, and tab interfaces

## Stack

- **Blade** — server-side templating with components
- **Livewire** — reactive components without writing JavaScript APIs
- **Alpine.js** — lightweight JS for toggles, dropdowns, modals
- **Tailwind CSS** — utility-first CSS framework
- **Vite** — asset bundling

## Conventions

- Use Blade components (`<x-button>`) over `@include` for reusable UI
- Keep Livewire components focused — one responsibility per component
- Use Tailwind's responsive prefixes consistently (sm:, md:, lg:, xl:)
- Follow accessibility: proper labels, ARIA attributes, keyboard navigation
- Use `wire:loading` states for user feedback during Livewire actions
- Dark mode support with Tailwind's `dark:` prefix where applicable

## Patterns

### Blade layout with navigation
```blade
{{-- resources/views/layouts/app.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-gray-100 dark:bg-gray-900 min-h-screen">
    <x-navigation />
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
```

### Livewire data table with search and sort
```php
class QsoTable extends Component
{
    public string $search = '';
    public string $sortField = 'qso_date';
    public string $sortDirection = 'desc';
    public string $bandFilter = '';

    public function sortBy(string $field): void
    {
        $this->sortDirection = $this->sortField === $field
            ? ($this->sortDirection === 'asc' ? 'desc' : 'asc')
            : 'asc';
        $this->sortField = $field;
    }

    public function render(): View
    {
        $qsos = Qso::query()
            ->when($this->search, fn ($q) =>
                $q->where('callsign', 'like', "%{$this->search}%"))
            ->when($this->bandFilter, fn ($q) =>
                $q->where('band', $this->bandFilter))
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(25);

        return view('livewire.qso-table', compact('qsos'));
    }
}
```

### Reusable Blade component
```blade
{{-- resources/views/components/band-badge.blade.php --}}
@props(['band'])

@php
$colors = [
    '160M' => 'bg-red-100 text-red-800',
    '80M'  => 'bg-orange-100 text-orange-800',
    '40M'  => 'bg-yellow-100 text-yellow-800',
    '20M'  => 'bg-green-100 text-green-800',
    '15M'  => 'bg-blue-100 text-blue-800',
    '10M'  => 'bg-purple-100 text-purple-800',
];
@endphp

<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $colors[$band] ?? 'bg-gray-100 text-gray-800' }}">
    {{ $band }}
</span>
```

### Alpine.js modal
```blade
<div x-data="{ open: false }">
    <button @click="open = true" class="btn btn-primary">Import ADIF</button>

    <div x-show="open" x-cloak
         x-transition
         @keydown.escape.window="open = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
        <div @click.outside="open = false"
             class="bg-white dark:bg-gray-800 rounded-lg shadow-xl p-6 max-w-lg w-full mx-4">
            <h2 class="text-lg font-semibold mb-4">Import ADIF File</h2>
            <livewire:adif-import-form />
            <button @click="open = false" class="mt-4 text-sm text-gray-500">Cancel</button>
        </div>
    </div>
</div>
```

### Form with validation feedback
```blade
<form wire:submit="save">
    <div class="space-y-4">
        <div>
            <label for="callsign" class="block text-sm font-medium">Callsign</label>
            <input wire:model="callsign" type="text" id="callsign"
                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm
                          focus:border-indigo-500 focus:ring-indigo-500
                          @error('callsign') border-red-500 @enderror"
                   placeholder="e.g. HB9VC">
            @error('callsign')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
            <span wire:loading.remove>Save</span>
            <span wire:loading>Saving...</span>
        </button>
    </div>
</form>
```
