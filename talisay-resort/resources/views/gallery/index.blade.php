@extends('layouts.app')

@section('title', 'Resort Gallery - Talisay Smart Tourism')

@section('content')

@php
    $addOld = old('_form') === 'add_photos';
    $editOld = old('_form') === 'edit_photo';
    $aboutUrl = \App\Support\PortalSites::clientUrl('/about#gallery');
    $homeTourUrl = \App\Support\PortalSites::clientUrl('/#tour');
    $stripPhotos = $stripPhotos ?? collect();
@endphp

<div class="res-head">
    <div>
        <h1>{{ __('Resort gallery') }}</h1>
        <p>{{ __('Post photos of the views and attractions. They appear in the Gallery on the client About page right away, in this order.') }}</p>
    </div>
    <div class="res-head-actions">
        <a href="{{ $aboutUrl }}" target="_blank" rel="noopener" class="btn-secondary-clean">
            <i class="bi bi-box-arrow-up-right"></i>
            <span>{{ __('View on About page') }}</span>
        </a>
        <button type="button" class="btn-ocean" onclick="openGalleryUpload('gallery')">
            <i class="bi bi-cloud-arrow-up"></i>
            <span>{{ __('Post photos') }}</span>
        </button>
    </div>
</div>

<div data-live-region="gallery-manage">
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="tour-list-head">
            <div>
                <h2>{{ __('Photos') }}</h2>
                <p>{{ __('The first photo is the cover. Use the arrows to change the order guests see.') }}</p>
            </div>
            <span class="unit-count">{{ $photos->count() }} {{ $photos->count() === 1 ? __('photo') : __('photos') }}</span>
        </div>

        @if($photos->isEmpty())
            <div class="gal-empty">
                <i class="bi bi-images"></i>
                <p>{{ __('No photos yet. Post the shore, the sunset, or the places guests come to see.') }}</p>
                <button type="button" class="btn-ocean" onclick="openGalleryUpload('gallery')">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>{{ __('Post photos') }}</span>
                </button>
            </div>
        @else
            <div class="gal-grid">
                @foreach($photos as $photo)
                    <article class="gal-card {{ $loop->first ? 'is-cover' : '' }}">
                        <a href="{{ $photo->imageUrl() }}" target="_blank" rel="noopener" class="gal-thumb" title="{{ __('Open full size') }}">
                            <img src="{{ $photo->imageUrl() }}" alt="{{ $photo->title ?: 'Resort view' }}" loading="lazy">
                            <span class="gal-order">{{ $loop->iteration }}</span>
                            @if($loop->first)
                                <span class="gal-cover"><i class="bi bi-star-fill"></i> {{ __('Cover') }}</span>
                            @endif
                        </a>
                        <div class="gal-body">
                            <div class="gal-title">{{ $photo->title ?: __('Untitled photo') }}</div>
                            <div class="gal-caption">{{ $photo->caption ?: __('No caption') }}</div>
                        </div>
                        <div class="gal-actions">
                            <div class="gal-move">
                                <form method="POST" action="{{ route('gallery.move', $photo) }}" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="res-icon-btn" title="{{ __('Move earlier') }}" aria-label="{{ __('Move earlier') }}" @disabled($loop->first)><i class="bi bi-arrow-left"></i></button>
                                </form>
                                <form method="POST" action="{{ route('gallery.move', $photo) }}" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="res-icon-btn" title="{{ __('Move later') }}" aria-label="{{ __('Move later') }}" @disabled($loop->last)><i class="bi bi-arrow-right"></i></button>
                                </form>
                                @unless($loop->first)
                                    <form method="POST" action="{{ route('gallery.move', $photo) }}" class="m-0">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="direction" value="first">
                                        <button type="submit" class="res-icon-btn" title="{{ __('Make cover photo') }}" aria-label="{{ __('Make cover photo') }}"><i class="bi bi-star"></i></button>
                                    </form>
                                @endunless
                            </div>
                            <div class="gal-move">
                                <button type="button" class="res-icon-btn"
                                        data-gallery-edit
                                        data-id="{{ $photo->id }}"
                                        data-action="{{ route('gallery.update', $photo) }}"
                                        data-title="{{ $photo->title }}"
                                        data-caption="{{ $photo->caption }}"
                                        data-src="{{ $photo->imageUrl() }}"
                                        onclick="openGalleryEdit(this)"
                                        title="{{ __('Edit photo') }}" aria-label="{{ __('Edit photo') }}">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('gallery.destroy', $photo) }}" class="m-0" onsubmit="return confirm('Remove this photo from the gallery? Guests will no longer see it.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="res-icon-btn unit-delete" title="{{ __('Remove photo') }}" aria-label="{{ __('Remove photo') }}"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden mt-4">
        <div class="tour-list-head">
            <div>
                <h2>{{ __('Home Scrolling Gallery Strip') }}</h2>
                <p>{{ __('Separate photos for the infinite side-scrolling gallery on the client Home page.') }}</p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="unit-count">{{ $stripPhotos->count() }} {{ $stripPhotos->count() === 1 ? __('photo') : __('photos') }}</span>
                <a href="{{ $homeTourUrl }}" target="_blank" rel="noopener" class="btn-secondary-clean">
                    <i class="bi bi-box-arrow-up-right"></i>
                    <span>{{ __('View on Home page') }}</span>
                </a>
                <button type="button" class="btn-ocean" onclick="openGalleryUpload('home_strip')">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>{{ __('Post strip photos') }}</span>
                </button>
            </div>
        </div>

        @if($stripPhotos->isEmpty())
            <div class="gal-empty">
                <i class="bi bi-collection-play"></i>
                <p>{{ __('No separate scrolling strip photos yet. Until you upload here, the Home page scrolling strip uses your Resort Gallery photos.') }}</p>
                <button type="button" class="btn-ocean" onclick="openGalleryUpload('home_strip')">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>{{ __('Post strip photos') }}</span>
                </button>
            </div>
        @else
            <div class="gal-grid">
                @foreach($stripPhotos as $photo)
                    <article class="gal-card">
                        <a href="{{ $photo->imageUrl() }}" target="_blank" rel="noopener" class="gal-thumb" title="{{ __('Open full size') }}">
                            <img src="{{ $photo->imageUrl() }}" alt="{{ $photo->title ?: 'Home strip photo' }}" loading="lazy">
                            <span class="gal-order">{{ $loop->iteration }}</span>
                        </a>
                        <div class="gal-body">
                            <div class="gal-title">{{ $photo->title ?: __('Untitled photo') }}</div>
                            <div class="gal-caption">{{ $photo->caption ?: __('No caption') }}</div>
                        </div>
                        <div class="gal-actions">
                            <div class="gal-move">
                                <form method="POST" action="{{ route('gallery.move', $photo) }}" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="res-icon-btn" title="{{ __('Move earlier') }}" aria-label="{{ __('Move earlier') }}" @disabled($loop->first)><i class="bi bi-arrow-left"></i></button>
                                </form>
                                <form method="POST" action="{{ route('gallery.move', $photo) }}" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="res-icon-btn" title="{{ __('Move later') }}" aria-label="{{ __('Move later') }}" @disabled($loop->last)><i class="bi bi-arrow-right"></i></button>
                                </form>
                            </div>
                            <div class="gal-move">
                                <button type="button" class="res-icon-btn"
                                        data-gallery-edit
                                        data-id="{{ $photo->id }}"
                                        data-action="{{ route('gallery.update', $photo) }}"
                                        data-title="{{ $photo->title }}"
                                        data-caption="{{ $photo->caption }}"
                                        data-src="{{ $photo->imageUrl() }}"
                                        onclick="openGalleryEdit(this)"
                                        title="{{ __('Edit photo') }}" aria-label="{{ __('Edit photo') }}">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('gallery.destroy', $photo) }}" class="m-0" onsubmit="return confirm('Remove this photo from the home scrolling strip?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="res-icon-btn unit-delete" title="{{ __('Remove photo') }}" aria-label="{{ __('Remove photo') }}"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- Post photos --}}
<div class="modal fade" id="galleryUploadModal" tabindex="-1" aria-hidden="true" aria-labelledby="galleryUploadTitle" @if($addOld && $errors->any()) data-reopen="1" @endif>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content manual-modal">
            <div class="manual-head">
                <div>
                    <h5 id="galleryUploadTitle">{{ __('Post photos') }}</h5>
                    <p id="galleryUploadSubtitle">{{ __('Choose up to 20 photos. They are added to the end of the gallery.') }}</p>
                </div>
                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('gallery.store') }}" enctype="multipart/form-data" data-loading>
                @csrf
                <input type="hidden" name="_form" value="add_photos">
                <input type="hidden" name="section" id="gallerySection" value="{{ $addOld ? old('section', 'gallery') : 'gallery' }}">
                <div class="manual-body">
                    @if($addOld && $errors->any())
                        <div class="unit-modal-error">{{ $errors->first() }}</div>
                    @endif
                    <label class="gal-drop" id="galleryDrop" for="galleryFiles">
                        <i class="bi bi-images"></i>
                        <strong>{{ __('Click to choose photos, or drop them here') }}</strong>
                        <span>{{ __('JPG, PNG, or WebP, up to 20 MB each.') }}</span>
                        <input type="file" name="photos[]" id="galleryFiles" accept="image/jpeg,image/png,image/webp" multiple required>
                    </label>
                    <div class="gal-previews" id="galleryPreviews" hidden></div>
                    <div class="gal-single" id="gallerySingle">
                        <div class="manual-row">
                            <label for="galleryTitle">{{ __('Title') }}</label>
                            <input type="text" name="title" id="galleryTitle" class="form-control-clean w-100" maxlength="80" placeholder="Gallery title" value="{{ $addOld ? old('title') : '' }}">
                        </div>
                        <div class="manual-row">
                            <label for="galleryCaption">{{ __('Caption') }}</label>
                            <input type="text" name="caption" id="galleryCaption" class="form-control-clean w-100" maxlength="160" placeholder="Photo caption" value="{{ $addOld ? old('caption') : '' }}">
                        </div>
                    </div>
                    <p class="manual-hint gal-multi-hint" id="galleryMultiHint" hidden>{{ __('Several photos are posted without a title. Add titles afterwards with the pencil button.') }}</p>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean"><i class="bi bi-cloud-arrow-up"></i> <span id="galleryPostLabel">{{ __('Post photo') }}</span></button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit photo --}}
