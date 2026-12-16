<?php

namespace Tests\Feature;

use App\Models\GalleryPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResortGalleryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function photo(string $title, int $order): GalleryPhoto
    {
        return GalleryPhoto::create(['title' => $title, 'image_path' => 'gallery/'.str($title)->slug().'.jpg', 'sort_order' => $order]);
    }

    public function test_tour_and_gallery_sit_in_the_file_maintenance_dropdown(): void
    {
        $html = $this->actingAs($this->admin)->get(route('gallery.manage'))
            ->assertOk()
            ->assertSee('Resort gallery')
            ->assertSee('Post photos')
            ->getContent();

        $menu = strpos($html, 'id="fmSidebarMenu"');
        $this->assertNotFalse($menu);
        $this->assertGreaterThan($menu, strpos($html, 'href="'.route('tour.manage').'" class="sidebar-sublink'));
        $this->assertNotFalse(strpos($html, 'href="'.route('gallery.manage').'" class="sidebar-sublink active"'));
        $this->assertStringNotContainsString('sidebar-text">360° Virtual Tour', $html);

        $this->actingAs($this->admin)->get(route('tour.manage'))
            ->assertOk()
            ->assertSee('href="'.route('tour.manage').'" class="sidebar-sublink active"', false);
    }

    public function test_admin_posts_edits_reorders_and_removes_photos(): void
    {
        $this->actingAs($this->admin)
            ->post(route('gallery.store'), [
                'photos'  => [UploadedFile::fake()->image('sunset.jpg', 1200, 800)],
                'title'   => 'Sunset at the shore',
                'caption' => 'Seen from the cottages',
            ])
            ->assertRedirect(route('gallery.manage'))
            ->assertSessionHas('success', 'Photo posted to the resort gallery.');

        $first = GalleryPhoto::firstOrFail();
        Storage::disk('public')->assertExists($first->image_path);

        $this->post(route('gallery.store'), [
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
            'title'  => 'Ignored for several photos',
        ])->assertSessionHas('success', '2 photos posted to the resort gallery.');
        $this->assertSame(3, GalleryPhoto::count());
        $this->assertSame(0, GalleryPhoto::where('title', 'Ignored for several photos')->count());

        $last = GalleryPhoto::ordered()->get()->last();
        $this->patch(route('gallery.move', $last), ['direction' => 'first'])
            ->assertSessionHas('success', 'Cover photo changed.');
        $this->assertSame([$last->id, $first->id], GalleryPhoto::ordered()->take(2)->pluck('id')->all());

        $this->patch(route('gallery.move', $first), ['direction' => 'up']);
        $this->assertSame($first->id, GalleryPhoto::ordered()->first()->id);

        $oldPath = $first->image_path;
        $this->put(route('gallery.update', $first), [
            'title' => 'Golden hour',
            'caption' => '',
            'photo' => UploadedFile::fake()->image('new.jpg'),
        ])->assertSessionHas('success', 'Gallery photo updated.');
        $first->refresh();
        $this->assertSame('Golden hour', $first->title);
        $this->assertNull($first->caption);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($first->image_path);

        $this->delete(route('gallery.destroy', $first))->assertSessionHas('success', 'Photo removed from the gallery.');
        Storage::disk('public')->assertMissing($first->image_path);
        $this->assertSame(2, GalleryPhoto::count());
    }

    public function test_upload_rejects_files_that_are_not_photos(): void
    {
        $this->actingAs($this->admin)
            ->from(route('gallery.manage'))
            ->post(route('gallery.store'), ['photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])
            ->assertRedirect(route('gallery.manage'))
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, GalleryPhoto::count());
    }

    public function test_guests_and_staff_cannot_manage_the_gallery(): void
    {
        $this->get(route('gallery.manage'))->assertRedirect();

        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true, 'account_status' => 'active', 'staff_id' => 'TBR-STF-901']);
        $this->actingAs($staff)->get(route('gallery.manage'))->assertForbidden();
    }

    public function test_about_page_gallery_updates_itself_when_photos_change(): void
    {
        $this->photo('Sunset', 1);

        $about = $this->get(route('public.about'))->assertOk()->assertSee('Sunset')->getContent();
        preg_match('/data-gallery-stamp="([a-f0-9]+)"/', $about, $match);
        $stamp = $match[1] ?? '';
        $this->assertNotSame('', $stamp);
        $this->assertStringContainsString('about\/gallery', $about);

        $this->get(route('public.about.gallery', ['stamp' => $stamp]))->assertNoContent();

        $this->photo('Mangrove walk', 2);

        $this->get(route('public.about.gallery', ['stamp' => $stamp]))
            ->assertOk()
            ->assertHeader('Cache-Control')
            ->assertSee('id="aboutGallery"', false)
            ->assertSee('Sunset')
            ->assertSee('Mangrove walk')
            ->assertDontSee('<html', false);
    }
}
