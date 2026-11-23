@php
    /** @var \Awcodes\Curator\Models\Media $record */
    $record = $getRecord();
    $isImage = str_starts_with((string) $record->type, 'image');
    $isVideo = curator()->isVideo($record->ext) || str_starts_with((string) $record->type, 'video');
    $size = $record->size ? \Awcodes\Curator\Facades\Curator::sizeForHumans($record->size) : null;
@endphp

<div class="ath-modal-preview">
    @if (($total ?? 0) > 1)
        <div class="ath-modal-nav">
            <button type="button" @disabled(! $prev) wire:click="goToMedia('{{ $prev }}')">&larr; Previous</button>
            <span>{{ $position }} of {{ $total }}</span>
            <button type="button" @disabled(! $next) wire:click="goToMedia('{{ $next }}')">Next &rarr;</button>
        </div>
    @endif

    <div class="ath-modal-img">
        @if ($isImage)
            <img src="{{ $record->largeUrl ?: $record->url }}" alt="{{ $record->alt }}">
        @elseif ($isVideo)
            <video src="{{ $record->url }}" controls preload="metadata" playsinline></video>
        @else
            <div class="ath-file-icon">{{ strtoupper($record->ext) }}</div>
        @endif
    </div>

    <dl class="ath-modal-facts">
        <div><dt>File name</dt><dd>{{ $record->name }}.{{ $record->ext }}</dd></div>
        <div><dt>Uploaded</dt><dd>{{ $record->created_at?->format('M j, Y') }}</dd></div>
        <div><dt>Type</dt><dd>{{ $record->type }}</dd></div>
        @if ($size)<div><dt>File size</dt><dd>{{ $size }}</dd></div>@endif
        @if ($record->width)<div><dt>Dimensions</dt><dd>{{ $record->width }} × {{ $record->height }} px</dd></div>@endif
    </dl>

    <div class="ath-modal-url" x-data="{ copied: false }">
        <label>File URL</label>
        <div>
            <input type="text" readonly disabled value="{{ $record->url }}">
            <button type="button" x-on:click="navigator.clipboard.writeText(@js($record->url)); copied = true; setTimeout(() => copied = false, 1800)">
                <span x-show="!copied">Copy URL</span><span x-show="copied" x-cloak>Copied</span>
            </button>
        </div>
    </div>
</div>
