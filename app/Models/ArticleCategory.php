<?php

namespace App\Models;

use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Lives at /{section}/{slug}, or /{section}/{parent}/{slug} for a sub-category. */
class ArticleCategory extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'parent_id', 'position', 'intro', 'meta_title', 'meta_description', 'in_menu', 'active'];

    protected function casts(): array
    {
        return ['in_menu' => 'boolean', 'active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            // The address is locked once a published article sits in the category.
            if ($category->exists && $category->isDirty('slug') && $category->slugLocked()) {
                $category->slug = $category->getOriginal('slug');
            }
            $category->slug = Article::freeSlug(static::class, $category->slug ?: $category->name, $category->id);
        });

        static::creating(function (self $category) {
            $category->position ??= (int) static::max('position') + 1;
        });

        // Sub-categories move to the top level rather than vanish with their parent.
        static::deleting(fn (self $category) => static::where('parent_id', $category->id)->update(['parent_id' => null]));
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /** Articles whose main category this is. */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /** Articles that list this as one of their other categories. */
    public function extraArticles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_category_links');
    }

    /**
     * Switched on, and so is its parent. A category that's off has no page, menu entry or
     * links on the public site; its articles stay live and just show without it.
     */
    public function isOn(): bool
    {
        return $this->active && ($this->parent_id === null || (bool) $this->parent?->active);
    }

    public function slugLocked(): bool
    {
        return $this->exists && $this->articles()->where('status', 'published')->exists();
    }

    public function path(): string
    {
        return '/'.Studio::section().'/'.($this->parent ? $this->parent->slug.'/' : '').$this->getOriginal('slug', $this->slug);
    }

    public function url(): string
    {
        return url($this->path());
    }

    /**
     * Top-level categories in menu order, each followed by its children, with depth set to 0 or 1.
     *
     * @return Collection<int, self>
     */
    public static function ordered(): Collection
    {
        $all = static::withCount('articles')->with('parent')->orderBy('position')->orderBy('name')->get();
        $byParent = $all->groupBy(fn (self $category) => $category->parent_id ?? 0);

        return ($byParent[0] ?? collect())->flatMap(function (self $category) use ($byParent) {
            $category->depth = 0;

            return collect([$category])->concat(($byParent[$category->id] ?? collect())->each(fn (self $child) => $child->depth = 1));
        })->values();
    }
}
