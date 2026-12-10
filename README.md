# Aditya Raj — Portfolio

Personal portfolio website built with Next.js static export (`output: "export"`) and served at `rajadityaaa23.dev`.

## Stack

- Next.js 16 (static export) + TypeScript
- Static landing page (`public/landing-pages/kage.html`) with Black/White theme toggle
- PHP + JSON fallback APIs (`public/api/`) for live projects, certifications, and coding activity heatmap

## Local Development

```bash
npm install
npm run dev
```

Open [http://localhost:3000](http://localhost:3000).

## Scripts

```bash
npm run lint    # Run ESLint
npm run build   # Build static export into out/
```

## Structure

```text
app/                              # Next.js shell, route handler, and 404 page
public/
  landing-pages/kage.html         # Main portfolio page
  secret-pathways-assets/         # Local fonts and card thumbnails
  api/ & cron/                    # PHP endpoints and sync scripts
  data/                           # Cached fallback JSON snapshots
  certs/                          # Hosted certificate PDFs
  .htaccess                       # Apache caching, security, and routing rules
  AZ-900_ADITYA_RAJ.pdf
  Resume_ADITYA_RAJ.pdf
  profile_new.webp / profile_new.png
scripts/                          # Archive mirror sync scripts
```

## Deployment

- Pushing to `main` triggers [build-cpanel.yml](.github/workflows/build-cpanel.yml), which builds `out/` and publishes the compiled static files to `cpanel-deploy`.
- cPanel syncs `origin/cpanel-deploy` into `public_html/`.