<div class="modal fade" id="galleryEditModal" tabindex="-1" aria-hidden="true" aria-labelledby="galleryEditTitle">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content manual-modal">
            <div class="manual-head">
                <div>
                    <h5 id="galleryEditTitle">{{ __('Edit photo') }}</h5>
                    <p>{{ __('Change the title and caption, or replace the photo.') }}</p>
                </div>
                <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <form id="galleryEditForm" method="POST" action="{{ old('_photo_id') ? '/gallery-manage/'.old('_photo_id') : '' }}" enctype="multipart/form-data" data-loading>
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" value="edit_photo">
                <input type="hidden" name="_photo_id" id="galleryEditId" value="{{ old('_photo_id') }}">
                <div class="manual-body">
                    @if($editOld && $errors->any())
                        <div class="unit-modal-error">{{ $errors->first() }}</div>
                    @endif
                    <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" id="galleryEditPreview" class="gal-edit-preview">
                    <div class="manual-row">
                        <label for="galleryEditTitleInput">{{ __('Title') }} <span class="req-star">*</span></label>
                        <input type="text" name="title" id="galleryEditTitleInput" class="form-control-clean w-100" minlength="2" maxlength="80" required>
                    </div>
                    <div class="manual-row">
                        <label for="galleryEditCaption">{{ __('Caption') }} <span class="req-star">*</span></label>
                        <input type="text" name="caption" id="galleryEditCaption" class="form-control-clean w-100" minlength="5" maxlength="160" required>
                    </div>
                    <div class="manual-row manual-row-top">
                        <label for="galleryEditFile">{{ __('Replace photo') }}</label>
                        <div>
                            <input type="file" name="photo" id="galleryEditFile" class="form-control-clean w-100" accept="image/jpeg,image/png,image/webp">
                            <span class="manual-hint">{{ __('Optional. JPG, PNG, or WebP up to 20 MB.') }}</span>
                        </div>
                    </div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn-ocean"><i class="bi bi-check-lg"></i> {{ __('Save changes') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function openGalleryUpload(section) {
    const target = section === 'home_strip' ? 'home_strip' : 'gallery';
    const secInput = document.getElementById('gallerySection');
    if (secInput) secInput.value = target;
    const titleEl = document.getElementById('galleryUploadTitle');
    const subEl = document.getElementById('galleryUploadSubtitle');
    if (titleEl) titleEl.textContent = target === 'home_strip' ? 'Post Home Scrolling Strip photos' : 'Post Resort Gallery photos';
    if (subEl) subEl.textContent = target === 'home_strip'
        ? 'Choose up to 20 photos for the infinite side-scrolling gallery strip on the client Home page.'
        : 'Choose up to 20 photos. They are added to the Resort Gallery (Hero slideshow & About page).';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('galleryUploadModal')).show();
}

