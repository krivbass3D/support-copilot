@props(['brands', 'genres', 'priceRanges', 'sorts', 'hasFilters'])
@php
    $priceLabels = [
        'under-20' => __('under €20'),
        '20-40' => __('€20 – €40'),
        '40-60' => __('€40 – €60'),
        'over-60' => __('over €60'),
    ];
    $sortLabels = [
        'position' => __('Recommended'),
        'newest' => __('Newest'),
        'price_asc' => __('Price: low to high'),
        'price_desc' => __('Price: high to low'),
        'name' => __('Name'),
    ];
    $field = 'w-full rounded-lg border border-stone-300 bg-white px-2.5 py-1.5 text-sm focus:border-teal-600 focus:outline-none';
@endphp
<form class="space-y-4 text-sm" wire:submit.prevent aria-label="{{ __('Filter products') }}">
    <div>
        <label for="filter-sort" class="mb-1 block font-medium">{{ __('Sort by') }}</label>
        <select id="filter-sort" wire:model.live="sort" class="{{ $field }}">
            @foreach ($sorts as $sort)
                <option value="{{ $sort }}">{{ $sortLabels[$sort] ?? $sort }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="filter-brand" class="mb-1 block font-medium">{{ __('Brand') }}</label>
        <select id="filter-brand" wire:model.live="brand" class="{{ $field }}">
            <option value="">{{ __('All brands') }}</option>
            @foreach ($brands as $brand)
                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="filter-genre" class="mb-1 block font-medium">{{ __('Genre') }}</label>
        <select id="filter-genre" wire:model.live="genre" class="{{ $field }}">
            <option value="">{{ __('All genres') }}</option>
            @foreach ($genres as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <fieldset>
        <legend class="mb-1 font-medium">{{ __('Price') }}</legend>
        <div class="space-y-1">
            <label class="flex items-center gap-2"><input type="radio" value="" wire:model.live="price" class="accent-teal-700"> {{ __('Any price') }}</label>
            @foreach ($priceRanges as $range)
                <label class="flex items-center gap-2"><input type="radio" value="{{ $range }}" wire:model.live="price" class="accent-teal-700"> {{ $priceLabels[$range] ?? $range }}</label>
            @endforeach
        </div>
    </fieldset>
    <label class="flex items-center gap-2 font-medium">
        <input type="checkbox" wire:model.live="inStock" class="accent-teal-700"> {{ __('In stock only') }}
    </label>
    @if ($hasFilters)
        <button type="button" wire:click="resetFilters" class="text-teal-800 underline">{{ __('Reset filters') }}</button>
    @endif
</form>
