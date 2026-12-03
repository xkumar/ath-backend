{{-- Lists (trips, posts): the title with its View and Edit links under it --}}
@php
    $record = $getRecord();
    $edit = \Filament\Facades\Filament::getModelResource($record)::getUrl('edit', ['record' => $record]);
    $site = rtrim(config('app.frontend_url'), '/').$record->getMenuUrl();
@endphp
<div class="ath-title-cell fi-ta-text">
    <a class="ath-title" href="{{ $edit }}">{{ $record->title }}</a>
    <div class="ath-title-links">
        <x-filament::link :href="$site" target="_blank" rel="noopener" icon="heroicon-m-eye" color="gray" size="sm"
            :title="$record->status !== 'published' ? 'Opens the site page. It is not published yet, so the site may show &quot;not found&quot;.' : 'Open this page on the website'">View</x-filament::link>
        <x-filament::link :href="$edit" icon="heroicon-m-pencil-square" size="sm">Edit</x-filament::link>
    </div>
</div>
