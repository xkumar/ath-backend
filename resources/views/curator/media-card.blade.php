@php
    $record = $getRecord();
    $livewire = $getLivewire();
    $selecting = (bool) ($livewire->selecting ?? false);
    $isImage = ! curator()->isSvg($record->ext) && str_starts_with((string) $record->type, 'image');
    $label = $record->title ?: $record->pretty_name;
    $size = $record->width ? $record->width . '×' . $record->height : strtoupper($record->ext);
@endphp

@if ($selecting)
    {{-- selecting: a click picks or un-picks the image --}}
    <div
        class="ath-media-card"
        role="checkbox"
        tabindex="0"
        x-on:click="toggleSelectedRecord({{ \Illuminate\Support\Js::from((string) $record->id) }})"
        x-on:keydown.space.prevent="toggleSelectedRecord({{ \Illuminate\Support\Js::from((string) $record->id) }})"
    >
@else
    {{-- normal: a click opens the details pop-up for this image --}}
    <button type="button" class="ath-media-card" wire:click="mountTableAction('edit', '{{ $record->id }}')" title="Open {{ $label }}">
@endif
        @if ($isImage || curator()->isSvg($record->ext))
            <img src="{{ $record->mediumUrl ?: $record->url }}" alt="{{ $record->alt }}" loading="lazy" decoding="async">
        @else
            <div class="ath-file-icon">{{ strtoupper($record->ext) }}</div>
        @endif
        <div class="ath-media-meta"><b>{{ \Illuminate\Support\Str::limit($label, 32) }}</b> &middot; {{ $size }}</div>
@if ($selecting)
    </div>
@else
    </button>
@endif
