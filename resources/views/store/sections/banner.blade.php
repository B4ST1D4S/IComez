@php
    /** @var \App\Models\StoreSection $section */
    $image = $section->imageUrl();
    $url = $section->button_url;
@endphp
{{-- Banner de promoción (ADR-015): con imagen, el texto va sobre un velo oscuro; sin imagen, sobre un tono suave de la paleta. --}}
<section class="st-banner mx-auto mt-12 max-w-7xl px-4 sm:mt-16 sm:px-6 lg:px-8">
    <div @class(['relative isolate overflow-hidden rounded-[2rem] border border-ink-200/70 shadow-soft', 'keep-dark bg-ink-950' => $image, 'bg-volt-50' => ! $image])>
        @if ($image)
            <img src="{{ $image }}" alt="" class="absolute inset-0 -z-10 size-full object-cover" loading="lazy">
            <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/75 via-black/45 to-black/5"></div>
        @else
            <div class="absolute -top-20 -right-16 -z-10 size-72 rounded-full bg-pulse-200/60 blur-3xl"></div>
        @endif
        <div class="max-w-xl px-6 py-10 sm:px-12 sm:py-16">
            @if ($eyebrow = $section->displayEyebrow())
                <p @class(['eyebrow', 'text-white/85' => $image])>{{ $eyebrow }}</p>
            @endif
            @if ($title = $section->displayTitle())
                <h2 @class(['mt-4 font-display text-3xl leading-tight font-semibold tracking-tight sm:text-4xl', 'text-white' => $image, 'text-ink-950' => ! $image])>{{ $title }}</h2>
            @endif
            @if ($section->subtitle)
                <p @class(['mt-3 leading-relaxed', 'text-white/80' => $image, 'text-ink-600' => ! $image])>{{ $section->subtitle }}</p>
            @endif
            @if ($url)
                <a href="{{ $url }}" class="btn-primary mt-7 px-6 py-3" @if (str_starts_with($url, url('/'))) wire:navigate @endif>
                    {{ $section->button_label ?: 'Ver más' }} <x-heroicon-m-arrow-right class="size-4"/>
                </a>
            @endif
        </div>
    </div>
</section>
