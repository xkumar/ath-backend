<?php

namespace App\Filament\Resources\Posts\Schemas;

use App\Support\SlugRule;
use Filament\Forms\Components\{DateTimePicker, FileUpload, KeyValue, Repeater, RichEditor, Select, Textarea, TextInput, Toggle};
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->columnSpanFull()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
            \Filament\Schemas\Components\Text::make(function (\Filament\Schemas\Components\Utilities\Get $get) {
                $url = rtrim(config('app.frontend_url'), '/').'/'.($get('slug') ?: 'your-post').'/';

                return new \Illuminate\Support\HtmlString('Live link: <a href="'.e($url).'" target="_blank" rel="noopener" style="text-decoration:underline;color:var(--primary-600)">'.e($url).'</a>');
            })->color('gray')->columnSpanFull(),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->rule(fn ($record) => SlugRule::for('post', $record?->id))->live(onBlur: true),
            Select::make('categories')->label('Categories')->relationship('categories', 'name')->multiple()->preload()->columnSpanFull()
                ->helperText('The article is listed on the page of each category. The first one is its main category, shown on the article card.')
                ->loadStateFromRelationshipsUsing(fn (Select $component, ?\App\Models\Post $record) => $component->state($record ? collect([$record->post_category_id])->merge($record->categories()->orderBy('post_post_category.id')->pluck('post_categories.id'))->filter()->unique()->map(fn ($i) => (string) $i)->values()->all() : []))
                ->saveRelationshipsUsing(function (?\App\Models\Post $record, $state) {
                    $ids = array_values(array_unique(array_map('intval', (array) $state)));
                    $record?->categories()->detach();
                    foreach ($ids as $id) {
                        $record?->categories()->attach($id);   // one by one, so the order of choosing is kept
                    }
                    $record?->update(['post_category_id' => $ids[0] ?? null]);
                }),
            Select::make('author_id')->relationship('author', 'name', fn ($query) => $query->where('is_active', true)->orderBy('sort'))->preload()->searchable()->label('Author')->placeholder('No author')
                ->helperText('Shown under the title with a photo, and in a box at the end with a short bio. Authors are managed in Website > Authors.'),
            \Filament\Forms\Components\TagsInput::make('tags')->helperText('Shown as chips above the title. Press Enter after each tag.'),
            \Awcodes\Curator\Components\Forms\CuratorPicker::make('featured_media_id')->label('Featured image')->helperText('The cover of the post, shown 3:1 (for example 2400 x 800 pixels). It is cropped from the centre.'),
            Textarea::make('excerpt')->rows(3)->columnSpanFull(),
            RichEditor::make('body')->columnSpanFull()->minHeight('30rem')
                ->afterStateHydrated(fn ($component, $state) => is_string($state) ? $component->state(\App\Support\PostBody::forEditor($state)) : null)   // a loose picture and caption are put in a paragraph, so the caption can be edited
                // images come from the media library (Curator): the photo button opens it, with upload and search
                ->plugins([\Awcodes\Curator\Components\Forms\RichEditor\AttachCuratorMediaPlugin::make()])
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'link', 'clearFormatting'],
                    ['paragraph', 'h2', 'h3', 'h4'],
                    ['alignStart', 'alignCenter', 'alignEnd'],
                    ['blockquote', 'bulletList', 'orderedList', 'horizontalRule', 'codeBlock'],
                    ['table', 'attachCuratorMedia'],
                    ['undo', 'redo'],
                ])
                ->helperText('Use Heading 2 for the sections of the article (they become the table of contents) and Heading 3 for the parts inside them. The photo button opens the media library.'),
            Select::make('trips')->relationship('trips','title')->multiple()->preload()->label('Linked trips')->columnSpanFull(),
            TextInput::make('faqs_title')->label('FAQs section title')->maxLength(160)->placeholder('Frequently asked questions')->helperText('The heading above the questions. Leave empty to show "Frequently asked questions".')->columnSpanFull(),
            Repeater::make('faqs')->label('FAQs (optional)')->columnSpanFull()->defaultItems(0)->addActionLabel('Add a question')->reorderable()->collapsible()->maxItems(15)
                ->itemLabel(fn (array $state) => $state['question'] ?? null)
                ->helperText('Shown as questions and answers at the end of the post, and sent to search engines as FAQ markup. Keep them short and genuinely useful.')
                ->schema([TextInput::make('question')->required()->maxLength(200), RichEditor::make('answer')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')]),

            Select::make('status')->options(['draft'=>'Draft','published'=>'Published'])->required()->default('draft')->live()
                ->afterStateUpdated(fn ($state, $get, $set) => $state === 'published' && blank($get('published_at')) ? $set('published_at', now()->toDateTimeString()) : null),   // publishing fills in the moment of publishing
            DateTimePicker::make('published_at')->native(false)->helperText('Filled in with the time of publishing when the status becomes Published. Set a later time to schedule the post.'),
            \App\Filament\Support\Seo::title('seo.title'),
            \App\Filament\Support\Seo::description('seo.description', 2)
        ]);
    }
}
