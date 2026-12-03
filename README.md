# Aditya Raj — Portfolio

Personal portfolio website built with Next.js static export and a custom Three.js WebGL scene (`public/landing-pages/kage.html`).

## Stack

- Next.js 16 (App Router + static export)
- TypeScript & Tailwind CSS (404/fallback shell)
- Three.js / WebGL with custom GLSL shaders and interactive cloth card plates

## Local Development

```bash
npm install
npm run dev
```

Open [http://localhost:3000](http://localhost:3000).

## Scripts

```bash
npm run lint        # Run ESLint
npm run build       # Build static export into out/
npm run export:zip  # Build out/ and package cpanel-upload.zip
```

## Structure

```text
app/
  globals.css                       # Base shell styles
  layout.tsx                        # Metadata and fallback HTML shell
  not-found.tsx                     # 404 page
  route.ts                          # Serves the portfolio page on /
public/
  landing-pages/kage.html           # Main portfolio page and WebGL scene
  secret-pathways-assets/           # Local fonts, Three.js bundle, foreground WebPs
  .htaccess                         # Apache caching, compression, and routing rules
  AZ-900_ADITYA_RAJ.pdf
  Resume_ADITYA_RAJ.pdf
  profile_new.webp / profile_new.png
netlify.toml                        # Netlify static deploy configuration
vercel.json                         # Vercel static export configuration
```

## Deployment

- **Vercel:** configured in `vercel.json` (`npm run build`, serves `out/`).
- **Netlify:** configured in `netlify.toml` (`npm run build`, publishes `out/`).
- **Apache / cPanel:** run `npm run export:zip` and upload `cpanel-upload.zip`.
