<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme_preference ?? \App\Models\User::DEFAULT_THEME_PREFERENCE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-page-title title="Personalised Recommendations" />
    @include('layouts.partials.assets')
    <script>document.documentElement.classList.add('js');</script>
    <style>
        .recommendations-page { --rec-ink: var(--cp-text, #20302e); --rec-muted: var(--cp-muted, #596763); --rec-border: var(--cp-border, #dce5e1); --rec-surface: var(--cp-surface, #fff); --rec-soft: var(--cp-surface-alt, #f4f8f5); --rec-teal: var(--cp-primary, #32756f); width: min(calc(100% - 2rem), 75rem); margin: 0 auto; padding: 2rem 0 3rem; color: var(--rec-ink); }
        .recommendations-page *, .recommendations-page *::before, .recommendations-page *::after { box-sizing: border-box; }
        .recommendations-page a { color: var(--rec-teal); }
        .recommendations-page a:focus-visible, .recommendations-page button:focus-visible, .recommendations-page summary:focus-visible { outline: 3px solid var(--cp-focus, #5580ac); outline-offset: 3px; }
        .rec-intro { display: flex; justify-content: space-between; align-items: end; gap: 1.5rem; margin-bottom: 1.5rem; }
        .rec-intro-copy { max-width: 48rem; }
        .rec-eyebrow { margin: 0 0 .5rem; color: var(--rec-teal); font-size: .75rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        .rec-intro h1 { margin: 0; font-size: clamp(2rem, 4vw, 2.65rem) !important; line-height: 1.12 !important; letter-spacing: -.035em !important; }
        .rec-intro .rec-lead { margin: .65rem 0 0; color: var(--rec-muted); font-size: 1.05rem; line-height: 1.55; }
        .rec-intro .rec-editorial { margin: .3rem 0 0; color: var(--rec-teal); font-weight: 700; }
        .rec-link-button, .rec-primary-link { display: inline-flex; min-height: 2.75rem; align-items: center; justify-content: center; gap: .4rem; border: 1px solid var(--rec-teal); border-radius: .6rem; padding: .65rem 1rem; background: var(--rec-surface); color: var(--rec-teal) !important; font-weight: 750; text-align: center; text-decoration: none; }
        .rec-primary-link { background: var(--rec-teal); color: #fff !important; }
        .rec-overview { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(16rem, .72fr); gap: 1rem; margin-bottom: .8rem; }
        .rec-panel { min-width: 0; border: 1px solid var(--rec-border); border-radius: 1rem; padding: clamp(1rem, 2.2vw, 1.5rem); background: var(--rec-surface); box-shadow: 0 .25rem 1rem rgb(32 48 46 / 5%); }
        .rec-feature { display: flex; flex-direction: column; justify-content: center; align-items: flex-start; min-height: 12rem; background: linear-gradient(115deg, color-mix(in srgb, var(--cp-success-bg, #e8f3f0) 75%, white), var(--rec-surface)); }
        .rec-feature h2 { margin: .4rem 0; font-size: clamp(1.3rem, 2.5vw, 1.9rem) !important; line-height: 1.2 !important; }
        .rec-feature p { max-width: none; margin: .35rem 0 1rem; color: var(--rec-muted); line-height: 1.55; }
        .rec-kicker { display: inline-flex; border-radius: 999px; padding: .3rem .65rem; background: var(--rec-surface); color: var(--rec-teal); font-size: .8rem; font-weight: 750; }
        .rec-context h2 { margin: 0 0 .75rem; font-size: 1.2rem; }
        .rec-context-date { margin: 0 0 .7rem; border-radius: .6rem; padding: .75rem; background: var(--rec-soft); font-weight: 750; }
        .rec-context > p, .rec-context details p { color: var(--rec-muted); line-height: 1.5; }
        .rec-context .rec-link-button { width: 100%; }
        .rec-model-details { margin-top: .75rem; border-top: 1px solid var(--rec-border); padding-top: .7rem; }
        .rec-model-details summary, .rec-why summary { min-height: 2.5rem; padding: .55rem 0; color: var(--rec-teal); font-weight: 750; cursor: pointer; }
        .rec-model-details p { margin: .45rem 0; font-size: .9rem; }
        .rec-prototype-note { margin: .7rem 0 0; color: var(--rec-muted); font-size: .85rem; line-height: 1.45; }
        .rec-layout { display: grid; grid-template-columns: minmax(0, 2fr) minmax(14rem, .78fr); align-items: start; gap: 1.25rem; margin-top: 2rem; }
        .rec-layout > * { min-width: 0; }
        .rec-main-column { min-width: 0; }
        .rec-section-heading { display: flex; justify-content: space-between; align-items: end; gap: 1rem; margin-bottom: 1rem; }
        .rec-section-heading h2, .rec-education-heading h2 { margin: 0; font-size: clamp(1.5rem, 3vw, 1.9rem) !important; line-height: 1.2 !important; }
        .rec-section-heading p { flex: 1 1 20rem; min-width: 0; max-width: none; margin: .35rem 0 0; color: var(--rec-muted); }
        .rec-count { color: var(--rec-muted); font-size: .9rem; white-space: nowrap; }
        .rec-filters { display: flex; flex-wrap: wrap; gap: .55rem; min-width: 0; margin: 0 0 1rem; }
        .recommendations-page .rec-filters > button.rec-filter { position: relative; isolation: isolate; display: inline-flex; min-height: 2.75rem !important; align-items: center; justify-content: center; gap: .5rem; overflow: hidden; border: 1px solid var(--rec-border) !important; border-radius: 999px !important; padding: .45rem .85rem !important; background-color: var(--rec-surface) !important; background-image: none !important; color: var(--rec-ink) !important; font: inherit !important; font-size: .875rem !important; font-weight: 650 !important; line-height: 1.2; cursor: pointer; }
        .recommendations-page .rec-filters > button.rec-filter[aria-pressed="true"] { border: 2px solid var(--rec-teal) !important; background-color: var(--rec-teal) !important; background-image: none !important; color: var(--cp-on-primary, #fff) !important; font-weight: 750 !important; }
        .rec-filter-icon, .rec-filter-label, .rec-filter-count { position: relative; z-index: 1; flex: 0 0 auto; }
        .rec-filter-icon { display: inline-flex; align-items: center; justify-content: center; }
        .rec-filter-label { white-space: nowrap; }
        .rec-filter-count { display: inline-flex; min-width: 1.45rem; min-height: 1.45rem; align-items: center; justify-content: center; border-radius: 999px; padding: .1rem .38rem; background: color-mix(in srgb, var(--rec-teal) 10%, var(--rec-surface)); color: var(--rec-teal); font-size: .75rem; font-weight: 750; font-variant-numeric: tabular-nums; }
        .recommendations-page .rec-filters > button.rec-filter[aria-pressed="true"] .rec-filter-count { background: color-mix(in srgb, var(--cp-on-primary, #fff) 18%, var(--rec-teal)); color: var(--cp-on-primary, #fff); }
        .rec-filter-ripple { position: absolute; z-index: 0; display: block; width: var(--ripple-diameter); height: var(--ripple-diameter); left: var(--ripple-x); top: var(--ripple-y); border-radius: 50%; background: color-mix(in srgb, var(--rec-teal) 18%, transparent); opacity: 0; pointer-events: none; transform: translate(-50%, -50%) scale(0); animation: rec-filter-ripple 700ms cubic-bezier(.2, .65, .3, 1) forwards; }
        .recommendations-page .rec-filters > button.rec-filter[aria-pressed="true"] .rec-filter-ripple { background: color-mix(in srgb, var(--cp-on-primary, #fff) 28%, transparent); }
        @keyframes rec-filter-ripple { 0% { opacity: .42; transform: translate(-50%, -50%) scale(0); } 100% { opacity: 0; transform: translate(-50%, -50%) scale(1); } }
        .rec-results-status { min-height: 1.25rem; margin: -.5rem 0 .8rem; color: var(--rec-muted); font-size: .85rem; }
        .rec-drawer { position: relative; isolation: isolate; width: 100%; min-width: 0; padding-bottom: .6rem; }
        .rec-card-grid { position: relative; width: 100%; min-width: 0; }
        .js [data-rec-cards] > .rec-card:not(.is-active):not(.is-returning) { display: none; }
        .rec-card { --rec-accent: var(--cp-brand-teal, #00804c); position: relative; min-width: 0; border: 1px solid var(--rec-border); border-top: 3px solid var(--rec-accent); border-radius: .9rem; padding: 1.1rem 1.2rem 1rem; background: var(--rec-surface); box-shadow: 0 .75rem 1.6rem rgb(32 48 46 / 12%), 0 .15rem .35rem rgb(32 48 46 / 6%); }
        .rec-card[data-category="nutrition"] { --rec-accent: #c57b50; }
        .rec-card[data-category="physical_activity"] { --rec-accent: #4b927a; }
        .rec-card[data-category="general_wellbeing"] { --rec-accent: #5580ac; }
        .rec-card[data-category="follow_up"] { --rec-accent: #74828a; }
        .rec-card.is-active { z-index: 10; width: calc(100% - 1rem); margin-inline: auto; }
        .rec-card-header { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .55rem; }
        .rec-card-number { flex: 0 0 auto; margin: 0; border: 1px solid var(--rec-border); border-radius: 999px; padding: .25rem .55rem; background: var(--rec-soft); color: var(--rec-muted); font-size: .68rem; font-weight: 750; font-variant-numeric: tabular-nums; letter-spacing: .06em; }
        .rec-card-topline { display: flex; min-width: 0; align-items: center; gap: .55rem; margin: 0; }
        .rec-category-icon { display: grid; width: 2.25rem; height: 2.25rem; flex: 0 0 auto; place-items: center; border-radius: .65rem; background: color-mix(in srgb, var(--rec-accent) 15%, white); color: var(--rec-accent); font-weight: 850; }
        .rec-category-label { color: var(--rec-ink); font-size: .74rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        .rec-card h3 { margin: .55rem 0 .7rem; padding: 0; color: var(--rec-ink); font-size: 1.3rem !important; line-height: 1.32 !important; overflow-wrap: anywhere; }
        .rec-guidance { margin: .45rem 0 .7rem; line-height: 1.6; overflow-wrap: anywhere; white-space: pre-line; }
        .rec-card .rec-article-link { display: inline-block; margin: .2rem 0 .45rem; font-weight: 700; }
        .rec-active-tab { position: absolute; top: -1.15rem; left: 1.1rem; z-index: 11; border: 1px solid color-mix(in srgb, var(--rec-accent) 45%, var(--rec-border)); border-bottom: 0; border-radius: .6rem .6rem 0 0; padding: .28rem .8rem .38rem; background: var(--rec-surface); color: color-mix(in srgb, var(--rec-accent) 78%, var(--rec-ink)); font-size: .7rem; font-weight: 750; letter-spacing: .035em; white-space: nowrap; }
        .rec-drawer-well { position: relative; height: var(--drawer-height, 10rem); margin: -.35rem 0 0; overflow: hidden; border: 1px solid color-mix(in srgb, var(--rec-border) 78%, var(--rec-teal)); border-radius: .9rem .9rem 1.05rem 1.05rem; background: linear-gradient(180deg, color-mix(in srgb, var(--rec-soft) 82%, var(--rec-surface)), var(--rec-soft)); box-shadow: inset 0 .6rem 1.25rem rgb(32 48 46 / 8%), 0 .75rem 1.2rem rgb(32 48 46 / 8%); }
        .rec-drawer-back { position: absolute; z-index: 0; inset: .65rem .8rem 2rem; border: 1px solid color-mix(in srgb, var(--rec-border) 72%, var(--rec-teal)); border-radius: .8rem .8rem .4rem .4rem; background: color-mix(in srgb, var(--rec-surface) 76%, var(--rec-soft)); box-shadow: inset 0 .4rem .8rem rgb(32 48 46 / 6%); pointer-events: none; }
        .rec-drawer-side { position: absolute; z-index: 2; top: .7rem; bottom: 1.7rem; width: 1rem; border: 1px solid color-mix(in srgb, var(--rec-border) 68%, var(--rec-teal)); background: color-mix(in srgb, var(--rec-teal) 9%, var(--rec-soft)); box-shadow: inset 0 0 .55rem rgb(32 48 46 / 5%); pointer-events: none; }
        .rec-drawer-side--left { left: .4rem; border-radius: .6rem 0 0 .5rem; }
        .rec-drawer-side--right { right: .4rem; border-radius: 0 .6rem .5rem 0; }
        .rec-drawer-stack { position: absolute; inset: 0; min-width: 0; }
        .rec-stack-card-shape { --stack-accent: var(--cp-brand-teal, #00804c); position: absolute; top: var(--stack-top, 2rem); left: var(--stack-left, 4%); z-index: var(--stack-layer, 1); width: 91%; height: 8.5rem; border: 1px solid color-mix(in srgb, var(--stack-accent) 24%, var(--rec-border)); border-top: 2px solid color-mix(in srgb, var(--stack-accent) 70%, var(--rec-border)); border-radius: .75rem .75rem .35rem .35rem; background: var(--rec-surface); box-shadow: 0 .1rem .25rem rgb(32 48 46 / 5%); pointer-events: none; transition: transform .2s ease, box-shadow .2s ease; }
        .rec-stack-card-shape[data-category="nutrition"] { --stack-accent: #c57b50; }
        .rec-stack-card-shape[data-category="physical_activity"] { --stack-accent: var(--cp-brand-teal, #4b927a); }
        .rec-stack-card-shape[data-category="general_wellbeing"] { --stack-accent: var(--cp-brand-blue, #5580ac); }
        .rec-stack-card-shape[data-category="follow_up"] { --stack-accent: var(--cp-muted, #74828a); }
        .rec-drawer-tabs { position: absolute; z-index: 12; inset: 0; pointer-events: none; }
        .recommendations-page .rec-drawer-tabs > .rec-stack-tab[hidden], .recommendations-page .rec-drawer-stack > .rec-stack-card-shape[hidden] { display: none !important; }
        .rec-stack-tab.secondary { --stack-accent: var(--cp-brand-teal, #00804c); position: absolute; top: var(--tab-top, .65rem); left: var(--tab-left, 2%); display: inline-flex; width: min(22rem, 42%); min-width: 0; min-height: 2rem !important; align-items: center; justify-content: flex-start; gap: .55rem; border: 1px solid color-mix(in srgb, var(--stack-accent) 35%, var(--rec-border)) !important; border-bottom-color: transparent !important; border-top: 2px solid color-mix(in srgb, var(--stack-accent) 78%, var(--rec-border)) !important; border-radius: .62rem .62rem 0 0 !important; padding: .3rem .55rem .34rem !important; background: var(--rec-surface) !important; background-image: none !important; color: var(--rec-ink) !important; font: inherit !important; font-size: .75rem !important; font-weight: 650 !important; line-height: 1.2 !important; text-align: left; cursor: pointer; box-shadow: 0 1px 2px rgb(32 48 46 / 5%); pointer-events: auto; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease, background-color .2s ease; }
        .rec-stack-tab[data-category="nutrition"] { --stack-accent: #c57b50; }
        .rec-stack-tab[data-category="physical_activity"] { --stack-accent: var(--cp-brand-teal, #4b927a); }
        .rec-stack-tab[data-category="general_wellbeing"] { --stack-accent: var(--cp-brand-blue, #5580ac); }
        .rec-stack-tab[data-category="follow_up"] { --stack-accent: var(--cp-muted, #74828a); }
        .rec-stack-tab[aria-pressed="true"] { background-color: color-mix(in srgb, var(--stack-accent) 6%, var(--rec-surface)) !important; box-shadow: 0 1px 3px rgb(32 48 46 / 8%); }
        .rec-stack-tab-topline { display: flex; width: 100%; min-width: 0; align-items: center; justify-content: flex-start; gap: .4rem; color: color-mix(in srgb, var(--stack-accent) 78%, var(--rec-ink)); font-size: .72rem; font-weight: 750; letter-spacing: .015em; text-transform: uppercase; }
        .rec-stack-tab-label { min-width: 0; overflow-wrap: anywhere; }
        .rec-drawer-tabs .rec-stack-tab.secondary:hover, .rec-drawer-tabs .rec-stack-tab.secondary:focus-visible { z-index: 30; transform: translateY(-.22rem); border-color: var(--stack-accent) !important; border-bottom-color: transparent !important; background: var(--rec-surface) !important; color: var(--rec-ink) !important; box-shadow: 0 2px 5px rgb(32 48 46 / 8%); }
        .rec-stack-card-shape.is-peeking { transform: translateY(-.32rem); box-shadow: 0 .35rem .8rem rgb(32 48 46 / 10%); }
        .rec-drawer-front { position: absolute; z-index: 8; right: 0; bottom: 0; left: 0; display: flex; min-height: 4.15rem; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; border: 1px solid color-mix(in srgb, var(--rec-border) 72%, var(--rec-teal)); border-radius: .3rem .3rem 1rem 1rem; padding: .45rem 1rem .5rem; background: linear-gradient(180deg, color-mix(in srgb, var(--rec-surface) 82%, var(--rec-soft)), color-mix(in srgb, var(--rec-soft) 88%, var(--rec-teal))); box-shadow: 0 -.35rem .95rem rgb(32 48 46 / 9%), inset 0 1px 0 rgb(255 255 255 / 92%); pointer-events: none; }
        .rec-drawer-nameplate { border: 1px solid color-mix(in srgb, var(--rec-border) 72%, var(--rec-teal)); border-radius: .35rem; padding: .3rem .75rem; background: color-mix(in srgb, var(--rec-surface) 92%, var(--rec-soft)); color: var(--rec-muted); font-size: .62rem; font-weight: 800; letter-spacing: .12em; white-space: nowrap; }
        .rec-drawer-handle { width: 4.1rem; height: .62rem; border: 1px solid color-mix(in srgb, var(--rec-border) 55%, var(--rec-teal)); border-radius: .25rem .25rem .55rem .55rem; background: color-mix(in srgb, var(--rec-teal) 30%, var(--rec-surface)); box-shadow: inset 0 1px 2px rgb(32 48 46 / 10%), 0 2px 3px rgb(32 48 46 / 12%); }
        .rec-drawer-well.is-empty .rec-drawer-back { inset: .5rem .8rem 1.25rem; }
        .rec-drawer-well.is-empty .rec-drawer-side { bottom: 1rem; }
        .rec-drawer-navigation { display: flex; align-items: center; justify-content: center; gap: 1rem; margin: .85rem 0 .25rem; }
        .recommendations-page button.rec-drawer-nav-button.secondary { display: inline-flex; width: 2.85rem; min-width: 2.85rem; min-height: 2.85rem !important; align-items: center; justify-content: center; border: 1px solid color-mix(in srgb, var(--rec-border) 70%, var(--rec-teal)) !important; border-radius: 999px !important; padding: .4rem !important; background: color-mix(in srgb, var(--rec-surface) 82%, var(--rec-soft)) !important; background-image: none !important; color: var(--rec-teal) !important; box-shadow: 0 1px 3px rgb(32 48 46 / 6%); cursor: pointer; }
        .recommendations-page button.rec-drawer-nav-button.secondary:disabled { opacity: .5 !important; background: var(--rec-soft) !important; color: var(--rec-muted) !important; box-shadow: none; cursor: not-allowed; }
        .recommendations-page button.rec-drawer-nav-button.secondary:hover:not(:disabled) { border-color: var(--rec-teal) !important; background: var(--rec-surface) !important; }
        .rec-drawer-nav-button .rec-nav-icon { display: inline-flex; }
        .rec-drawer-nav-button[data-rec-previous] .rec-nav-icon { transform: rotate(90deg); }
        .rec-drawer-nav-button[data-rec-next] .rec-nav-icon { transform: rotate(-90deg); }
        .rec-drawer-position { min-width: 4.75rem; color: var(--rec-muted); font-size: .82rem; font-weight: 800; font-variant-numeric: tabular-nums; text-align: center; }
        .rec-drawer-helper { margin: .65rem 0 0; color: var(--rec-muted); font-size: .85rem; text-align: center; }
        .rec-sr-only { position: absolute !important; width: 1px !important; height: 1px !important; overflow: hidden !important; clip: rect(0, 0, 0, 0) !important; white-space: nowrap !important; clip-path: inset(50%) !important; }
        @layer base {
            .recommendations-page .rec-filters > button.rec-filter.secondary { min-height: 2.75rem !important; border: 1px solid var(--rec-border) !important; border-radius: 999px !important; padding: .45rem .85rem !important; background: var(--rec-surface) !important; background-image: none !important; color: var(--rec-ink) !important; font: inherit !important; font-size: .875rem !important; font-weight: 650 !important; }
            .recommendations-page .rec-filters > button.rec-filter.secondary[aria-pressed="true"] { border: 2px solid var(--rec-teal) !important; background: var(--rec-teal) !important; background-image: none !important; color: var(--cp-on-primary, #fff) !important; font-weight: 750 !important; }
            .recommendations-page .rec-filters > button.rec-filter.secondary:not([aria-pressed="true"]):hover { border-color: color-mix(in srgb, var(--rec-teal) 42%, var(--rec-border)) !important; background: color-mix(in srgb, var(--rec-teal) 6%, var(--rec-surface)) !important; color: var(--rec-ink) !important; }
            .recommendations-page .rec-drawer-tabs > button.rec-stack-tab.secondary { min-height: 2rem !important; border: 1px solid color-mix(in srgb, var(--stack-accent) 35%, var(--rec-border)) !important; border-bottom-color: transparent !important; border-top: 2px solid color-mix(in srgb, var(--stack-accent) 78%, var(--rec-border)) !important; border-radius: .62rem .62rem 0 0 !important; padding: .3rem .55rem .34rem !important; background: var(--rec-surface) !important; background-image: none !important; color: var(--rec-ink) !important; font-family: inherit !important; font-size: .75rem !important; font-weight: 650 !important; line-height: 1.2 !important; }
            .recommendations-page .rec-drawer-tabs > button.rec-stack-tab.secondary[aria-pressed="true"] { background: color-mix(in srgb, var(--stack-accent) 6%, var(--rec-surface)) !important; }
            .recommendations-page .rec-drawer-tabs > button.rec-stack-tab.secondary:hover, .recommendations-page .rec-drawer-tabs > button.rec-stack-tab.secondary:focus-visible { border-color: var(--stack-accent) !important; border-bottom-color: transparent !important; background: var(--rec-surface) !important; color: var(--rec-ink) !important; }
            .recommendations-page button.rec-drawer-nav-button.secondary { width: 2.85rem !important; min-width: 2.85rem !important; min-height: 2.85rem !important; border: 1px solid color-mix(in srgb, var(--rec-border) 70%, var(--rec-teal)) !important; border-radius: 999px !important; padding: .4rem !important; background: color-mix(in srgb, var(--rec-surface) 82%, var(--rec-soft)) !important; color: var(--rec-teal) !important; }
            .recommendations-page button.rec-drawer-nav-button.secondary:disabled { background: var(--rec-soft) !important; color: var(--rec-muted) !important; }
        }
        .rec-why { border-top: 1px solid var(--rec-border); margin-top: .55rem; }
        .rec-why summary { color: var(--rec-ink); }
        .rec-why summary { display: flex; align-items: center; justify-content: space-between; gap: .75rem; list-style: none; }
        .rec-why summary::-webkit-details-marker { display: none; }
        .rec-why summary::after { width: .55rem; height: .55rem; flex: 0 0 auto; border-right: 2px solid var(--rec-teal); border-bottom: 2px solid var(--rec-teal); content: ''; transform: rotate(45deg) translateY(-.12rem); transition: transform .18s ease; }
        .rec-why[open] summary::after { transform: rotate(225deg) translate(-.08rem, -.05rem); }
        .rec-why p { margin: .1rem 0 0; color: var(--rec-muted); line-height: 1.55; white-space: pre-line; overflow-wrap: anywhere; }
        .rec-sidebar { display: grid; gap: .8rem; }
        .rec-sidebar-card { border: 1px solid var(--rec-border); border-radius: .9rem; padding: 1rem; background: var(--rec-soft); }
        .rec-sidebar-card h3, .rec-education-panel h3 { margin: 0 0 .5rem; font-size: 1.15rem !important; line-height: 1.3 !important; }
        .rec-sidebar-card p { margin: .4rem 0; color: var(--rec-muted); line-height: 1.55; }
        .rec-preference-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin: .7rem 0; padding: 0; list-style: none; }
        .rec-preference-chips li { border: 1px solid var(--rec-border); border-radius: 999px; padding: .3rem .6rem; background: var(--rec-surface); font-size: .8rem; }
        .rec-education { margin-top: 2rem; border-top: 1px solid var(--rec-border); padding-top: 1.5rem; }
        .rec-education-heading { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: .8rem; }
        .rec-education-heading p { flex: 1 1 20rem; min-width: 0; max-width: none; margin: .25rem 0 0; color: var(--rec-muted); }
        .rec-education-panel { display: flex; align-items: center; justify-content: space-between; gap: 1rem; border: 1px solid var(--rec-border); border-radius: .9rem; padding: 1.2rem; background: linear-gradient(110deg, var(--rec-soft), var(--rec-surface)); }
        .rec-education-panel > div { flex: 1 1 auto; min-width: 0; }
        .rec-education-panel h3 { margin-bottom: .35rem; }
        .rec-education-panel p { margin: 0; color: var(--rec-muted); line-height: 1.5; }
        .recommendations-page .rec-education-panel .rec-primary-link { flex: 0 0 auto; white-space: nowrap; }
        .rec-safety-notice { width: 100%; margin: 1.2rem 0 0; border-left: 4px solid var(--rec-teal); border-radius: .25rem .7rem .7rem .25rem; padding: .85rem 1rem; background: var(--rec-soft); color: var(--rec-muted); }
        .rec-safety-notice p { max-width: none; margin: 0; color: inherit; line-height: 1.55; }
        .rec-empty-overview { background: linear-gradient(120deg, var(--rec-soft), var(--rec-surface)); }
        .rec-empty-recommendations { margin-top: 1.2rem; }
        @media (max-width: 58rem) { .rec-layout { grid-template-columns: minmax(0, 1fr); } .rec-sidebar { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 58rem) { .rec-stack-tab.secondary { width: 47%; } }
        @media (max-width: 46rem) { .rec-intro { align-items: flex-start; flex-direction: column; } .rec-overview { grid-template-columns: minmax(0, 1fr); } .rec-context { order: 2; } .rec-stack-card-shape { width: 92%; height: 7rem; } .rec-stack-tab.secondary { width: 80%; } .rec-sidebar { grid-template-columns: minmax(0, 1fr); } .rec-drawer-navigation { gap: .65rem; } .rec-section-heading, .rec-education-heading, .rec-education-panel { align-items: flex-start; flex-direction: column; } .rec-section-heading p, .rec-education-heading p { flex: 0 1 auto; } .recommendations-page .rec-education-panel .rec-primary-link { align-self: flex-start; } .rec-count { white-space: normal; } }
        @media (max-width: 22rem) { .recommendations-page { width: min(calc(100% - 1.25rem), 75rem); } .rec-panel, .rec-card, .rec-sidebar-card { padding: .85rem; } .rec-link-button, .rec-primary-link { width: 100%; } .rec-drawer-nameplate { padding-inline: .4rem; font-size: .55rem; } .rec-drawer-handle { width: 2rem; } .recommendations-page button.rec-drawer-nav-button { min-width: 0; flex: 1; padding-inline: .35rem !important; } .rec-drawer-position { min-width: 3.8rem; } }
        @media (prefers-reduced-motion: no-preference) {
            .rec-card { transition: opacity .28s ease, transform .55s cubic-bezier(.22, .75, .28, 1), box-shadow .2s ease; }
            .rec-card.is-entering { animation: rec-card-extract .72s cubic-bezier(.22, .75, .28, 1) both; }
            .rec-drawer.is-initializing .rec-card.is-entering { animation-delay: .86s; }
            .rec-card.is-returning { position: absolute; z-index: 7; top: 0; right: 1%; left: 1%; animation: rec-card-return-to-drawer .68s cubic-bezier(.55, 0, .78, .25) both; pointer-events: none; }
            .rec-drawer.is-ready .rec-stack-card-shape { animation: rec-stack-enter .42s ease-out both; animation-delay: calc(var(--stack-order, 0) * 45ms); }
            .rec-card:hover { box-shadow: 0 .35rem 1rem rgb(32 48 46 / 8%); }
            .rec-stack-tab:hover, .rec-stack-tab:focus-visible { transform: translateY(-.18rem); }
            .rec-filter { transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease, color .15s ease; }
            .recommendations-page .rec-filters > button.rec-filter:not([aria-pressed="true"]):hover { border-color: color-mix(in srgb, var(--rec-teal) 42%, var(--rec-border)) !important; background-color: color-mix(in srgb, var(--rec-teal) 6%, var(--rec-surface)) !important; color: var(--rec-ink) !important; }
            @keyframes rec-stack-enter { from { opacity: .25; translate: 0 .65rem; } to { opacity: 1; translate: 0 0; } }
            @keyframes rec-card-extract { from { opacity: .75; transform: translateY(5.2rem) scale(.985); } to { opacity: 1; transform: translateY(0) scale(1); } }
            @keyframes rec-card-return-to-drawer { to { opacity: .2; transform: translateY(5.4rem) scale(.975); } }
        }
        @media (prefers-reduced-motion: reduce) { .rec-card, .rec-stack-card-shape, .rec-stack-tab, .rec-filter, .rec-drawer-nav-button, .rec-drawer, .rec-why summary::after { animation: none !important; transition: none !important; } }
        @media (prefers-reduced-motion: reduce) { .rec-filter-ripple { display: none; animation: none; } }
        @media print { .recommendations-page { width: 100%; padding: 0; } .rec-intro .rec-link-button, .rec-filters, .rec-results-status, .rec-sidebar, .rec-education-panel a, .rec-drawer-well, .rec-drawer-navigation, .rec-drawer-helper { display: none !important; } .rec-layout, .rec-overview { display: block; } .rec-panel, .rec-card, .rec-education-panel { break-inside: avoid; box-shadow: none; margin-bottom: .6rem; } .rec-card-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem; } .rec-card, .rec-card.is-returning { position: static !important; opacity: 1 !important; transform: none !important; animation: none !important; } .js [data-rec-cards] > .rec-card, [data-rec-cards] > [hidden] { display: block !important; } .rec-model-details > *, .rec-why > * { display: block !important; } .rec-model-details summary, .rec-why summary { list-style: none; } .rec-safety-notice { break-inside: avoid; } }
    </style>
</head>
<body class="carepulse-experience carepulse-authenticated">
<a class="skip-link" href="#main-content">Skip to content</a>
<x-app-navigation :unread-notification-count="$unreadNotificationCount" />
<main id="main-content" class="experience-main">

    @php
        $items = $recommendation?->items ?? collect();
        $snapshot = $recommendation?->preferences_snapshot ?? [];
        $categoryLabels = [
            'nutrition' => 'Nutrition',
            'physical_activity' => 'Physical activity',
            'follow_up' => 'Follow-up',
            'general_wellbeing' => 'General wellbeing',
        ];
        $categories = $items->filter(fn ($item) => is_string($item->category) && trim($item->category) !== '')
            ->groupBy(fn ($item) => $item->category)
            ->map(fn ($categoryItems, $category) => [
                'key' => $category,
                'label' => $categoryLabels[$category] ?? \Illuminate\Support\Str::headline($category),
                'count' => $categoryItems->count(),
            ])->values();
        $hasConfiguredPreferences = ($snapshot['health_goal'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['food_pattern'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['movement_interest'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['exercise_ability'] ?? 'no_preference') !== 'no_preference'
            || ($snapshot['dietary_restrictions'] ?? ['none']) !== ['none'];
        $preferenceChips = [];
        foreach ([
            'health_goal' => \App\Models\User::HEALTH_GOALS,
            'food_pattern' => \App\Models\User::FOOD_PATTERNS,
            'movement_interest' => \App\Models\User::MOVEMENT_INTERESTS,
            'exercise_ability' => \App\Models\User::EXERCISE_ABILITIES,
        ] as $preferenceKey => $options) {
            $value = $snapshot[$preferenceKey] ?? null;
            if (is_string($value) && $value !== 'no_preference' && isset($options[$value])) {
                $preferenceChips[] = $options[$value];
            }
        }
        foreach (($snapshot['dietary_restrictions'] ?? []) as $restriction) {
            if (is_string($restriction) && $restriction !== 'none' && isset(\App\Models\User::DIETARY_RESTRICTIONS[$restriction])) {
                $label = \App\Models\User::DIETARY_RESTRICTIONS[$restriction];
                if ($restriction === 'other' && filled($snapshot['dietary_restriction_other'] ?? null)) {
                    $label .= ': '.$snapshot['dietary_restriction_other'];
                }
                $preferenceChips[] = $label;
            }
        }
    @endphp

    <div class="recommendations-page" data-recommendations-page>
        <header class="rec-intro">
            <div class="rec-intro-copy">
                <p class="rec-eyebrow">Your personalised guidance</p>
                <h1>My Recommendations</h1>
                <p class="rec-lead">Explore practical guidance from your saved assessment and preferences.</p>
                <p class="rec-editorial">Small steps. Personal to you.</p>
            </div>
            <a class="rec-link-button" href="{{ route('profile.preferences.edit') }}">My Preferences <span aria-hidden="true">↗</span></a>
        </header>

        <section class="rec-overview" aria-label="Recommendation overview">
            @if ($recommendation && $items->isNotEmpty())
                @php
                    $firstItem = $items->first();
                @endphp
                <article class="rec-panel rec-feature">
                    <span class="rec-kicker">A place to begin</span>
                    <h2>{{ $firstItem->title }}</h2>
                    <p>Explore this suggestion and the rest of your guidance at your own pace.</p>
                    <a class="rec-primary-link" href="#recommendations-list">Explore your guidance <span aria-hidden="true">↓</span></a>
                </article>
                <aside class="rec-panel rec-context" aria-labelledby="rec-assessment-heading">
                    <h2 id="rec-assessment-heading">Your saved assessment</h2>
                    @if ($prediction)
                        <p class="rec-context-date">{{ $prediction->assessment_date ? $prediction->assessment_date->format('j M Y') : 'Assessment date not available' }}</p>
                        <a class="rec-link-button" href="{{ route('prediction.show', $prediction->id) }}">View assessment <span aria-hidden="true">↗</span></a>
                        <details class="rec-model-details">
                            <summary>Model details</summary>
                            @if ($prediction->predicted_outcome !== null)
                                <p><strong>Saved model classification:</strong> {{ $prediction->predicted_outcome === 1 ? 'Positive model classification (1)' : 'Negative model classification (0)' }}</p>
                            @endif
                            @if ($prediction->model_name === 'cdc_random_forest')
                                @if ($prediction->model_score !== null)<p><strong>Saved model score:</strong> {{ number_format($prediction->model_score, 4) }}</p>@endif
                                @if ($prediction->classification_threshold !== null)<p><strong>Decision threshold:</strong> {{ number_format($prediction->classification_threshold, 4) }}</p>@endif
                                <p>This page reuses the saved Random Forest classification and model score. The score is not a calibrated clinical probability and does not represent an individual's probability of developing diabetes.</p>
                            @else
                                @if ($prediction->probability_of_outcome_1 !== null)<p><strong>Saved model probability for dataset outcome class 1:</strong> {{ number_format($prediction->probability_of_outcome_1 * 100, 1) }}%</p>@endif
                                <p>This page reuses the existing saved model result. It does not calculate risk independently or create a new diagnosis.</p>
                            @endif
                            <p><a href="{{ route('prediction.show', $prediction->id) }}">Read the saved assessment and its interpretation</a></p>
                        </details>
                    @else
                        <p>Saved assessment details are unavailable.</p>
                    @endif
                    <p class="rec-prototype-note">CarePulse is a preventive-health research prototype. This guidance is not a diagnosis.</p>
                </aside>
            @elseif (! $recommendation)
                <section class="rec-panel rec-feature rec-empty-overview" data-guide-target="recommendation-cards" data-guide-state="no-result">
                    <span class="rec-kicker">Getting started</span>
                    <h2>No saved assessment yet</h2>
                    <p>Complete a health assessment first so CarePulse can use your saved result together with your preferences.</p>
                    <a class="rec-primary-link" href="{{ route('prediction.create') }}">Start a health assessment</a>
                </section>
                <aside class="rec-panel rec-context"><h2>Your assessment</h2><p>Assessment details will appear here when a saved result is available.</p></aside>
            @else
                <section class="rec-panel rec-feature rec-empty-overview" data-guide-target="recommendation-cards" data-guide-state="no-matches">
                    <span class="rec-kicker">A place to begin</span>
                    <h2>No matching guidance is available yet</h2>
                    <p>CarePulse could not find an active rule for this saved result and preference snapshot.</p>
                </section>
                <aside class="rec-panel rec-context"><h2>Your saved assessment</h2><p class="rec-context-date">{{ $prediction?->assessment_date ? $prediction->assessment_date->format('j M Y') : 'Assessment date not available' }}</p>@if ($prediction)<a class="rec-link-button" href="{{ route('prediction.show', $prediction->id) }}">View assessment <span aria-hidden="true">↗</span></a>@endif<p class="rec-prototype-note">CarePulse is a preventive-health research prototype. This guidance is not a diagnosis.</p></aside>
            @endif
        </section>

        @if ($recommendation && $items->isNotEmpty())
            <div class="rec-layout">
                <section class="rec-main-column" id="recommendations-list" aria-labelledby="recommendations-heading">
                    <div class="rec-section-heading">
                        <div><h2 id="recommendations-heading">Your recommendations</h2><p>Browse each suggestion at your own pace.</p></div>
                        <span class="rec-count">{{ $items->count() }} {{ \Illuminate\Support\Str::plural('suggestion', $items->count()) }}</span>
                    </div>

                    @if ($categories->isNotEmpty())
                        <div class="rec-filters" role="group" aria-label="Filter recommendations by category" data-rec-filters hidden>
                            <button class="rec-filter secondary" type="button" data-rec-filter="all" aria-pressed="true"><span class="rec-filter-icon"><x-icon name="records" size="16" /></span><span class="rec-filter-label">All</span><span class="rec-filter-count">{{ $items->count() }}</span></button>
                            @foreach ($categories as $category)
                                @php
                                    $filterIcon = match ($category['key']) {
                                        'physical_activity' => 'walking',
                                        'follow_up' => 'calendar',
                                        'nutrition' => 'apple',
                                        'general_wellbeing' => 'heart-pulse',
                                        default => 'leaf',
                                    };
                                @endphp
                                <button class="rec-filter secondary" type="button" data-rec-filter="{{ $category['key'] }}" aria-pressed="false"><span class="rec-filter-icon"><x-icon name="{{ $filterIcon }}" size="16" /></span><span class="rec-filter-label">{{ $category['label'] }}</span><span class="rec-filter-count">{{ $category['count'] }}</span></button>
                            @endforeach
                        </div>
                        <p class="rec-results-status" aria-live="polite" data-rec-status></p>
                    @endif

                    <div class="rec-drawer" data-rec-drawer>
                    <div class="rec-card-grid" data-rec-cards>
                        @foreach ($items as $item)
                            @php
                                $categoryKey = is_string($item->category) ? $item->category : '';
                                $categoryLabel = $categoryLabels[$categoryKey] ?? ($categoryKey !== '' ? \Illuminate\Support\Str::headline($categoryKey) : 'Guidance');
                                    $categoryIcon = match ($categoryKey) {
                                        'physical_activity' => 'walking',
                                        'follow_up' => 'calendar',
                                        'nutrition' => 'apple',
                                        'general_wellbeing' => 'heart-pulse',
                                        default => 'leaf',
                                    };
                            @endphp
                            <article class="rec-card{{ $loop->first ? ' is-active' : '' }}" @if ($loop->first) data-guide-target="recommendation-cards" @endif data-rec-index="{{ $loop->index }}" @if ($categoryKey !== '') data-category="{{ $categoryKey }}" @endif aria-current="{{ $loop->first ? 'true' : 'false' }}">
                                <span class="rec-active-tab" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }} · {{ \Illuminate\Support\Str::upper($categoryLabel) }}</span>
                                <div class="rec-card-header"><div class="rec-card-topline"><span class="rec-category-icon" aria-hidden="true"><x-icon name="{{ $categoryIcon }}" size="16" /></span><span class="rec-category-label">{{ $categoryLabel }}</span></div><span class="rec-card-number">REC {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span></div>
                                <h3 tabindex="-1">{{ $item->title }}</h3>
                                <p class="rec-guidance">{{ $item->recommendation_text }}</p>
                                @if ($item->educationArticle)
                                    <a class="rec-article-link" href="{{ route('education.show', $item->educationArticle) }}">Learn more</a>
                                @endif
                                <details class="rec-why">
                                    <summary>Why this was suggested</summary>
                                    <p>{{ $item->explanation }}</p>
                                </details>
                            </article>
                        @endforeach
                    </div>
                    <div class="rec-drawer-well" data-rec-well>
                        <div class="rec-drawer-back" aria-hidden="true"></div>
                        <span class="rec-drawer-side rec-drawer-side--left" aria-hidden="true"></span>
                        <span class="rec-drawer-side rec-drawer-side--right" aria-hidden="true"></span>
                        <div class="rec-drawer-stack" data-rec-stack aria-hidden="true"></div>
                        <div class="rec-drawer-tabs" data-rec-tabs role="group" aria-label="Choose a recommendation"></div>
                        <div class="rec-drawer-front" aria-hidden="true"><span class="rec-drawer-nameplate">YOUR GUIDANCE FILES</span><span class="rec-drawer-handle"></span></div>
                    </div>
                    <div class="rec-drawer-navigation" data-rec-navigation role="group" aria-label="Recommendation navigation">
                        <button class="rec-drawer-nav-button secondary" type="button" data-rec-previous aria-label="Previous recommendation"><span class="rec-nav-icon"><x-icon name="chevron-down" size="18" /></span></button>
                        <span class="rec-drawer-position" data-rec-position aria-live="polite">01 / {{ str_pad((string) $items->count(), 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="rec-sr-only" data-rec-announcement aria-live="polite"></span>
                        <button class="rec-drawer-nav-button secondary" type="button" data-rec-next aria-label="Next recommendation"><span class="rec-nav-icon"><x-icon name="chevron-down" size="18" /></span></button>
                    </div>
                    <p class="rec-drawer-helper">Select a file to explore your personalised guidance.</p>
                    </div>
                </section>

                <aside class="rec-sidebar" aria-label="About your recommendations">
                    <section class="rec-sidebar-card">
                        <h3>Made around your choices</h3>
                        @if ($hasConfiguredPreferences && $preferenceChips !== [])
                            <p>These saved preferences are part of the inputs used to select general guidance.</p>
                            <ul class="rec-preference-chips">@foreach ($preferenceChips as $chip)<li>{{ $chip }}</li>@endforeach</ul>
                        @elseif ($hasConfiguredPreferences)
                            <p>Your saved choices are included in the selection process for general guidance.</p>
                        @else
                            <p>No preferences are set yet. Review My Preferences if you want to save choices for future recommendations.</p>
                        @endif
                        <p><a href="{{ route('profile.preferences.edit') }}">Review My Preferences ↗</a></p>
                        @if ($hasConfiguredPreferences)<p class="rec-prototype-note">Dietary restrictions and exercise ability are self-reported preferences, not confirmed medical conditions.</p>@endif
                    </section>
                    <section class="rec-sidebar-card">
                        <h3>Understand the why</h3>
                        <p>Open “Why this was suggested” on a card to read the explanation provided with that suggestion.</p>
                    </section>
                </aside>
            </div>
        @elseif ($recommendation)
            <section class="rec-panel rec-empty-recommendations" aria-label="No matching guidance" data-guide-target="recommendation-cards" data-guide-state="no-matches"><h2>No matching guidance is available yet</h2><p>CarePulse could not find an active rule for this saved result and preference snapshot.</p></section>
        @endif

        <section class="rec-education" aria-labelledby="rec-education-heading">
            <div class="rec-education-heading"><div><h2 id="rec-education-heading">Keep learning, in your own way</h2><p>Explore supporting health education.</p></div></div>
            <article class="rec-education-panel"><div><h3>Explore Health Education</h3><p>Browse the existing collection of published general health education articles.</p></div><a class="rec-primary-link" href="{{ route('education.index') }}">Browse articles <span aria-hidden="true">↗</span></a></article>
        </section>

        @if ($recommendation)
            <aside class="rec-safety-notice" role="note"><p>CarePulse provides general preventive health guidance based on your saved preferences and model classification. These suggestions are for health-awareness and educational purposes only and do not constitute a medical diagnosis, treatment plan or substitute for advice from a qualified healthcare professional.</p></aside>
        @endif
    </div>
</main>
<x-footer />
<script>
    (() => {
        const page = document.querySelector('[data-recommendations-page]');
        const filters = page?.querySelector('[data-rec-filters]');
        const cards = [...(page?.querySelectorAll('[data-rec-cards] > .rec-card') ?? [])];
        const drawer = page?.querySelector('[data-rec-drawer]');
        const stack = page?.querySelector('[data-rec-stack]');
        const tabs = page?.querySelector('[data-rec-tabs]');
        const well = page?.querySelector('[data-rec-well]');
        const previousButton = page?.querySelector('[data-rec-previous]');
        const nextButton = page?.querySelector('[data-rec-next]');
        const positionIndicator = page?.querySelector('[data-rec-position]');
        const selectionAnnouncement = page?.querySelector('[data-rec-announcement]');
        const drawerHelper = page?.querySelector('.rec-drawer-helper');
        const status = page?.querySelector('[data-rec-status]');
        const explanationDetails = [...(page?.querySelectorAll('details') ?? [])];
        window.addEventListener('beforeprint', () => explanationDetails.forEach((detail) => {
            detail.dataset.wasOpenForPrint = String(detail.open);
            detail.open = true;
        }));
        window.addEventListener('afterprint', () => explanationDetails.forEach((detail) => {
            detail.open = detail.dataset.wasOpenForPrint === 'true';
            delete detail.dataset.wasOpenForPrint;
        }));
        if (!(filters instanceof HTMLElement) || !(drawer instanceof HTMLElement) || !(stack instanceof HTMLElement) || !(tabs instanceof HTMLElement) || !(well instanceof HTMLElement) || !(previousButton instanceof HTMLButtonElement) || !(nextButton instanceof HTMLButtonElement) || !(positionIndicator instanceof HTMLElement) || cards.length === 0) return;

        const buttons = [...filters.querySelectorAll('[data-rec-filter]')];
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const cardTabs = new Map();
        const cardShapes = new Map();
        const returnTimers = new Map();
        const filteredOut = new Set();
        let activeCard = cards.find((card) => card.classList.contains('is-active')) || cards[0];

        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.recFilter === 'all')));

        cards.forEach((card, index) => {
            const category = card.querySelector('.rec-category-label')?.textContent.trim() || 'Guidance';
            const title = card.querySelector('h3')?.textContent.trim() || `Recommendation ${index + 1}`;
            const tab = document.createElement('button');
            const shape = document.createElement('span');
            const topline = document.createElement('span');
            const categoryLabel = document.createElement('span');

            tab.type = 'button';
            // The shared button stylesheet applies primary green to every button
            // unless it has the secondary class. Keep these semantic buttons in
            // that exception so the paper-tab styles below can take effect.
            tab.className = 'rec-stack-tab secondary';
            tab.dataset.recSelect = String(index);
            if (card.dataset.category) tab.dataset.category = card.dataset.category;
            tab.setAttribute('aria-label', `Show recommendation ${index + 1}: ${title}`);
            tab.setAttribute('aria-pressed', String(card === activeCard));
            shape.className = 'rec-stack-card-shape';
            shape.dataset.stackIndex = String(index);
            shape.setAttribute('aria-hidden', 'true');
            if (card.dataset.category) shape.dataset.category = card.dataset.category;
            topline.className = 'rec-stack-tab-topline';
            categoryLabel.textContent = `${String(index + 1).padStart(2, '0')} \u00b7 ${category}`;
            categoryLabel.className = 'rec-stack-tab-label';
            topline.append(categoryLabel);
            tab.append(topline);
            stack.append(shape);
            tabs.append(tab);
            cardTabs.set(card, tab);
            cardShapes.set(card, shape);
            card.hidden = card !== activeCard;
            card.inert = card !== activeCard;
            if (card !== activeCard) card.setAttribute('aria-hidden', 'true');
            card.setAttribute('aria-current', String(card === activeCard));
        });

        const visibleCards = () => cards.filter((card) => !filteredOut.has(card));

        const syncNavigation = () => {
            const visible = visibleCards();
            const activeIndex = activeCard ? visible.indexOf(activeCard) : -1;
            const position = activeIndex < 0 ? 0 : activeIndex + 1;
            const count = visible.length;
            positionIndicator.textContent = `${String(position).padStart(2, '0')} / ${String(count).padStart(2, '0')}`;
            if (selectionAnnouncement) {
                const title = activeCard?.querySelector('h3')?.textContent.trim();
                selectionAnnouncement.textContent = title && activeIndex >= 0
                    ? `${title}, recommendation ${position} of ${count}.`
                    : 'No recommendations in this category.';
            }
            previousButton.disabled = activeIndex <= 0;
            nextButton.disabled = activeIndex < 0 || activeIndex >= count - 1;
        };

        const syncStack = () => {
            const visible = visibleCards();
            const stackCards = visible.filter((card) => card !== activeCard && !returnTimers.has(card));
            const isMobile = window.matchMedia('(max-width: 46rem)').matches;
            const isTablet = !isMobile && window.matchMedia('(max-width: 58rem)').matches;
            const maxVisibleTabs = 7;
            const activeIndex = Math.max(0, visible.indexOf(activeCard));
            const shownCount = Math.min(stackCards.length, maxVisibleTabs);
            const windowStart = Math.max(0, Math.min(activeIndex - Math.floor(shownCount / 2), stackCards.length - shownCount));
            const tabLeft = isMobile ? [2, 10, 18] : (isTablet ? [2, 51] : [2, 29, 56]);
            const shapeLeft = isMobile ? [2, 4, 6] : (isTablet ? [3, 5] : [2, 4, 6]);
            const tabStep = 2.1;
            const tabTopStart = .55;
            const lastTabTop = tabTopStart + Math.max(0, shownCount - 1) * tabStep;
            const height = shownCount ? Math.max(6.5, lastTabTop + 1.95 + 4.15 + .7) : 6.25;
            well.style.setProperty('--drawer-height', `${height}rem`);
            well.classList.toggle('is-empty', shownCount === 0);
            if (drawerHelper) {
                drawerHelper.textContent = stackCards.length > maxVisibleTabs
                    ? `Showing stacked files ${windowStart + 1}-${windowStart + shownCount} of ${stackCards.length}. Use Previous and Next to browse all recommendations.`
                    : 'Select a file to explore your personalised guidance.';
            }

            cards.forEach((card) => {
                const tab = cardTabs.get(card);
                const shape = cardShapes.get(card);
                const stackCardIndex = stackCards.indexOf(card);
                const stackIndex = stackCardIndex - windowStart;
                const tabIsVisible = stackCardIndex >= windowStart && stackCardIndex < windowStart + shownCount;
                tab.hidden = !tabIsVisible;
                shape.hidden = !tabIsVisible;
                shape.classList.remove('is-peeking');
                tab.setAttribute('aria-pressed', String(card === activeCard));
                if (!tabIsVisible) return;

                const lane = stackIndex % tabLeft.length;
                shape.style.setProperty('--stack-top', `${tabTopStart + stackIndex * tabStep + 1.65}rem`);
                shape.style.setProperty('--stack-left', `${shapeLeft[lane]}%`);
                shape.style.setProperty('--stack-layer', String(Math.min(stackIndex + 1, 7)));
                shape.style.setProperty('--stack-order', String(stackIndex));
                tab.style.setProperty('--tab-top', `${tabTopStart + stackIndex * tabStep}rem`);
                tab.style.setProperty('--tab-left', `${tabLeft[lane]}%`);
            });
            syncNavigation();
        };

        const activateCard = (nextCard, animate = true, focusActive = false) => {
            if (!(nextCard instanceof HTMLElement) || filteredOut.has(nextCard) || nextCard === activeCard) return;

            drawer.classList.remove('is-initializing');
            const previousCard = activeCard;
            activeCard = nextCard;
            const nextTimer = returnTimers.get(nextCard);
            if (nextTimer) window.clearTimeout(nextTimer);
            returnTimers.delete(nextCard);
            nextCard.classList.remove('is-returning');
            const previousTimer = returnTimers.get(previousCard);
            if (previousTimer) window.clearTimeout(previousTimer);
            if (previousCard) {
                previousCard.classList.remove('is-active', 'is-entering', 'is-returning');
                previousCard.removeAttribute('data-guide-target');
                previousCard.setAttribute('aria-current', 'false');
                previousCard.inert = true;
                previousCard.setAttribute('aria-hidden', 'true');

                if (animate && !reduceMotion.matches && !previousCard.hidden) {
                    previousCard.classList.add('is-returning');
                    returnTimers.set(previousCard, window.setTimeout(() => {
                        if (activeCard !== previousCard) previousCard.hidden = true;
                        previousCard.classList.remove('is-returning');
                        returnTimers.delete(previousCard);
                        syncStack();
                    }, 720));
                } else {
                    previousCard.hidden = true;
                }
            }

            nextCard.hidden = false;
            nextCard.inert = false;
            nextCard.removeAttribute('aria-hidden');
            nextCard.classList.remove('is-returning', 'is-entering');
            nextCard.classList.add('is-active');
            nextCard.setAttribute('data-guide-target', 'recommendation-cards');
            nextCard.setAttribute('aria-current', 'true');
            if (focusActive) nextCard.querySelector('h3')?.focus({ preventScroll: true });
            if (animate && !reduceMotion.matches) {
                requestAnimationFrame(() => nextCard.classList.add('is-entering'));
                const clearEntering = () => nextCard.classList.remove('is-entering');
                nextCard.addEventListener('animationend', clearEntering, { once: true });
                window.setTimeout(clearEntering, 800);
            }
            syncStack();
        };

        tabs.addEventListener('click', (event) => {
            const tab = event.target instanceof Element ? event.target.closest('[data-rec-select]') : null;
            if (!(tab instanceof HTMLButtonElement) || !tabs.contains(tab)) return;
            const nextCard = cards[Number(tab.dataset.recSelect)];
            activateCard(nextCard, true, event.detail === 0);
        });

        const peekFromEvent = (event, shouldPeek) => {
            const tab = event.target instanceof Element ? event.target.closest('[data-rec-select]') : null;
            if (!(tab instanceof HTMLButtonElement) || !tabs.contains(tab)) return;
            const card = cards[Number(tab.dataset.recSelect)];
            if (card === activeCard) return;
            cardShapes.get(card)?.classList.toggle('is-peeking', shouldPeek);
        };
        tabs.addEventListener('pointerover', (event) => {
            if (event.pointerType !== 'touch') peekFromEvent(event, true);
        });
        tabs.addEventListener('pointerout', (event) => {
            if (event.pointerType === 'touch') return;
            const leavingTab = event.target instanceof Element ? event.target.closest('[data-rec-select]') : null;
            const enteringTab = event.relatedTarget instanceof Element ? event.relatedTarget.closest('[data-rec-select]') : null;
            if (leavingTab && leavingTab === enteringTab) return;
            peekFromEvent(event, false);
        });
        tabs.addEventListener('focusin', (event) => peekFromEvent(event, true));
        tabs.addEventListener('focusout', (event) => peekFromEvent(event, false));

        previousButton.addEventListener('click', () => {
            const visible = visibleCards();
            const index = visible.indexOf(activeCard);
            if (index > 0) activateCard(visible[index - 1]);
        });
        nextButton.addEventListener('click', () => {
            const visible = visibleCards();
            const index = visible.indexOf(activeCard);
            if (index >= 0 && index < visible.length - 1) activateCard(visible[index + 1]);
        });

        window.addEventListener('resize', syncStack, { passive: true });
        syncStack();
        drawer.classList.add('is-ready', 'is-initializing');
        window.setTimeout(() => drawer.classList.remove('is-initializing'), 1800);
        if (!reduceMotion.matches) {
            const initialCard = activeCard;
            initialCard.classList.add('is-entering');
            const clearInitialEntering = () => initialCard.classList.remove('is-entering');
            initialCard.addEventListener('animationend', clearInitialEntering, { once: true });
            window.setTimeout(clearInitialEntering, 1800);
        }
        filters.hidden = false;
        if (filters.dataset.rippleInitialized !== 'true') {
            filters.dataset.rippleInitialized = 'true';
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            const addRipple = (button, x, y) => {
                if (reduceMotion.matches) return;

                const rect = button.getBoundingClientRect();
                const distanceX = Math.max(x, rect.width - x);
                const distanceY = Math.max(y, rect.height - y);
                const diameter = Math.hypot(distanceX, distanceY) * 2;
                const ripple = document.createElement('span');
                ripple.className = 'rec-filter-ripple';
                ripple.setAttribute('aria-hidden', 'true');
                ripple.style.setProperty('--ripple-x', `${x}px`);
                ripple.style.setProperty('--ripple-y', `${y}px`);
                ripple.style.setProperty('--ripple-diameter', `${diameter}px`);

                let timeoutId;
                const cleanup = () => {
                    ripple.removeEventListener('animationend', cleanup);
                    window.clearTimeout(timeoutId);
                    ripple.remove();
                };
                ripple.addEventListener('animationend', cleanup, { once: true });
                button.append(ripple);
                timeoutId = window.setTimeout(cleanup, 900);
            };

            filters.addEventListener('pointerdown', (event) => {
                if (!event.isPrimary) return;
                const button = event.target instanceof Element ? event.target.closest('[data-rec-filter]') : null;
                if (!(button instanceof HTMLButtonElement) || !filters.contains(button)) return;
                const rect = button.getBoundingClientRect();
                addRipple(button, event.clientX - rect.left, event.clientY - rect.top);
            }, { passive: true });

            filters.addEventListener('keydown', (event) => {
                if (event.repeat || (event.key !== 'Enter' && event.key !== ' ')) return;
                const button = event.target instanceof Element ? event.target.closest('[data-rec-filter]') : null;
                if (!(button instanceof HTMLButtonElement) || !filters.contains(button)) return;
                const rect = button.getBoundingClientRect();
                addRipple(button, rect.width / 2, rect.height / 2);
            });
        }
        buttons.forEach((button) => button.addEventListener('click', () => {
            const category = button.dataset.recFilter;
            returnTimers.forEach((timer) => window.clearTimeout(timer));
            returnTimers.clear();
            cards.forEach((card) => {
                card.classList.remove('is-returning', 'is-entering');
                card.hidden = card !== activeCard;
                card.inert = card !== activeCard;
                if (card === activeCard) {
                    card.removeAttribute('aria-hidden');
                } else {
                    card.setAttribute('aria-hidden', 'true');
                    card.classList.remove('is-active');
                }
            });
            filteredOut.clear();
            const visibleCount = cards.reduce((count, card) => {
                const visible = category === 'all' || card.dataset.category === category;
                if (!visible) filteredOut.add(card);
                return count + Number(visible);
            }, 0);
            const nextCard = activeCard && !filteredOut.has(activeCard)
                ? activeCard
                : cards.find((card) => !filteredOut.has(card));
            if (nextCard && nextCard !== activeCard) {
                activateCard(nextCard, false);
            } else if (!nextCard && activeCard) {
                activeCard.hidden = true;
                activeCard.inert = true;
                activeCard.setAttribute('aria-hidden', 'true');
                activeCard.classList.remove('is-active');
                activeCard.removeAttribute('data-guide-target');
                activeCard.setAttribute('aria-current', 'false');
                activeCard = null;
                syncStack();
            } else {
                syncStack();
            }
            buttons.forEach((option) => option.setAttribute('aria-pressed', String(option === button)));
            if (status) status.textContent = `Showing ${visibleCount} of ${cards.length} recommendations.`;
        }));
        if (status) status.textContent = `Showing all ${cards.length} recommendations.`;
    })();
</script>
</body>
</html>
