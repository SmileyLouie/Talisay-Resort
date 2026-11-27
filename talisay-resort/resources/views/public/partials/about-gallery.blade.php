<div id="aboutGallery" data-gallery-stamp="{{ $galleryStamp }}">
    @if($galleryPhotos->isEmpty())
        <p class="lp-gallery-empty">Photos of the views and attractions will appear here once the resort adds them.</p>
    @else
        <div class="lp-gallery">
            @foreach($galleryPhotos as $photo)
                <button type="button" class="lp-gallery-item {{ $loop->first ? 'lp-gallery-wide' : '' }}" data-gallery-open data-src="{{ $photo->imageUrl() }}" data-title="{{ $photo->title }}" data-caption="{{ $photo->caption }}">
                    <img src="{{ $photo->imageUrl() }}" alt="{{ $photo->title ?: 'Resort view' }}" loading="lazy">
                    @if($photo->title || $photo->caption)
                        <span class="lp-gallery-cap">
                            @if($photo->title)<strong>{{ $photo->title }}</strong>@endif
                            @if($photo->caption)<small>{{ $photo->caption }}</small>@endif
                        </span>
                    @endif
                </button>
            @endforeach
        </div>
    @endif
</div>
