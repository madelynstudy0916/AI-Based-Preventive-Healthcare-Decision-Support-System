# CarePulse Frontend Design System

This guide applies to the Laravel Blade CarePulse application. Use the existing Vite and Tailwind 4 asset pipeline. All frontend changes must reuse these shared semantic tokens and components rather than adding page-specific visual systems.

## Visual language and colours

Use a calm, clear, trustworthy healthcare interface with warm off-white page backgrounds, white surfaces, dark readable text, restrained teal/blue accents, consistent spacing, and modest rounded corners. Use the system sans-serif stack and do not load a remote font.

Brand palette:

- Teal `#3B8780`
- Blue `#5580AC`
- Light blue `#89B3D8`
- Lavender `#BDAEFF`
- Gold `#DEAC4C`
- Pale green `#D6F2BA`
- Warm off-white `#FAF7F5`

Accessible interface tokens:

- Primary button `#32756F`, white text; hover `#28635E`
- Links `#3F6388`
- Main text `#20302E`
- Supporting text `#596763`
- Surface `#FFFFFF`
- Decorative border `#DCE5E1`
- Input border `#758C85`
- Selected background `#E8F3F0`

Use the semantic status tokens from `resources/css/app.css` for success, information, warning, and error states. Status must always have text or an icon/label and must not rely on colour alone.

Charts use the shared `--cp-chart-grid`, `--cp-chart-axis`, and `--cp-chart-series-1` through `--cp-chart-series-4` tokens. Keep line style/markers and a readable data table alongside colour so series remain distinguishable.

## Typography and spacing

Use one system sans-serif stack. Body and form-control text is `1rem`; labels, help text, and buttons are `.875rem`. Page titles are `2rem` on desktop and `1.75rem` on mobile. Section titles are `1.5rem`; card titles are `1.25rem`. Use rem units and allow browser text enlargement.

Spacing scale: `.25rem`, `.5rem`, `.75rem`, `1rem`, `1.5rem`, `2rem`, `3rem`, `4rem`.

Controls have an `.5rem` radius and a minimum `2.75rem` height. Cards have a `.75rem` radius, `1.5rem` desktop padding, and `1rem` mobile padding.

## Responsive and accessible interaction

Support 320, 390, 768, 1024, and 1440 CSS-pixel widths, and 200% zoom. Navigation must wrap or collapse accessibly. Stack cards and forms on narrow viewports; contain wide tables in a labelled horizontal-scroll region. Charts must retain a readable data-table equivalent.

Every control needs a visible keyboard focus style, an accessible name, a usable hit target, and an explicit disabled state. Forms must retain their existing names, methods, actions, CSRF tokens, validation and error behaviour. Show validation and success messages with an accessible status/alert role. Prevent accidental duplicate submissions without hiding the form's progress state. Dialogs, if introduced, must support Escape where appropriate, initial focus, focus containment, and focus restoration.

Use semantic headings in order, descriptive link/button labels, adequate contrast, and non-colour status cues. Respect reduced motion. Do not change medical meaning, prediction scores, route access, or server-side data behaviour for presentation purposes.

## Shared implementation

- Central tokens, typography, focus styles, responsive rules, and reusable base styles live in `resources/css/app.css`.
- Shared browser behaviour lives in `resources/js/app.js`.
- Reuse Blade layouts and components in `resources/views/layouts` and `resources/views/components`.
- User, authentication, public, and admin surfaces use their respective shared layout/navigation components.
- Preserve the supplied logo artwork and aspect ratio. If whitespace prevents use in navigation, only crop outer whitespace in a separate copy; never recolour or redraw the artwork.
- Preserve report/PDF print readability. Do not require external assets to render a PDF.
