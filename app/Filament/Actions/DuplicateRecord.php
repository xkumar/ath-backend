<?php

namespace App\Filament\Actions;

use App\Models\Slug;
use Closure;
use Filament\Actions\ReplicateAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The "Duplicate" button of the admin (lists and edit pages). It copies a record and the things that belong to it,
 * gives the copy a name ending in "(copy)" and a free address, and keeps content as a draft until it is published.
 *
 *   DuplicateRecord::make(relations: ['itineraryDays', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')], pivots: ['regions'], resource: TripResource::class)
 */
class DuplicateRecord
{
    /** Models whose address (slug) is a page at the site's root: they must not clash with each other. */
    private const ROOT = [\App\Models\Page::class, \App\Models\Post::class, \App\Models\Destination::class, \App\Models\Activity::class];

    /**
     * @param  array<int|string, string|Closure>  $relations  has-many relations copied with the record (name, or name => query scope)
     * @param  array<int, string>  $pivots  many-to-many relations whose links are copied
     * @param  array<string, mixed>  $reset  attributes of the copy set to a fixed value (e.g. ['season_offer_id' => null])
     * @param  class-string|null  $resource  where to go after copying (the copy's edit page); stays on the list when null
     */
    public static function make(array $relations = [], array $pivots = [], array $reset = [], ?string $resource = null, array $exclude = []): ReplicateAction
    {
        $action = ReplicateAction::make('duplicate')->label('Duplicate')->icon('heroicon-o-square-2-stack')->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record) => 'Duplicate "'.self::titleOf($record).'"?')
            ->modalDescription('A copy is made with everything that belongs to it. Content starts as a draft so it is not shown on the site until you publish it.')
            ->modalSubmitActionLabel('Duplicate')
            // counts the list loaded next to the record (departures_count…) are not columns of the table
            ->excludeAttributes(fn (Model $record) => array_merge(['published_at', 'deleted_at', 'used_count'], $exclude, preg_grep('/_(count|exists|sum|avg|min|max)$/', array_keys($record->getAttributes()))))
            ->beforeReplicaSaved(function (Model $replica, Model $record) use ($reset) {
                self::prepare($replica, $record);
                foreach ($reset as $k => $v) {
                    $replica->{$k} = $v;
                }
            })
            ->after(function (Model $replica, Model $record) use ($relations, $pivots) {
                self::copyRelations($replica, $record, $relations, $pivots);
            })
            ->successNotificationTitle(fn (Model $replica) => 'Duplicated: "'.self::titleOf($replica).'"');

        if ($resource) {
            $action->successRedirectUrl(fn (Model $replica) => $resource::getUrl('edit', ['record' => $replica]));
        }

        return $action;
    }

    private static function titleOf(Model $m): string
    {
        foreach (['title', 'name', 'question', 'code', 'heading'] as $f) {
            if (filled($m->getAttribute($f))) {
                return Str::limit(strip_tags((string) $m->getAttribute($f)), 60);
            }
        }

        return '#'.$m->getKey();
    }

    /** Name, address and status of the copy. */
    private static function prepare(Model $replica, Model $record): void
    {
        foreach (['title', 'name'] as $f) {
            if (filled($record->getAttribute($f)) && Schema::hasColumn($record->getTable(), $f)) {
                $replica->{$f} = Str::limit($record->{$f}, 230, '').' (copy)';
                break;
            }
        }
        if (Schema::hasColumn($record->getTable(), 'slug') && filled($record->slug)) {
            $replica->slug = self::freeSlug($record, (string) $record->slug);
        }
        if (Schema::hasColumn($record->getTable(), 'key') && filled($record->key)) {   // keyed records (email templates) get a free key
            $replica->key = $record->key.'-copy-'.Str::lower(Str::random(4));
        }
        if (Schema::hasColumn($record->getTable(), 'status')) {
            $replica->status = 'draft';
        }
    }

    /** "my-trip" -> "my-trip-copy", "my-trip-copy-2"…, free in its own table and, for pages, posts, destinations and activities, at the whole root of the site. */
    private static function freeSlug(Model $record, string $slug): string
    {
        $taken = function (string $candidate) use ($record): bool {
            $models = in_array($record::class, self::ROOT, true) ? self::ROOT : [$record::class];
            foreach ($models as $class) {
                $q = (new $class)->newQuery();
                if (method_exists($class, 'bootSoftDeletes') || in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($class), true)) {
                    $q->withTrashed();
                }
                if ($q->where('slug', $candidate)->exists()) {
                    return true;
                }
            }

            return in_array($record::class, self::ROOT, true) && Slug::where('slug', $candidate)->exists();
        };
        $base = Str::limit($slug, 180, '').'-copy';
        $candidate = $base;
        for ($n = 2; $taken($candidate); $n++) {
            $candidate = $base.'-'.$n;
        }

        return $candidate;
    }

    private static function copyRelations(Model $replica, Model $record, array $relations, array $pivots): void
    {
        foreach ($relations as $name => $scope) {
            if (is_int($name)) {
                [$name, $scope] = [$scope, null];
            }
            $relation = $record->{$name}();
            if (! $relation instanceof HasMany) {
                continue;
            }
            $query = $relation->getQuery()->clone();
            if ($scope instanceof Closure) {
                $scope($query);
            }
            $fk = $relation->getForeignKeyName();
            foreach ($query->get() as $row) {
                $copy = $row->replicate();
                $copy->{$fk} = $replica->getKey();
                $copy->save();
            }
        }
        foreach ($pivots as $name) {
            $relation = $record->{$name}();
            if ($relation instanceof BelongsToMany) {
                $replica->{$name}()->sync($relation->pluck($relation->getRelated()->getQualifiedKeyName())->all());
            }
        }
    }
}
