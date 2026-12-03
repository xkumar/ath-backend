<?php

namespace App\Filament\Resources\VideoReviews;

use App\Filament\Resources\VideoReviews\Pages\ManageVideoReviews;
use App\Models\VideoReview;
use BackedEnum;
use UnitEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VideoReviewResource extends Resource
{
    protected static ?string $model = VideoReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static string|UnitEnum|null $navigationGroup = 'Reviews & Trust';

    protected static ?int $navigationSort = 2;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('title')->required(),
            \Filament\Forms\Components\TextInput::make('youtube_url')->label('YouTube URL')->url()->required(),
            \Awcodes\Curator\Components\Forms\CuratorPicker::make('thumbnail_media_id')->label('Thumbnail'),
            \Filament\Forms\Components\Select::make('trips')->relationship('trips', 'title')->multiple()->preload()->searchable()->label('Shown on these trips')->columnSpanFull()
                ->helperText('The video appears under Traveller reviews on each of these trips.'),
            \Filament\Forms\Components\Select::make('teamMembers')->relationship('teamMembers', 'name')->multiple()->preload()->searchable()->label('Guides')->columnSpanFull()
                ->helperText('Shown on the profile page of each guide you choose. One video can belong to several guides.'),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0)
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            // Newest added first; videos imported together keep their Sort order.
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('video_reviews.created_at')->orderBy('video_reviews.sort')->orderByDesc('video_reviews.id'))
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('thumbnail'),
                \Filament\Tables\Columns\TextColumn::make('title')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('trips_count')->counts('trips')->label('Trips'),
                \Filament\Tables\Columns\TextColumn::make('team_members_count')->counts('teamMembers')->label('Guides'),
                \Filament\Tables\Columns\TextColumn::make('youtube_url')->limit(40)
            ])
            ->filters([
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\VideoReviews\VideoReviewResource::duplicateAction()])
            ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageVideoReviews::route('/'),
        ];
    }

    /** The "Duplicate" button: copies the record with what belongs to it (lists and edit page). */
    public static function duplicateAction(): \Filament\Actions\ReplicateAction
    {
        return \App\Filament\Actions\DuplicateRecord::make(pivots: ['trips', 'teamMembers']);
    }
}
