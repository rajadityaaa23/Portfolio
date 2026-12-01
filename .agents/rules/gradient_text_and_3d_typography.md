# Gradient Text & 3D Architecture Typography

1. **Leaf Text Targeting for Gradient Text**:
   - When using `-webkit-background-clip: text` on headings split with word/line masks, never apply the background gradient to intermediate parent mask containers (such as `.word-mask`).
   - Intermediate wrappers lacking direct text nodes cause WebKit/Blink to render solid rectangular gradient fills.
   - Always target the innermost text node (`.word`, `span.tx-leaf`).
   - Explicitly enforce `background: none !important; -webkit-background-clip: border-box !important;` on parent mask spans.

2. **3D World Wordmarks & Architectural Depth**:
   - Place 3D typography meshes behind foreground props (e.g., gates, trees, archways) using negative Z-offsets (e.g. $Z = -1.8$ behind a gate at $Z = 0$).
   - Set `depthTest: true` and `depthWrite: false` on letter mesh materials so geometry occludes letterforms naturally without alpha-sorting artifacts.
   - Animate letters with phase-shifted sine waves keyed to scroll progress to create undulating depth and height movements.
