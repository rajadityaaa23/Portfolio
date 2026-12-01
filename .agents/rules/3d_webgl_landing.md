# 3D WebGL Landing Page Transitions

- When converting a project to use a standalone 3D / WebGL landing page as the primary `/` route:
  - Immediately remove conflicting legacy 2D animations and components from the main route.
  - If backing up legacy files within the repository directory, ensure `tsconfig.json` excludes the backup directory (and `out`) to avoid compilation failures (`error TS2307`).
  - Enhance the 3D scene with zero-dependency Web Audio API procedural acoustics, dynamic lighting mode controls, and responsive navigation docks.
