<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'caption', 'image_path', 'section', 'sort_order'])]

/**
 * A photo of a resort view or attraction, shown on the public About gallery
 * or the separate Home scrolling gallery strip.
 * Room and cottage photos stay on their own pages.
 */
class GalleryPhoto extends Model
{
    public const SECTION_GALLERY = 'gallery';
    public const SECTION_HOME_STRIP = 'home_strip';

    public function scopeSection(Builder $query, string $section): Builder
    {
        return $query->where('section', $section);
    }

    public function scopeGallery(Builder $query): Builder
    {
        return $query->where('section', self::SECTION_GALLERY);
    }

    public function scopeHomeStrip(Builder $query): Builder
    {
        return $query->where('section', self::SECTION_HOME_STRIP);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Changes whenever a photo is added, edited, moved, or removed, so the About page
     * can tell when its gallery is out of date.
     */
    public static function stamp(string $section = self::SECTION_GALLERY): string
    {
        $rows = static::section($section)->ordered()->get(['id', 'title', 'caption', 'image_path', 'updated_at']);

        return md5($rows->map(fn ($row) => implode(':', [
            $row->id, $row->title, $row->caption, $row->image_path, optional($row->updated_at)->timestamp,
        ]))->implode('|'));
    }

    /**
     * Root-relative URL so the photo loads on the site the guest is browsing.
     */
    public function imageUrl(): string
    {
        return '/storage/'.ltrim((string) $this->image_path, '/');
    }

    /**
     * Ordered Resort Gallery photo URLs for hero/banner slideshows across the site.
     *
     * @return array<int, string>
     */
    public static function heroUrls(): array
    {
        $urls = static::gallery()->ordered()->get()
            ->map(fn (self $photo) => $photo->imageUrl())
            ->filter(fn ($src) => filled($src))
            ->unique()
            ->values()
            ->all();

        return $urls !== [] ? $urls : ['/images/hero-landing.jpg'];
    }
}