function openGalleryEdit(btn) {
    document.getElementById('galleryEditForm').action = btn.dataset.action;
    document.getElementById('galleryEditId').value = btn.dataset.id;
    document.getElementById('galleryEditTitleInput').value = btn.dataset.title || '';
    document.getElementById('galleryEditCaption').value = btn.dataset.caption || '';
    document.getElementById('galleryEditPreview').src = btn.dataset.src || '';
    document.getElementById('galleryEditFile').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('galleryEditModal')).show();
}

(function () {
    const input = document.getElementById('galleryFiles');
    const drop = document.getElementById('galleryDrop');
    const previews = document.getElementById('galleryPreviews');
    const single = document.getElementById('gallerySingle');
    const multiHint = document.getElementById('galleryMultiHint');
    const postLabel = document.getElementById('galleryPostLabel');
    let urls = [];

    function showFiles() {
        urls.forEach(URL.revokeObjectURL);
        urls = [];
        previews.innerHTML = '';
        const files = Array.from(input.files || []);
        previews.hidden = files.length === 0;
        files.forEach((file) => {
            const url = URL.createObjectURL(file);
            urls.push(url);
            const img = document.createElement('img');
            img.src = url;
            img.alt = file.name;
            img.title = file.name;
            previews.appendChild(img);
        });
        const many = files.length > 1;
        single.hidden = many;
        multiHint.hidden = !many;
        postLabel.textContent = many ? `Post ${files.length} photos` : 'Post photo';
    }

    input.addEventListener('change', showFiles);
    ['dragenter', 'dragover'].forEach((name) => drop.addEventListener(name, (event) => {
        event.preventDefault();
        drop.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach((name) => drop.addEventListener(name, () => drop.classList.remove('is-over')));
    drop.addEventListener('drop', (event) => {
        event.preventDefault();
        if (event.dataTransfer?.files?.length) {
            input.files = event.dataTransfer.files;
            showFiles();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        if (document.getElementById('galleryUploadModal').dataset.reopen === '1') {
            openGalleryUpload(document.getElementById('gallerySection')?.value || 'gallery');
        }
        @if($editOld && $errors->any())
        const failed = document.querySelector('[data-gallery-edit][data-id="{{ (int) old('_photo_id') }}"]');
        if (failed) {
            openGalleryEdit(failed);
            document.getElementById('galleryEditTitleInput').value = @js(old('title', ''));
            document.getElementById('galleryEditCaption').value = @js(old('caption', ''));
        }
        @endif
    });
})();
</script>
@endpush

@endsection
