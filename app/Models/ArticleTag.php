<?php

namespace App\Models;

use App\Support\Area;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A tag. Tags don't get their own pages: they place articles on other pages
 * (a suburb, a venue, a paddle). Each sits in a group, and can sit under
 * another tag of the same group: Victoria › Melbourne › Banyule › Briar Hill.
 */
class ArticleTag extends Model
{
    /** Group => [label, help text, the types a tag in it can be]. From the "Tags" design and the brief. */
    public const GROUPS = [
        'pillar' => ['Pillar', 'The big sections of the University, such as Learn and Gear.', []],
        'topic' => ['Topic', 'What the article is about: rules, serving, the kitchen.', []],
        'level' => ['Level', 'The level bands an article suits, for filtering by level.', []],
        'audience' => ['Audience', 'Who it’s for: players, club organisers, coaches, parents.', []],
        'location' => ['Location', 'Country, state, city, council, suburb. Tag the lowest level that fits.', ['country' => 'Country', 'state' => 'State', 'city' => 'City', 'council' => 'Council', 'suburb' => 'Suburb']],
        'paddle' => ['Paddle', 'Brand, then model. For paddle review pages and the paddle selector.', ['brand' => 'Brand', 'model' => 'Model']],
        'venue' => ['Venue', 'Links to the venue page. Use for news, results and reviews about a venue.', []],
        'club' => ['Club and org', 'Links to the club’s page. Clubs, associations and other organisations.', []],
        'event' => ['Event', 'Tournaments, leagues and come-and-try days.', []],
    ];

    protected $fillable = ['name', 'slug', 'parent_id', 'group', 'type', 'listing_type', 'listing_id', 'show_on_parents'];

    protected function casts(): array
    {
        return ['show_on_parents' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $tag) {
            $tag->slug = Article::freeSlug(static::class, $tag->slug ?: $tag->name, $tag->id);
            $tag->group = array_key_exists((string) $tag->group, self::GROUPS) ? $tag->group : 'topic';
        });

        // Children move up a level rather than vanish with their parent.
        static::deleting(fn (self $tag) => static::where('parent_id', $tag->id)->update(['parent_id' => $tag->parent_id]));
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_tag');
    }

    /** The venue or club a venue or club tag points at. */
    public function listing(): MorphTo
    {
        return $this->morphTo();
    }

    public function groupLabel(): string
    {
        return self::GROUPS[$this->group][0] ?? 'Topic';
    }

    /** "Location: Briar Hill", as tags are written in the designs. */
    public function label(): string
    {
        return $this->groupLabel().': '.$this->name;
    }

    /**
     * Tags in tree order, each with `depth` (0 for a top-level tag) and `path`
     * ("Victoria › Melbourne"), ready for an indented list or select. Pass a
     * group for one group only.
     *
     * @return Collection<int, self>
     */
    public static function tree(?string $group = null): Collection
    {
        $byParent = static::query()->withCount('articles')
            ->when($group, fn ($query) => $query->where('group', $group))
            ->orderBy('name')->get()->groupBy(fn (self $tag) => $tag->parent_id ?? 0);
        $ordered = collect();

        $walk = function (int $parentId, int $depth, string $path) use (&$walk, $byParent, $ordered) {
            foreach ($byParent[$parentId] ?? [] as $tag) {
                $tag->depth = $depth;
                $tag->path = $path === '' ? $tag->name : "{$path} › {$tag->name}";
                $ordered->push($tag);
                $walk($tag->id, $depth + 1, $tag->path);
            }
        };
        $walk(0, 0, '');

        // A tag whose parent is in another group would be lost from a single-group tree; list it at the top level.
        if ($group) {
            $placed = $ordered->pluck('id')->flip();
            $byParent->flatten()->reject(fn (self $tag) => isset($placed[$tag->id]))->each(function (self $tag) use ($ordered, $walk) {
                $tag->depth = 0;
                $tag->path = $tag->name;
                $ordered->push($tag);
                $walk($tag->id, 1, $tag->name);
            });
        }

        return $ordered;
    }

    /**
     * This tag's id and the ids of everything under it. A tag can't be moved
     * under any of these, or it would become its own ancestor.
     *
     * @return array<int, int>
     */
    public function branchIds(): array
    {
        $ids = [$this->id];
        $level = [$this->id];

        while ($level = static::whereIn('parent_id', $level)->pluck('id')->all()) {
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }

    /** This tag and the tags above it, top first. */
    public function lineage(): Collection
    {
        $line = collect([$this]);
        for ($tag = $this; $tag->parent_id && $tag = static::find($tag->parent_id);) {
            $line->prepend($tag);
            if ($line->count() > 10) {
                break;
            }
        }

        return $line;
    }

    /**
     * The directory page this tag puts articles on, or null.
     * Location tags map to /play/{state}/{city}/{council}/{suburb}/, built from
     * the tag and the location tags above it. Venue and club tags go to the listing.
     */
    public function directoryUrl(): ?string
    {
        if (in_array($this->group, ['venue', 'club'])) {
            $listing = $this->listing;

            return match (true) {
                $listing instanceof Venue => route('explore.venue', $listing),
                $listing instanceof Club => route('explore.club', $listing),
                default => null,
            };
        }

        if ($this->group !== 'location' || $this->type === null) {
            return null;
        }

        $place = $this->lineage()->filter(fn (self $tag) => $tag->group === 'location')->mapWithKeys(fn (self $tag) => [$tag->type => $tag->name]);
        if ($this->type === 'country') {
            return route('play');
        }

        $states = array_change_key_case(array_flip(Venue::STATE_NAMES));
        $state = $states[Str::lower((string) $place->get('state'))] ?? (in_array(Str::upper((string) $place->get('state')), Venue::STATES) ? Str::upper($place->get('state')) : null);

        return $state ? Area::make($state, $place->get('city'), $place->get('council'), $place->get('suburb'))->url() : null;
    }
}
