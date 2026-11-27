<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GalleryPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Resort gallery in File Maintenance. The photos appear on the client About page.
 */
class WebGalleryController extends Controller
{
    public function index()
    {
        return view('gallery.index', [
            'photos' => GalleryPhoto::ordered()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'photos'   => 'required|array|min:1|max:20',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'title'    => 'nullable|string|max:80',
            'caption'  => 'nullable|string|max:160',
        ], [
            'photos.required' => 'Choose at least one photo of a view or attraction.',
            'photos.max'      => 'Upload up to 20 photos at a time.',
            'photos.*.image'  => 'Each gallery file must be a photo.',
            'photos.*.mimes'  => 'Photos must be JPG, PNG, or WebP.',
            'photos.*.max'    => 'Each photo must be 8 MB or smaller.',
        ]);

        $files = $request->file('photos', []);
        $single = count($files) === 1;
        $title = $single ? $this->text($data['title'] ?? null) : null;
        $caption = $single ? $this->text($data['caption'] ?? null) : null;
        $order = (int) GalleryPhoto::query()->max('sort_order');

        foreach ($files as $file) {
            $photo = GalleryPhoto::create([
                'title'      => $title,
                'caption'    => $caption,
                'image_path' => $file->store('gallery', 'public'),
                'sort_order' => ++$order,
            ]);
            AuditLog::log('gallery_photo_uploaded', $photo, null, ['title' => $photo->title]);
        }

        $count = count($files);

        return redirect()->route('gallery.manage')
            ->with('success', $count === 1 ? 'Photo posted to the gallery.' : $count.' photos posted to the gallery.');
    }

    public function update(Request $request, GalleryPhoto $photo)
    {
        $data = $request->validate([
            'title'   => 'nullable|string|max:80',
            'caption' => 'nullable|string|max:160',
            'photo'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
        ], [
            'photo.image' => 'The new file must be a photo.',
            'photo.mimes' => 'Photos must be JPG, PNG, or WebP.',
            'photo.max'   => 'The photo must be 8 MB or smaller.',
        ]);

        $changes = [
            'title'   => $this->text($data['title'] ?? null),
            'caption' => $this->text($data['caption'] ?? null),
        ];

        if ($request->hasFile('photo')) {
            $old = $photo->image_path;
            $changes['image_path'] = $request->file('photo')->store('gallery', 'public');
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $photo->update($changes);

        AuditLog::log('gallery_photo_updated', $photo, null, [
            'title'   => $photo->title,
            'caption' => $photo->caption,
        ]);

        return redirect()->route('gallery.manage')->with('success', 'Gallery photo updated.');
    }

    public function move(Request $request, GalleryPhoto $photo)
    {
        $direction = $request->validate(['direction' => 'required|in:up,down,first'])['direction'];

        DB::transaction(function () use ($photo, $direction) {
            $ids = GalleryPhoto::ordered()->pluck('id')->all();
            $index = array_search($photo->id, $ids, true);

            if ($direction === 'first') {
                array_splice($ids, $index, 1);
                array_unshift($ids, $photo->id);
            } else {
                $swap = $direction === 'up' ? $index - 1 : $index + 1;
                if (isset($ids[$swap])) {
                    [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
                }
            }

            foreach ($ids as $position => $id) {
                GalleryPhoto::whereKey($id)->update(['sort_order' => $position + 1, 'updated_at' => now()]);
            }
        });

        return redirect()->route('gallery.manage')
            ->with('success', $direction === 'first' ? 'Cover photo changed.' : 'Gallery order saved.');
    }

    public function destroy(GalleryPhoto $photo)
    {
        if ($photo->image_path) {
            Storage::disk('public')->delete($photo->image_path);
        }

        AuditLog::log('gallery_photo_removed', $photo, ['title' => $photo->title], null);
        $photo->delete();

        return redirect()->route('gallery.manage')->with('success', 'Photo removed from the gallery.');
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
