<!-- BEGIN:nextjs-agent-rules -->

## This is NOT the Next.js you know

This version has breaking changes — APIs, conventions, and file structure may all differ from your training data. Read the relevant guide in `node_modules/next/dist/docs/` (resolved from this file's directory; in monorepos the `next` package may not be visible from the repo root) before writing any code. Heed deprecation notices.

This block is written and re-added by `next dev` — verify at `node_modules/next/dist/server/lib/generate-agent-files.js`. Removing it from a diff only re-creates the uncommitted change; committing it with your work keeps the tree clean.

<!-- END:nextjs-agent-rules -->

## Portfolio Localization & Physics Invariants

1. **English Language Exclusivity**:
   - Every user-facing string, badge, tag, section numeral subtitle, and footer note must be written exclusively in English.
   - Never inject Japanese, Chinese, or non-English characters for aesthetic or thematic accents.

2. **Interactive Surface Physics**:
   - The Technical Expertise cards and hero components rely on real-time WebGL cloth/water rippling simulations (`createCloth`).
   - When updating card contents, metrics, or graphs, ensure the content is rendered into dynamic canvas plates that integrate with the WebGL wave equations so cursor movement generates tactile lake-water ripples.

3. **High-Performance Motion, RAF & Asset Invariants**:
   - **GPU-Composited Animations Only**: In all CSS keyframes and transitions, only animate `transform` and `opacity`. Never animate `box-shadow`, `border-color`, or `filter: blur()` directly in continuous loops. Pre-render glows into pseudo-elements and animate opacity. *(Narrow approved exception: `.mask-name` / `@keyframes crimson-sheen-sweep` animates `background-position` on two short hero display words with mirrored stops, decoupled from entrance/hover transforms and culled offscreen via `wireAnimationCulling()`.)*
   - **Settled & Event-Driven RAF Loops**: Every `requestAnimationFrame` loop (tilt lerp, cursor tracking) must have a convergence threshold (e.g. `diff < 0.01`) and sleep when stationary. Disable desktop cursor loops on coarse pointer / touch devices.
   - **Asset & Image Budgets**: Optimize all WebP textures to retina display dimensions (1.5x max layout width) at 80–82% quality to prevent multi-megabyte payload bloat.

4. **Accessibility & Resource Delivery Invariants**:
   - **Permitted ARIA Role Attributes**: Never apply `aria-label` or `aria-labelledby` to generic container elements (`<span>`, `<div>`) without an explicit non-generic ARIA role. Always place accessible labels on the enclosing semantic landmark or heading element (`<h1>`–`<h6>`, `<button>`, `<nav>`).
   - **Strict Sequential Heading Hierarchy**: Never skip heading levels. Sub-sections within an `<h2>` block must use `<h3>`, never jumping directly to `<h4>`.
   - **Asynchronous Font Loading**: All external and local font stylesheets must be loaded with non-render-blocking preload syntax (`rel="preload" as="style"` with `<noscript>` fallback) to preserve sub-second First Contentful Paint (FCP).

