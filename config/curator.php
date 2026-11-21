<?php

declare(strict_types=1);

return [
    'curation_formats' => Awcodes\Curator\Enums\CurationFormats::toArray(),
    'curation_max_dimension' => 8192,
    'default_disk' => env('CURATOR_DEFAULT_DISK', env('FILESYSTEM_DISK', 'public')),
    'default_directory' => null,
    'default_visibility' => 'public',
    'features' => [
        'curations' => true,
        'file_swap' => true,
        'directory_restriction' => false,
        'preserve_file_names' => false,
        'tenancy' => [
            'enabled' => false,
            'relationship_name' => null,
        ],
    ],
    'glide_token' => env('CURATOR_GLIDE_TOKEN'),
    'model' => Awcodes\Curator\Models\Media::class,
    'path_generator' => App\Support\MonthPathGenerator::class,
    'resource' => [
        'label' => 'image',
        'plural_label' => 'Media library',
        'default_layout' => 'grid',
        'navigation' => [
            'group' => 'Website',
            'icon' => 'heroicon-o-photo',
            'sort' => 0,
            'should_register' => true,
            'should_show_badge' => false,
        ],
        'resource' => Awcodes\Curator\Resources\Media\MediaResource::class,
        'pages' => [
            'create' => Awcodes\Curator\Resources\Media\Pages\CreateMedia::class,
            'edit' => Awcodes\Curator\Resources\Media\Pages\EditMedia::class,
            'index' => App\Filament\Curator\ListMedia::class,
        ],
        'schemas' => [
            'form' => App\Filament\Curator\MediaForm::class,
        ],
        'tables' => [
            'table' => App\Filament\Curator\MediaTable::class,
        ],
    ],
    'temporary_url_expiration' => 5,
    'url_provider' => Awcodes\Curator\Providers\GlideUrlProvider::class,
];
