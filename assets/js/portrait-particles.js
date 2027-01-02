/* ============================================================================
 * Interactive Portrait Particle Engine (Zero Dependencies)
 * Renders #portraitImg as crisp discrete Canvas 2D particles backed by
 * Float32Array physics buffers with border-seeded studio background removal,
 * dark/light theme adaptation, bidirectional scroll dispersion, pointer
 * repulsion/swirl, click ripple, auto-sleep, and adaptive FPS protection.
 * ============================================================================ */
(function () {
  'use strict';

  /* --------------------------------------------------------------------------
   * 1. Centralized Tuning Configuration
   * -------------------------------------------------------------------------- */
  const CONFIG = {
    tiers: {
      desktop: {
        gap: 3.2,
        minParticles: 6500,
        maxParticles: 9500,
        minRadius: 0.85,
        maxRadius: 1.95,
        maxDpr: 2,
        pointerRadius: 88,
        bleed: 56,
        spreadMin: 150,
        spreadMax: 320,
        haloEnabled: true,
      },
      tablet: {
        gap: 3.8,
        minParticles: 4500,
        maxParticles: 6500,
        minRadius: 0.9,
        maxRadius: 2.0,
        maxDpr: 1.75,
        pointerRadius: 72,
        bleed: 44,
        spreadMin: 120,
        spreadMax: 250,
        haloEnabled: true,
      },
      mobile: {
        gap: 4.4,
        minParticles: 2600,
        maxParticles: 4200,
        minRadius: 0.95,
        maxRadius: 2.05,
        maxDpr: 1.5,
        pointerRadius: 58,
        bleed: 32,
        spreadMin: 95,
        spreadMax: 200,
        haloEnabled: true,
      },
    },

    // Pointer interaction forces (60Hz-normalized per frame)
    repelStrength: 7.4,
    swirlStrength: 1.85,
    rippleStrength: 16.0,
    rippleSpeed: 280,       // px/s expansion speed
    rippleWidth: 38,        // px ring half-thickness
    rippleDuration: 0.65,   // seconds

    // Hover accent glow (pure Canvas circles, zero shadowBlur)
    glowEnabled: true,
    glowIntensity: 0.95,
    glowMaxDist: 34,        // displacement (px) that saturates accent tint
    glowTintThreshold: 0.08,
    glowHaloThreshold: 0.18,

    // Frame-rate independent spring-damper physics
    spring: 0.095,
    damping: 0.81,

    // Initial load assembly animation
    assembleDuration: 1500, // ms

    // Scroll dispersion calibration
    scrollStartOffset: 0.22,       // desktop: rect.top <= viewportH * 0.22
    scrollStartOffsetMobile: 0.18, // mobile:  rect.top <= viewportH * 0.18
    scrollRangePx: null,           // null = auto (~60% of stage height)
    scrollRangeFactor: 0.6,
    disperseScale: 1.0,
    scrollLerpSpeed: 8.5,

    // Outer white studio background flood-fill threshold (0..255)
    bgWhiteThreshold: 232,
    cornerAlphaOpaque: 200,

    // Auto-sleep & adaptive FPS guardrails
    sleepOffsetThreshold: 0.04,
    sleepVelThreshold: 0.04,
    adaptiveFpsFloor: 42,
    adaptiveFpsHoldSec: 1.2,

    // ResizeObserver debounce & width delta threshold
    resizeDebounceMs: 140,
    resizeWidthDeltaPx: 10,

    // DOM selectors
    stageId: 'portraitFlagStage',
    canvasId: 'portraitFlagCanvas',
    imgId: 'portraitImg',
    readyClass: 'is-particles-ready',
  };

  /* --------------------------------------------------------------------------
   * 2. Utilities & Color Parsing
   * -------------------------------------------------------------------------- */
  function clamp(v, lo, hi) {
    return v < lo ? lo : v > hi ? hi : v;
  }

  function lerp(a, b, t) {
    return a + (b - a) * t;
  }

  function easeOutCubic(t) {
    const u = 1 - t;
    return 1 - u * u * u;
  }

  function smoothstep(t) {
    return t * t * (3 - 2 * t);
  }

  // Deterministic PRNG so rebuilds stay visually stable
  function hash2D(x, y) {
    let h = Math.sin(x * 127.1 + y * 311.7) * 43758.5453123;
    return h - Math.floor(h);
  }

  function parseCssColor(raw, fallbackRgb) {
    if (!raw) return fallbackRgb;
    const s = String(raw).trim();
    if (!s) return fallbackRgb;

    if (s[0] === '#') {
      const hex = s.slice(1);
      if (hex.length === 3) {
        return [
          parseInt(hex[0] + hex[0], 16),
          parseInt(hex[1] + hex[1], 16),
          parseInt(hex[2] + hex[2], 16),
        ];
      }
      if (hex.length === 6) {
        return [
          parseInt(hex.slice(0, 2), 16),
          parseInt(hex.slice(2, 4), 16),
          parseInt(hex.slice(4, 6), 16),
        ];
      }
    }

    const m = s.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/i);
    if (m) {
      return [
        clamp(Math.round(parseFloat(m[1])), 0, 255),
        clamp(Math.round(parseFloat(m[2])), 0, 255),
        clamp(Math.round(parseFloat(m[3])), 0, 255),
      ];
    }

    return fallbackRgb;
  }

  function parseObjectPosition(raw) {
    // Matches CSS object-position like "center 16%", "50% 16%", etc.
    const parts = (raw || '50% 16%').trim().split(/\s+/);
    const parseAxis = (token, def) => {
      if (!token) return def;
      if (token === 'left' || token === 'top') return 0;
      if (token === 'center') return 0.5;
      if (token === 'right' || token === 'bottom') return 1;
      if (token.endsWith('%')) {
        const v = parseFloat(token);
        return Number.isFinite(v) ? clamp(v / 100, 0, 1) : def;
      }
      return def;
    };
    return {
      x: parseAxis(parts[0], 0.5),
      y: parseAxis(parts[1], 0.16),
    };
  }

  function getActiveTierName() {
    const w = window.innerWidth || document.documentElement.clientWidth || 1280;
    if (w >= 1024) return 'desktop';
    if (w >= 640) return 'tablet';
    return 'mobile';
  }

  function readTheme() {
    const docTheme = document.documentElement.getAttribute('data-theme');
    if (docTheme === 'light' || docTheme === 'dark') return docTheme;
    const bodyTheme = document.body && document.body.getAttribute('data-theme');
    if (bodyTheme === 'light' || bodyTheme === 'dark') return bodyTheme;
    return 'dark';
  }

  function readAccentRgb() {
    const styles = getComputedStyle(document.documentElement);
    const accent = styles.getPropertyValue('--accent');
    const vermilion = styles.getPropertyValue('--vermilion');
    const fallback = readTheme() === 'light' ? [224, 35, 28] : [239, 68, 68];
    return parseCssColor(accent || vermilion, parseCssColor(vermilion, fallback));
  }

  /* --------------------------------------------------------------------------
   * 3. Offscreen Sampling + Border-Seeded Flood-Fill Background Removal
   * -------------------------------------------------------------------------- */
  function buildOffscreenSource(img, boxW, boxH) {
    const w = Math.max(1, Math.round(boxW));
    const h = Math.max(1, Math.round(boxH));
    const off = document.createElement('canvas');
    off.width = w;
    off.height = h;
    const octx = off.getContext('2d', { willReadFrequently: true });
    if (!octx) return null;

    // Match exact CSS object-fit: cover; object-position: <pos>
    const imgStyle = getComputedStyle(img);
    const pos = parseObjectPosition(imgStyle.objectPosition || 'center 16%');
    const natW = img.naturalWidth || w;
    const natH = img.naturalHeight || h;
    const srcRatio = natW / natH;
    const dstRatio = w / h;

    let sx = 0;
    let sy = 0;
    let sw = natW;
    let sh = natH;

    if (srcRatio > dstRatio) {
      sw = natH * dstRatio;
      sx = (natW - sw) * pos.x;
    } else {
      sh = natW / dstRatio;
      sy = (natH - sh) * pos.y;
    }

    octx.clearRect(0, 0, w, h);
    octx.drawImage(img, sx, sy, sw, sh, 0, 0, w, h);

    let imgData;
    try {
      imgData = octx.getImageData(0, 0, w, h);
    } catch (err) {
      return null;
    }

    const data = imgData.data;
    const count = w * h;
    const thresh = CONFIG.bgWhiteThreshold;

    // Inspect 4 corners (3x3 sample each) to decide alpha vs studio white
    const corners = [
      [0, 0],
      [w - 3, 0],
      [0, h - 3],
      [w - 3, h - 3],
    ];
    let opaqueWhiteCorners = 0;
    let transparentCorners = 0;

    for (let c = 0; c < corners.length; c++) {
      const cx0 = clamp(corners[c][0], 0, Math.max(0, w - 1));
      const cy0 = clamp(corners[c][1], 0, Math.max(0, h - 1));
      let aSum = 0;
      let wSum = 0;
      let samples = 0;
      for (let dy = 0; dy < 3; dy++) {
        const yy = Math.min(h - 1, cy0 + dy);
        for (let dx = 0; dx < 3; dx++) {
          const xx = Math.min(w - 1, cx0 + dx);
          const idx = (yy * w + xx) * 4;
          const r = data[idx];
          const g = data[idx + 1];
          const b = data[idx + 2];
          const a = data[idx + 3];
          aSum += a;
          if (a >= CONFIG.cornerAlphaOpaque && r > thresh && g > thresh && b > thresh) {
            wSum++;
          }
          samples++;
        }
      }
      const avgA = aSum / samples;
      if (avgA < 128) transparentCorners++;
      else if (wSum / samples >= 0.7) opaqueWhiteCorners++;
    }

    // fgMask: 0.0 (background) .. 1.0 (solid foreground)
    const fgMask = new Float32Array(count);
    const bgMask = new Uint8Array(count);

    if (transparentCorners >= 2) {
      // Native alpha transparency: skip flood-fill
      for (let i = 0; i < count; i++) {
        const a = data[i * 4 + 3] / 255;
        fgMask[i] = a;
        bgMask[i] = a < 0.08 ? 1 : 0;
      }
    } else if (opaqueWhiteCorners >= 2) {
      // 4-corner + border-seeded BFS flood-fill for contiguous outer white bg
      const queue = new Int32Array(count);
      let head = 0;
      let tail = 0;

      const trySeed = (x, y) => {
        const p = y * w + x;
        if (bgMask[p]) return;
        const idx = p * 4;
        const r = data[idx];
        const g = data[idx + 1];
        const b = data[idx + 2];
        const a = data[idx + 3];
        if (a < 128 || (r > thresh && g > thresh && b > thresh)) {
          bgMask[p] = 1;
          queue[tail++] = p;
        }
      };

      // Seed top, bottom, left, right borders (4 corners included)
      for (let x = 0; x < w; x++) {
        trySeed(x, 0);
        trySeed(x, h - 1);
      }
      for (let y = 1; y < h - 1; y++) {
        trySeed(0, y);
        trySeed(w - 1, y);
      }

      // BFS flood-fill (4-connected prevents leaking diagonally through thin hair/suit)
      while (head < tail) {
        const p = queue[head++];
        const x = p % w;
        const y = (p - x) / w;
        if (x > 0) trySeed(x - 1, y);
        if (x < w - 1) trySeed(x + 1, y);
        if (y > 0) trySeed(x, y - 1);
        if (y < h - 1) trySeed(x, y + 1);
      }

      // Build soft mask + 1px anti-aliased boundary feather around outer hair/shoulders
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const p = y * w + x;
          if (bgMask[p]) {
            fgMask[p] = 0;
            continue;
          }
          const idx = p * 4;
          const a = data[idx + 3] / 255;
          let touchesBg = false;
          if (
            (x > 0 && bgMask[p - 1]) ||
            (x < w - 1 && bgMask[p + 1]) ||
            (y > 0 && bgMask[p - w]) ||
            (y < h - 1 && bgMask[p + w])
          ) {
            touchesBg = true;
          }

          if (touchesBg) {
            const minCh = Math.min(data[idx], data[idx + 1], data[idx + 2]);
            const whiteFactor = clamp((minCh - 175) / 80, 0, 1);
            fgMask[p] = a * lerp(0.88, 0.24, whiteFactor);
          } else {
            fgMask[p] = a;
          }
        }
      }
    } else {
      // Non-white opaque image: treat whole frame via alpha
      for (let i = 0; i < count; i++) {
        fgMask[i] = data[i * 4 + 3] / 255;
      }
    }

    // Per-pixel luminance (0..1)
    const lumField = new Float32Array(count);
    for (let i = 0; i < count; i++) {
      const idx = i * 4;
      lumField[i] = (0.299 * data[idx] + 0.587 * data[idx + 1] + 0.114 * data[idx + 2]) / 255;
    }

    // Lightweight Sobel edge magnitude (0..1) for eyes, brows, nose, mustache, jaw, collar
    const edgeField = new Float32Array(count);
    for (let y = 1; y < h - 1; y++) {
      const row = y * w;
      for (let x = 1; x < w - 1; x++) {
        const p = row + x;
        if (fgMask[p] <= 0.05) continue;
        const tl = lumField[p - w - 1];
        const tc = lumField[p - w];
        const tr = lumField[p - w + 1];
        const ml = lumField[p - 1];
        const mr = lumField[p + 1];
        const bl = lumField[p + w - 1];
        const bc = lumField[p + w];
        const br = lumField[p + w + 1];

        const gx = -tl + tr - 2 * ml + 2 * mr - bl + br;
        const gy = -tl - 2 * tc - tr + bl + 2 * bc + br;
        edgeField[p] = clamp(Math.sqrt(gx * gx + gy * gy) * 1.15, 0, 1);
      }
    }

    return {
      width: w,
      height: h,
      fgMask,
      lumField,
      edgeField,
    };
  }

  /* --------------------------------------------------------------------------
   * 4. Main Engine Initialization
   * -------------------------------------------------------------------------- */
  function createPortraitEngine() {
    const stage = document.getElementById(CONFIG.stageId);
    const canvas = document.getElementById(CONFIG.canvasId);
    const img = document.getElementById(CONFIG.imgId);
    if (!stage || !canvas || !img) return null;

    const ctx = canvas.getContext('2d', { alpha: true });
    if (!ctx) return null;

    const reduceMotionQuery = window.matchMedia
      ? window.matchMedia('(prefers-reduced-motion: reduce)')
      : null;
    let reducedMotion = reduceMotionQuery ? reduceMotionQuery.matches : false;

    // Runtime state
    let ready = false;
    let theme = readTheme();
    let accentRgb = readAccentRgb();
    let tierName = getActiveTierName();
    let tier = CONFIG.tiers[tierName];
    let boxWidth = 0;
    let boxHeight = 0;
    let bleed = tier.bleed;
    let dpr = 1;
    let lastBuiltWidth = 0;

    // Particle Float32Array buffers
    let count = 0;
    let homeX = new Float32Array(0);
    let homeY = new Float32Array(0);
    let posX = new Float32Array(0);
    let posY = new Float32Array(0);
    let velX = new Float32Array(0);
    let velY = new Float32Array(0);
    let dirX = new Float32Array(0);
    let dirY = new Float32Array(0);
    let spread = new Float32Array(0);
    let lumArr = new Float32Array(0);
    let edgeArr = new Float32Array(0);
    let fgArr = new Float32Array(0);
    let baseRadius = new Float32Array(0);
    let baseAlpha = new Float32Array(0);
    let delayArr = new Float32Array(0);

    // Animation & scroll state
    let rafId = null;
    let rafRunning = false;
    let lastTime = 0;
    let loadProgress = 0;
    let loadStartTime = 0;
    let scrollTarget = 0;
    let scrollCurrent = 0;

    // Pointer & ripple state
    let pointerActive = false;
    let pointerX = -9999;
    let pointerY = -9999;
    const ripple = {
      active: false,
      x: 0,
      y: 0,
      age: 0,
    };

    // Adaptive FPS state
    let haloEnabledRuntime = CONFIG.glowEnabled && tier.haloEnabled;
    let fpsAccumTime = 0;
    let fpsAccumFrames = 0;
    let lowFpsDuration = 0;

    // Resize debounce handle
    let resizeTimer = null;

    /* ------------------------------------------------------------------------
     * Read-only diagnostics object for verification & inspection
     * ------------------------------------------------------------------------ */
    const diagnostics = {
      get ready() { return ready; },
      get particleCount() { return count; },
      get tier() { return tierName; },
      get scrollTarget() { return Number(scrollTarget.toFixed(4)); },
      get scrollCurrent() { return Number(scrollCurrent.toFixed(4)); },
      get loadProgress() { return Number(loadProgress.toFixed(4)); },
      get rafRunning() { return rafRunning; },
      get haloEnabled() { return haloEnabledRuntime; },
      get theme() { return theme; },
      get disperseActive() { return scrollCurrent > 0.01 || scrollTarget > 0.01; },
      get reducedMotion() { return reducedMotion; },
      get bleed() { return bleed; },
      get boxWidth() { return boxWidth; },
      get boxHeight() { return boxHeight; },
      refresh: function () {
        theme = readTheme();
        accentRgb = readAccentRgb();
        updateScrollTarget();
        render();
        wake();
      },
    };
    window.__portraitParticles = diagnostics;

    /* ------------------------------------------------------------------------
     * Scroll Target Calculation (scrollY === 0 ALWAYS maps to exact 0)
     * ------------------------------------------------------------------------ */
    function computeScrollTarget() {
      const sy = window.scrollY || window.pageYOffset || 0;
      if (sy <= 2) return 0;

      const rect = stage.getBoundingClientRect();
      const viewportH = window.innerHeight || document.documentElement.clientHeight || 900;
      const startOffset =
        tierName === 'mobile' ? CONFIG.scrollStartOffsetMobile : CONFIG.scrollStartOffset;
      const startTop = viewportH * startOffset;
      const rangePx =
        CONFIG.scrollRangePx && CONFIG.scrollRangePx > 0
          ? CONFIG.scrollRangePx
          : Math.max(180, (rect.height || boxHeight || 360) * CONFIG.scrollRangeFactor);

      return clamp((startTop - rect.top) / rangePx, 0, 1);
    }

    function updateScrollTarget() {
      scrollTarget = computeScrollTarget();
    }

    /* ------------------------------------------------------------------------
     * Particle Field Sampling & Buffer Allocation
     * ------------------------------------------------------------------------ */
    function sampleCoordinates(source, gap) {
      const w = source.width;
      const h = source.height;
      const fg = source.fgMask;
      const pts = [];

      let rowIdx = 0;
      for (let y = gap * 0.5; y < h; y += gap) {
        const xOffset = (rowIdx & 1) ? gap * 0.5 : 0;
        const iy = clamp(Math.floor(y), 0, h - 1);
        for (let x = gap * 0.5 + xOffset; x < w; x += gap) {
          const ix = clamp(Math.floor(x), 0, w - 1);
          const p = iy * w + ix;
          const a = fg[p];
          if (a > 0.14) {
            pts.push(x, y, ix, iy);
          }
        }
        rowIdx++;
      }
      return pts;
    }

    function computeThemeDotStyle(lum, edge, fg) {
      const minR = tier.minRadius;
      const maxR = tier.maxRadius;
      if (theme === 'light') {
        // Light mode: darker regions get larger/denser charcoal dots; skin stays fine
        const inv = 1 - lum;
        const r = clamp(
          lerp(minR * 0.78, maxR * 1.05, Math.pow(inv, 0.78)) + edge * 0.36,
          minR * 0.68,
          maxR * 1.12
        );
        const alpha = clamp(
          lerp(0.36, 0.96, Math.pow(inv, 0.65)) + edge * 0.24,
          0.26,
          1.0
        ) * fg;
        return { r, alpha };
      }

      // Dark mode: scale with luminance PLUS floor for dark hair/suit/eyes boosted by Sobel edge
      const floorR = minR + edge * 0.26;
      const lumR = lerp(minR * 0.92, maxR, Math.pow(lum, 0.82)) + edge * 0.32;
      const r = clamp(Math.max(floorR, lumR), minR * 0.82, maxR * 1.12);
      const alpha = clamp(
        Math.max(0.46 + edge * 0.22, lerp(0.44, 0.96, Math.pow(lum, 0.72)) + edge * 0.22),
        0.34,
        1.0
      ) * fg;
      return { r, alpha };
    }

    function applyThemeAttributesToBuffers() {
      for (let i = 0; i < count; i++) {
        const s = computeThemeDotStyle(lumArr[i], edgeArr[i], fgArr[i]);
        baseRadius[i] = s.r;
        baseAlpha[i] = s.alpha;
      }
    }

    function buildBuffers(isInitialBoot) {
      const rect = stage.getBoundingClientRect();
      const nextW = Math.round(rect.width);
      const nextH = Math.round(rect.height);
      if (nextW < 24 || nextH < 24) return false;
      if (!img.complete || img.naturalWidth <= 0) return false;

      tierName = getActiveTierName();
      tier = CONFIG.tiers[tierName];
      boxWidth = nextW;
      boxHeight = nextH;
      lastBuiltWidth = nextW;
      bleed = tier.bleed;
      dpr = Math.min(window.devicePixelRatio || 1, tier.maxDpr);
      haloEnabledRuntime = CONFIG.glowEnabled && tier.haloEnabled;
      lowFpsDuration = 0;

      // Resize backing canvas buffer with bleed margin
      const totalW = boxWidth + bleed * 2;
      const totalH = boxHeight + bleed * 2;
      canvas.width = Math.max(1, Math.round(totalW * dpr));
      canvas.height = Math.max(1, Math.round(totalH * dpr));

      const source = buildOffscreenSource(img, boxWidth, boxHeight);
      if (!source) return false;

      // Auto-adjust gap so particle count stays within active tier bounds
      let gap = tier.gap;
      let pts = sampleCoordinates(source, gap);
      let ptCount = pts.length / 4;

      let guard = 0;
      while (ptCount > tier.maxParticles && guard < 8) {
        const ratio = Math.sqrt(ptCount / (tier.maxParticles * 0.94));
        gap = gap * Math.max(1.06, ratio);
        pts = sampleCoordinates(source, gap);
        ptCount = pts.length / 4;
        guard++;
      }

      guard = 0;
      while (ptCount < tier.minParticles && gap > 2.0 && guard < 6) {
        const ratio = Math.sqrt(ptCount / (tier.minParticles * 1.04));
        gap = Math.max(2.0, gap * Math.min(0.92, ratio));
        pts = sampleCoordinates(source, gap);
        ptCount = pts.length / 4;
        guard++;
      }

      count = ptCount;
      homeX = new Float32Array(count);
      homeY = new Float32Array(count);
      posX = new Float32Array(count);
      posY = new Float32Array(count);
      velX = new Float32Array(count);
      velY = new Float32Array(count);
      dirX = new Float32Array(count);
      dirY = new Float32Array(count);
      spread = new Float32Array(count);
      lumArr = new Float32Array(count);
      edgeArr = new Float32Array(count);
      fgArr = new Float32Array(count);
      baseRadius = new Float32Array(count);
      baseAlpha = new Float32Array(count);
      delayArr = new Float32Array(count);

      const cx = boxWidth * 0.5;
      const cy = boxHeight * 0.44;
      const maxDist = Math.hypot(cx, cy) || 1;
      const sw = source.width;

      for (let i = 0; i < count; i++) {
        const bx = pts[i * 4];
        const by = pts[i * 4 + 1];
        const ix = pts[i * 4 + 2];
        const iy = pts[i * 4 + 3];
        const pIdx = iy * sw + ix;

        // Tiny deterministic jitter prevents harsh grid moire while preserving crispness
        const jx = (hash2D(bx, by) - 0.5) * gap * 0.34;
        const jy = (hash2D(by + 17.3, bx + 41.9) - 0.5) * gap * 0.34;
        const hx = bx + jx;
        const hy = by + jy;

        homeX[i] = hx;
        homeY[i] = hy;

        const dx = hx - cx;
        const dy = hy - cy;
        const dist = Math.hypot(dx, dy) || 1;
        const angleJitter = (hash2D(bx + 3.7, by + 9.1) - 0.5) * 0.72;
        const cosJ = Math.cos(angleJitter);
        const sinJ = Math.sin(angleJitter);
        const nx = dx / dist;
        const ny = dy / dist;

        dirX[i] = nx * cosJ - ny * sinJ;
        dirY[i] = nx * sinJ + ny * cosJ;

        const randSpread = hash2D(bx * 1.13 + 5.1, by * 1.27 + 2.9);
        spread[i] = lerp(tier.spreadMin, tier.spreadMax, randSpread);

        const lum = source.lumField[pIdx];
        const edge = source.edgeField[pIdx];
        const fg = source.fgMask[pIdx];

        lumArr[i] = lum;
        edgeArr[i] = edge;
        fgArr[i] = fg;

        const style = computeThemeDotStyle(lum, edge, fg);
        baseRadius[i] = style.r;
        baseAlpha[i] = style.alpha;

        // Lower delay on outer edges so edges peel off first & core face locks crisply
        const normDist = clamp(dist / maxDist, 0, 1);
        const dRand = hash2D(bx * 0.73, by * 0.91) * 0.08;
        delayArr[i] = clamp((1 - normDist) * 0.24 + dRand, 0, 0.32);
      }

      // Initialize positions based on boot/scroll/reduced-motion state
      updateScrollTarget();
      if (reducedMotion) {
        loadProgress = 1;
        scrollCurrent = 0;
        for (let i = 0; i < count; i++) {
          posX[i] = homeX[i];
          posY[i] = homeY[i];
          velX[i] = 0;
          velY[i] = 0;
        }
      } else if (isInitialBoot) {
        if (scrollTarget >= 0.85) {
          // Reloaded scrolled far down: keep cleanly dispersed
          loadProgress = 1;
          scrollCurrent = scrollTarget;
          for (let i = 0; i < count; i++) {
            const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
            const e = smoothstep(d);
            posX[i] = homeX[i] + dirX[i] * spread[i] * CONFIG.disperseScale * e;
            posY[i] = homeY[i] + dirY[i] * spread[i] * CONFIG.disperseScale * e - 28 * e;
            velX[i] = 0;
            velY[i] = 0;
          }
        } else if (scrollTarget < 0.15) {
          // Fresh top load: scatter outward and assemble over 1.5s
          loadProgress = 0;
          scrollCurrent = 0;
          loadStartTime = performance.now();
          for (let i = 0; i < count; i++) {
            posX[i] = homeX[i] + dirX[i] * spread[i] * 1.1;
            posY[i] = homeY[i] + dirY[i] * spread[i] * 1.1;
            velX[i] = 0;
            velY[i] = 0;
          }
        } else {
          // Mid-range boot: partial quick settle
          loadProgress = 0.65;
          scrollCurrent = scrollTarget;
          loadStartTime = performance.now() - CONFIG.assembleDuration * 0.65;
          for (let i = 0; i < count; i++) {
            const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
            const e = smoothstep(d);
            posX[i] = homeX[i] + dirX[i] * spread[i] * CONFIG.disperseScale * e;
            posY[i] = homeY[i] + dirY[i] * spread[i] * CONFIG.disperseScale * e - 28 * e;
            velX[i] = 0;
            velY[i] = 0;
          }
        }
      } else {
        // Width resize rebuild: keep current progress cleanly snapped
        loadProgress = 1;
        scrollCurrent = scrollTarget;
        for (let i = 0; i < count; i++) {
          const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
          const e = smoothstep(d);
          posX[i] = homeX[i] + dirX[i] * spread[i] * CONFIG.disperseScale * e;
          posY[i] = homeY[i] + dirY[i] * spread[i] * CONFIG.disperseScale * e - 28 * e;
          velX[i] = 0;
          velY[i] = 0;
        }
      }

      return count > 0;
    }

    /* ------------------------------------------------------------------------
     * Physics Update Step (Returns maxOffset & maxVel for auto-sleep check)
     * ------------------------------------------------------------------------ */
    function stepPhysics(dt, now) {
      if (reducedMotion) {
        loadProgress = 1;
        scrollCurrent = 0;
        return { maxOffset: 0, maxVel: 0 };
      }

      // Advance initial load assembly progress (0 -> 1 over assembleDuration)
      if (loadProgress < 1) {
        loadProgress = clamp((now - loadStartTime) / CONFIG.assembleDuration, 0, 1);
      }

      // Smooth bidirectional scroll interpolation
      scrollCurrent += (scrollTarget - scrollCurrent) * Math.min(1, dt * CONFIG.scrollLerpSpeed);
      if (Math.abs(scrollTarget - scrollCurrent) < 0.0005) {
        scrollCurrent = scrollTarget;
      }

      const dtScale = dt * 60;
      const damp = Math.pow(CONFIG.damping, dtScale);
      const springK = CONFIG.spring * dtScale;
      const interactScale = clamp(1 - scrollCurrent, 0, 1);
      const pRad = tier.pointerRadius;
      const pRadSq = pRad * pRad;
      const hasPointer = pointerActive && interactScale > 0.02;

      // Advance click ripple
      let rippleRadius = 0;
      let rippleFade = 0;
      if (ripple.active) {
        ripple.age += dt;
        if (ripple.age >= CONFIG.rippleDuration) {
          ripple.active = false;
        } else {
          rippleRadius = ripple.age * CONFIG.rippleSpeed;
          rippleFade = (1 - ripple.age / CONFIG.rippleDuration) * interactScale;
        }
      }

      let maxOffset = 0;
      let maxVel = 0;
      const dispScale = CONFIG.disperseScale;
      const loadEased = easeOutCubic(loadProgress);
      const invLoad = 1 - loadEased;

      for (let i = 0; i < count; i++) {
        // Staggered scroll dispersion ease
        const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
        const e = smoothstep(d);
        const scrollOffX = dirX[i] * spread[i] * dispScale * e;
        const scrollOffY = dirY[i] * spread[i] * dispScale * e - 28 * e;

        // Combine load scatter with scroll dispersion target
        const loadOffX = dirX[i] * spread[i] * 1.1 * invLoad;
        const loadOffY = dirY[i] * spread[i] * 1.1 * invLoad;

        const targetX = homeX[i] + scrollOffX + loadOffX;
        const targetY = homeY[i] + scrollOffY + loadOffY;

        let x = posX[i];
        let y = posY[i];
        let vx = velX[i];
        let vy = velY[i];

        // Spring toward target
        const txDiff = targetX - x;
        const tyDiff = targetY - y;
        vx += txDiff * springK;
        vy += tyDiff * springK;

        // Pointer radial repulsion + subtle tangential swirl
        if (hasPointer) {
          const dx = x - pointerX;
          const dy = y - pointerY;
          const distSq = dx * dx + dy * dy;
          if (distSq < pRadSq && distSq > 0.0001) {
            const dist = Math.sqrt(distSq);
            const f = 1 - dist / pRad;
            const falloff = f * f * interactScale * dtScale;
            const nx = dx / dist;
            const ny = dy / dist;
            // Repel radially + swirl tangentially
            vx += (nx * CONFIG.repelStrength - ny * CONFIG.swirlStrength) * falloff;
            vy += (ny * CONFIG.repelStrength + nx * CONFIG.swirlStrength) * falloff;
          }
        }

        // Expanding radial ripple impulse on pointerdown
        if (ripple.active && rippleFade > 0) {
          const rdx = x - ripple.x;
          const rdy = y - ripple.y;
          const rDist = Math.hypot(rdx, rdy) || 0.001;
          const bandDist = Math.abs(rDist - rippleRadius);
          if (bandDist < CONFIG.rippleWidth) {
            const wave = (1 - bandDist / CONFIG.rippleWidth) * rippleFade * dtScale;
            vx += (rdx / rDist) * CONFIG.rippleStrength * wave;
            vy += (rdy / rDist) * CONFIG.rippleStrength * wave;
          }
        }

        vx *= damp;
        vy *= damp;
        x += vx * dtScale;
        y += vy * dtScale;

        posX[i] = x;
        posY[i] = y;
        velX[i] = vx;
        velY[i] = vy;

        const off = Math.abs(targetX - x) + Math.abs(targetY - y);
        if (off > maxOffset) maxOffset = off;
        const vel = Math.abs(vx) + Math.abs(vy);
        if (vel > maxVel) maxVel = vel;
      }

      return { maxOffset, maxVel };
    }

    /* ------------------------------------------------------------------------
     * Rendering (Fast Canvas 2D Circles, Zero shadowBlur)
     * ------------------------------------------------------------------------ */
    function render() {
      const totalW = boxWidth + bleed * 2;
      const totalH = boxHeight + bleed * 2;

      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.clearRect(0, 0, totalW, totalH);

      if (count === 0) return;

      // Translate so (0, 0) corresponds to #portraitFlagStage top-left
      ctx.setTransform(dpr, 0, 0, dpr, bleed * dpr, bleed * dpr);

      const isLight = theme === 'light';
      const ar = accentRgb[0];
      const ag = accentRgb[1];
      const ab = accentRgb[2];

      const loadAlpha = reducedMotion ? 1 : easeOutCubic(loadProgress);
      const dispScale = CONFIG.disperseScale;
      const glowOn = CONFIG.glowEnabled && !reducedMotion;
      const allowHalo = glowOn && haloEnabledRuntime;
      const glowMax = CONFIG.glowMaxDist;
      const tintThresh = CONFIG.glowTintThreshold;
      const haloThresh = CONFIG.glowHaloThreshold;
      const glowInt = CONFIG.glowIntensity;
      const TWO_PI = Math.PI * 2;

      // Pass 1: Optional lightweight soft outer halo for strongly displaced dots
      if (allowHalo) {
        const haloColor = 'rgba(' + ar + ',' + ag + ',' + ab + ',';
        for (let i = 0; i < count; i++) {
          const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
          const e = smoothstep(d);
          const alpha = baseAlpha[i] * loadAlpha * Math.pow(1 - e, 1.4);
          if (alpha <= 0.015) continue;

          const baseTargetX = homeX[i] + dirX[i] * spread[i] * dispScale * e;
          const baseTargetY = homeY[i] + dirY[i] * spread[i] * dispScale * e - 28 * e;
          const x = posX[i];
          const y = posY[i];
          const disp = Math.hypot(x - baseTargetX, y - baseTargetY) / glowMax;
          if (disp <= haloThresh) continue;

          const dispClamped = disp > 1 ? 1 : disp;
          const radius = baseRadius[i] * (1 - 0.45 * e);
          const haloAlpha = alpha * 0.22 * dispClamped * glowInt;
          if (haloAlpha <= 0.008) continue;

          ctx.fillStyle = haloColor + haloAlpha.toFixed(3) + ')';
          ctx.beginPath();
          ctx.arc(x, y, radius * 2.1, 0, TWO_PI);
          ctx.fill();
        }
      }

      // Pass 2: Crisp core dots (dual-theme contrast-safe palette)
      for (let i = 0; i < count; i++) {
        const d = clamp((scrollCurrent * 1.32 - delayArr[i]) / 0.92, 0, 1);
        const e = smoothstep(d);
        const alpha = baseAlpha[i] * loadAlpha * Math.pow(1 - e, 1.4);
        if (alpha <= 0.012) continue;

        const x = posX[i];
        const y = posY[i];
        const radius = baseRadius[i] * (1 - 0.45 * e);
        if (radius <= 0.15) continue;

        const lum = lumArr[i];
        let cr;
        let cg;
        let cb;

        if (isLight) {
          // Light / [WHITE] mode: #111111 (17) to #3f3f46 (63, 63, 70)
          const t = clamp(lum, 0, 1);
          cr = Math.round(17 + t * 46);
          cg = Math.round(17 + t * 46);
          cb = Math.round(17 + t * 53);
        } else {
          // Dark mode: #a1a1aa (161, 161, 170) to #f4f4f5 (244, 244, 245)
          const t = clamp(lum, 0, 1);
          cr = Math.round(161 + t * 83);
          cg = Math.round(161 + t * 83);
          cb = Math.round(170 + t * 75);
        }

        if (glowOn && loadProgress >= 0.92) {
          const baseTargetX = homeX[i] + dirX[i] * spread[i] * dispScale * e;
          const baseTargetY = homeY[i] + dirY[i] * spread[i] * dispScale * e - 28 * e;
          const disp = Math.hypot(x - baseTargetX, y - baseTargetY) / glowMax;
          if (disp > tintThresh) {
            const blend = clamp(((disp - tintThresh) / (1 - tintThresh)) * glowInt, 0, 1);
            cr = Math.round(lerp(cr, ar, blend));
            cg = Math.round(lerp(cg, ag, blend));
            cb = Math.round(lerp(cb, ab, blend));
          }
        }

        ctx.fillStyle = 'rgba(' + cr + ',' + cg + ',' + cb + ',' + alpha.toFixed(3) + ')';
        ctx.beginPath();
        ctx.arc(x, y, radius, 0, TWO_PI);
        ctx.fill();
      }
    }

    /* ------------------------------------------------------------------------
     * Auto-Sleep Animation Loop & Adaptive FPS Guard
     * ------------------------------------------------------------------------ */
    function stopLoop() {
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      rafRunning = false;
    }

    function frame(now) {
      if (document.hidden) {
        stopLoop();
        return;
      }

      const rawDt = (now - lastTime) / 1000;
      const dt = clamp(rawDt > 0 ? rawDt : 1 / 60, 0.001, 0.05);
      lastTime = now;

      // Adaptive FPS guard (only during active animation frames)
      if (haloEnabledRuntime && rawDt > 0 && rawDt < 0.25) {
        fpsAccumTime += rawDt;
        fpsAccumFrames++;
        if (fpsAccumTime >= 0.4) {
          const avgFps = fpsAccumFrames / fpsAccumTime;
          if (avgFps < CONFIG.adaptiveFpsFloor) {
            lowFpsDuration += fpsAccumTime;
            if (lowFpsDuration >= CONFIG.adaptiveFpsHoldSec) {
              haloEnabledRuntime = false;
            }
          } else {
            lowFpsDuration = 0;
          }
          fpsAccumTime = 0;
          fpsAccumFrames = 0;
        }
      }

      const { maxOffset, maxVel } = stepPhysics(dt, now);
      render();

      const scrolledPast = scrollCurrent >= 0.999 && scrollTarget >= 0.999;
      const settled =
        reducedMotion ||
        (loadProgress >= 1 &&
          !pointerActive &&
          !ripple.active &&
          Math.abs(scrollTarget - scrollCurrent) < 0.001 &&
          maxOffset < CONFIG.sleepOffsetThreshold &&
          maxVel < CONFIG.sleepVelThreshold);

      if (scrolledPast || settled) {
        stopLoop();
        return;
      }

      rafId = requestAnimationFrame(frame);
    }

    function wake() {
      if (!ready || document.hidden) return;
      if (rafRunning) return;
      rafRunning = true;
      lastTime = performance.now();
      rafId = requestAnimationFrame(frame);
    }

    /* ------------------------------------------------------------------------
     * Event Listeners (Pointer Events on #portraitFlagStage for tilt safety)
     * ------------------------------------------------------------------------ */
    function mapPointer(e) {
      const rect = stage.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      pointerX = ((e.clientX - rect.left) / rect.width) * boxWidth;
      pointerY = ((e.clientY - rect.top) / rect.height) * boxHeight;
    }

    stage.addEventListener('pointerenter', function (e) {
      pointerActive = true;
      mapPointer(e);
      wake();
    });

    stage.addEventListener('pointermove', function (e) {
      pointerActive = true;
      mapPointer(e);
      wake();
    });

    stage.addEventListener('pointerdown', function (e) {
      pointerActive = true;
      mapPointer(e);
      if (!reducedMotion) {
        ripple.active = true;
        ripple.x = pointerX;
        ripple.y = pointerY;
        ripple.age = 0;
      }
      wake();
    });

    function clearPointer() {
      pointerActive = false;
      wake();
    }
    stage.addEventListener('pointerleave', clearPointer);
    stage.addEventListener('pointercancel', clearPointer);

    // Passive scroll listener for bidirectional dispersion
    window.addEventListener(
      'scroll',
      function () {
        const prev = scrollTarget;
        updateScrollTarget();
        if (Math.abs(scrollTarget - prev) > 0.0001 || (scrollTarget === 0 && scrollCurrent > 0)) {
          wake();
        }
      },
      { passive: true }
    );

    // Visibility change auto-sleep / wake
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopLoop();
      } else {
        updateScrollTarget();
        wake();
      }
    });

    // Live theme observation (dark <-> light / [WHITE])
    const onThemeChange = function () {
      const nextTheme = readTheme();
      const nextAccent = readAccentRgb();
      const accentChanged =
        nextAccent[0] !== accentRgb[0] ||
        nextAccent[1] !== accentRgb[1] ||
        nextAccent[2] !== accentRgb[2];
      if (nextTheme !== theme || accentChanged) {
        theme = nextTheme;
        accentRgb = nextAccent;
        if (ready) {
          applyThemeAttributesToBuffers();
          render();
          wake();
        }
      }
    };

    if (typeof MutationObserver !== 'undefined') {
      const mo = new MutationObserver(onThemeChange);
      mo.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme', 'class', 'style'],
      });
      if (document.body) {
        mo.observe(document.body, {
          attributes: true,
          attributeFilter: ['data-theme', 'class'],
        });
      }
    }

    // Reduced motion live preference updates
    if (reduceMotionQuery && reduceMotionQuery.addEventListener) {
      reduceMotionQuery.addEventListener('change', function (e) {
        reducedMotion = e.matches;
        if (ready) {
          buildBuffers(false);
          render();
          wake();
        }
      });
    }

    // Debounced ResizeObserver rebuilding only when width changes > 10px
    const handleResize = function () {
      if (!ready) return;
      if (resizeTimer) clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        const rect = stage.getBoundingClientRect();
        const nextW = Math.round(rect.width);
        if (nextW > 0 && Math.abs(nextW - lastBuiltWidth) > CONFIG.resizeWidthDeltaPx) {
          if (buildBuffers(false)) {
            render();
            wake();
          }
        } else {
          updateScrollTarget();
          wake();
        }
      }, CONFIG.resizeDebounceMs);
    };

    if (typeof ResizeObserver !== 'undefined') {
      const ro = new ResizeObserver(handleResize);
      ro.observe(stage);
    } else {
      window.addEventListener('resize', handleResize, { passive: true });
    }

    /* ------------------------------------------------------------------------
     * Boot & First-Frame Reveal (Zero Flicker / Zero CLS)
     * ------------------------------------------------------------------------ */
    function boot() {
      if (ready) return;
      theme = readTheme();
      accentRgb = readAccentRgb();
      if (!buildBuffers(true)) return;

      ready = true;
      // Render first valid frame BEFORE adding is-particles-ready
      render();
      stage.classList.add(CONFIG.readyClass);

      if (!reducedMotion && !(scrollCurrent >= 0.999 && scrollTarget >= 0.999)) {
        wake();
      }
    }

    function waitForImageAndBoot() {
      if (img.complete && img.naturalWidth > 0) {
        boot();
        return;
      }

      const onReady = function () {
        img.removeEventListener('load', onReady);
        img.removeEventListener('error', onError);
        if (typeof img.decode === 'function') {
          img.decode().then(boot, boot);
        } else {
          boot();
        }
      };

      const onError = function () {
        img.removeEventListener('load', onReady);
        img.removeEventListener('error', onError);
      };

      img.addEventListener('load', onReady);
      img.addEventListener('error', onError);
    }

    waitForImageAndBoot();
    return diagnostics;
  }

  /* --------------------------------------------------------------------------
   * 5. Auto-Initialize Safely on DOM Ready
   * -------------------------------------------------------------------------- */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', createPortraitEngine, { once: true });
  } else {
    createPortraitEngine();
  }
})();
