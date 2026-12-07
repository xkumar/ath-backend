<?php

namespace App\Filament\Resources\HomepageSections\Tables;

use Filament\Tables\Table;

class HomepageSectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('type')->label('Section')->formatStateUsing(fn ($state) => ['hero' => 'Hero (video, title, search, trust bar)', 'trip_tabs' => 'Trip tabs ("Find your next adventure")', 'founder' => 'Founder and company introduction', 'credentials' => 'Credentials (Best of the Best, Travelife...)', 'testimonials' => 'Testimonials (3 carousels)', 'why_ace' => 'Why Ace', 'destinations' => 'Destination tiles', 'activities' => 'Activity tiles', 'comparison' => 'Trip comparison block', 'country_rails' => 'Best of Bhutan / Best of Tibet', 'faq' => 'FAQ', 'expert' => 'Speak to an Expert', 'community' => 'Community support (Sambhav Nepal)', 'blog' => 'Latest blog posts', 'newsletter' => 'Newsletter sign-up', 'affiliations' => 'Affiliation logos'][$state] ?? $state)->description(fn ($record) => $record->data['heading'] ?? $record->data['title'] ?? null),
                \Filament\Tables\Columns\ToggleColumn::make('is_active')->label('Shown')
            ])
            ->filters([
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\HomepageSections\HomepageSectionResource::duplicateAction()])
            ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }
}
