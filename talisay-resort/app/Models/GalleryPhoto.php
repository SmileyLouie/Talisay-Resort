<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'caption', 'image_path', 'sort_order'])]

/**
 * A photo of a resort view or attraction, shown on the public About gallery.
 * Room and cottage photos stay on their own pages.
 */
class GalleryPhoto extends Model
{
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Changes whenever a photo is added, edited, moved, or removed, so the About page
     * can tell when its gallery is out of date.
     */
    public static function stamp(): string
    {
        $rows = static::ordered()->get(['id', 'title', 'caption', 'image_path', 'updated_at']);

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
}
