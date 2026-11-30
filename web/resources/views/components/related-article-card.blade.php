{{-- From Uiverse.io by 0xnihilism - https://uiverse.io/0xnihilism/nasty-husky-13
MIT License, Copyright (c) 0xnihilism (0xNihilist ) --}}
@props(['article', 'classifications', 'url'])

<article {{ $attributes->merge(['class' => 'related-article-card']) }}>
    <div class="cp-article-classifications related-article-card__badges">
        @foreach ($classifications as $classification)
            <span class="cp-education-category">{{ $classification }}</span>
        @endforeach
    </div>
    <h3 class="related-article-card__title">{{ $article->title }}</h3>
    <p class="related-article-card__excerpt">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($article->summary)), 160) }}</p>
    <a class="related-article-card__link" href="{{ $url }}">
        <span class="related-article-card__link-label">Read Article<span class="sr-only">: {{ $article->title }}</span> <span aria-hidden="true">&rarr;</span></span>
        <span class="related-article-card__link-overlay" aria-hidden="true">Open Article &rarr;</span>
    </a>
</article>
