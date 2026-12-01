# Translucent 3D WebGL Textures & Typography Sliders

1. **Translucent 3D Atmospheric Textures**:
   - Render text glyphs to Canvas 2D using multi-stop RGBA gradients with graduated alpha stops (e.g., $0.88 \rightarrow 0.72 \rightarrow 0.52 \rightarrow 0.28$) instead of solid fills.
   - Combine with a subtle frosted glass highlight stroke (`lineWidth: 1.5`, translucent outline) and deep rim contour.
   - Material configuration: `transparent: true`, `depthTest: true`, `depthWrite: false`.
   - Scale opacity dynamically in the frame loop by a user-controlled alpha multiplier:
     `g.material.opacity = e * userAlpha * Math.max(0, 1 - near * 1.05)`.

2. **Typography Control Sliders**:
   - Implement discrete stepper range sliders (`<input type="range" min="1" max="N" step="1">`) with dedicated real-time value badges.
   - Decouple 2D DOM font switching (`document.documentElement.dataset.leftStyle = s`) from WebGL 3D mesh reconstruction (`rebuildWordmark(s)`).
   - Provide an independent continuous alpha/transparency slider alongside font steppers so users can dial the visual density of 3D shaders directly in real time.
