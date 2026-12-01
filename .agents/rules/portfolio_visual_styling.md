# Visual Polish: Specular Image Shimmers & Ambient Backlights

1. **Photo Protection Invariant**:
   - Never apply persistent linear or radial gradients over portrait photography that divide or desaturate the face.
   - Any specular glint or shimmer must use a narrow gradient beam (`mix-blend-mode: screen`), sweeping across and fading out, followed by a rest pause.
   - Keep shimmer beams restricted to upper/perimeter regions (`pointer-events: none`).

2. **Ambient Breathing Calibration**:
   - For breathing palettes, prefer minimal glow: backlight opacity between 0.35 and 0.55 with 28px–32px blur.
   - Synchronize breathing scale (`0.97` to `1.05`) with a 4s–5.5s organic ease cycle (`ease-in-out alternate`).
   - Default to clean, integrated aesthetics rather than invasive UI switcher buttons unless specifically requested.

3. **Foreground Framing vs. Interactive Content**:
   - Decorative, fixed foreground near-plane elements (e.g. `#fg-sky` at `z-index: 52`) must never obscure interactive cards, skill bars, or text.
   - Elevate the stacking context of interactive card matrices (e.g. `.skills-matrix { position: relative; z-index: 55 !important; }`) above the near plane.

4. **Card Artwork Composition & Optimization**:
   - For image cards with text overlays, compose artworks with a darkened, uncluttered bottom-left quadrant (~35%) to maintain typography readability naturally.
   - Export artwork assets in WebP format at ~80 quality to maintain crisp high-DPI visuals while adhering to lightweight performance budgets (< 350 KB for lead heroes, < 200 KB for secondary cards).
