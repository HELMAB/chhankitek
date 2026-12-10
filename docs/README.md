# Chhankitek Documentation Site

This directory contains the static documentation website for the Chhankitek PHP package.

## Tech Stack

- **HTML5** - Semantic markup
- **Tailwind CSS** - Utility-first CSS framework (via CDN)
- **JavaScript** - Smooth scrolling and interactions
- **Netlify** - Static site hosting

## Structure

```
docs/
├── index.html           # Home page
├── documentation.html   # Full documentation
├── playground.html      # Live playground (calls the Render API)
├── netlify.toml        # Netlify configuration
├── _redirects          # Netlify redirect rules
└── README.md           # This file
```

## Local Development

Simply open the HTML files in your browser. Since we're using Tailwind CSS via CDN, no build step is required.

```bash
# Open in default browser (Linux)
xdg-open index.html

# Or use a local server (recommended)
python3 -m http.server 8000
# Then visit http://localhost:8000
```

## Deployment to Netlify

### Option 1: Deploy via Netlify UI

1. Log in to [Netlify](https://app.netlify.com/)
2. Click "Add new site" → "Import an existing project"
3. Connect your GitHub repository
4. Set build settings:
   - **Base directory**: `docs`
   - **Build command**: (leave empty)
   - **Publish directory**: `.` (current directory)
5. Click "Deploy site"

### Option 2: Deploy via Netlify CLI

```bash
# Install Netlify CLI
npm install -g netlify-cli

# Login to Netlify
netlify login

# Deploy from the docs directory
cd docs
netlify deploy --prod
```

### Option 3: Drag and Drop

1. Go to [Netlify Drop](https://app.netlify.com/drop)
2. Drag the `docs` folder onto the page
3. Your site will be deployed instantly

## Live Playground on Render

`playground.html` lets visitors try the package before installing it. It calls a
small JSON API that runs the real package from `src/`, so it needs PHP and is
hosted on [Render](https://render.com). Netlify keeps serving the static site
exactly as before; the Netlify copy of `playground.html` calls the Render API.

```
Netlify (static)  ──►  docs/*.html, playground.html ──calls──►  Render: /api/*
Render  (Docker)  ──►  docs/*  +  /api/*
```

Files involved (all in `docs/`):

| File | Purpose |
|---|---|
| `Dockerfile` (+ `Dockerfile.dockerignore`) | FrankenPHP (PHP 8.3) image, built from the repo root |
| `Caddyfile` | Serves `docs/` as static files, sends `/api/*` to `server/index.php`, hides server files |
| `render.yaml` | Render Blueprint (free web service, health check, auto-deploy on `master`) |
| `server/index.php` | Public API: `/api/v1/convert`, `/api/v1/range`, `/api/v1/khmer-number`, `/api/v1/health` (`/api/*` aliases kept) |
| `server/Observances.php` | `events` per day: Khmer New Year, Pchum Ben (+ holiday, Kan Ben), Thngai Sel |
| `server/RateLimiter.php` | Per-IP rate limits (file based, shared by all PHP threads) |
| `server/FileCache.php` | Disk cache so repeated dates are instant |
| `server/warm-cache.php` | Pre-computes at build time: per-year data (`WARM_FROM`/`WARM_TO`) and every day (`WARM_DAYS_FROM`/`WARM_DAYS_TO`) |

### Public API

The API is public: CORS allows any origin, and there is no key. It protects itself with:

| Setting (Render env var) | Default | Meaning |
|---|---|---|
| `RATE_LIMIT_PER_MINUTE` | 60 | Requests per minute per IP |
| `RATE_LIMIT_COLD_PER_HOUR` | 10 | Per IP: first lookups in a year that isn't cached (~5–10 s of CPU each) |
| `RATE_LIMIT_COLD_GLOBAL_PER_HOUR` | 60 | Same, for all visitors together |
| `TRUSTED_PROXY_HOPS` | 1 on Render | How many proxies append to `X-Forwarded-For`. Use 2 with Cloudflare in front, 0 locally |

Successful responses send `Cache-Control: public, max-age=31536000, immutable`, so browsers
and CDNs (e.g. Cloudflare) can serve repeat requests without reaching the server.
Breaking changes must go under a new version prefix (`/api/v2`).

### Deploy

1. In Render: **New → Blueprint**, select this repository and set **Blueprint Path** to `docs/render.yaml`.
2. Note the service URL (e.g. `https://chhankitek.onrender.com`).
3. If it differs, update `<meta name="playground-api" content="...">` in `playground.html`.
4. If you put Cloudflare in front of Render, set `TRUSTED_PROXY_HOPS` to `2` in Render.

### Run locally

```bash
composer install
php -S localhost:8000 -t docs docs/server/index.php   # quick dev server
# or, exactly like production:
docker build -f docs/Dockerfile -t chhankitek-playground . && docker run --rm -p 8000:10000 chhankitek-playground
```

Then open http://localhost:8000/playground.html.

> On Render's free plan the service sleeps after ~15 minutes of inactivity; the first
> visit then takes up to a minute while it wakes. The page shows a "waking up" status.
> Dates in years that were not pre-warmed take ~5–10 s the first time, then are cached.

## Custom Domain

To add a custom domain:

1. Go to your site's settings in Netlify
2. Click "Domain management"
3. Click "Add custom domain"
4. Follow the instructions to configure your DNS

## Features

- ✅ Responsive design (mobile, tablet, desktop)
- ✅ Smooth scrolling navigation
- ✅ Code syntax highlighting
- ✅ SEO optimized
- ✅ Fast loading (CDN-based assets)
- ✅ Security headers configured
- ✅ Clean URLs

## Customization

### Updating Content

- Edit `index.html` for home page changes
- Edit `documentation.html` for documentation updates
- Both files use Tailwind CSS utility classes for styling

### Changing Colors

The site uses Tailwind's default color palette. To change the primary color:

1. Find all instances of `indigo-` in the HTML files
2. Replace with your preferred color (e.g., `blue-`, `purple-`, `green-`)

### Adding Pages

1. Create a new HTML file in the `docs` directory
2. Copy the navigation structure from existing pages
3. Add a link to the new page in the navigation menu
4. The page will automatically be deployed with the rest of the site

## Performance

The site is optimized for performance:

- Minimal external dependencies (only Tailwind CSS and Google Fonts)
- No JavaScript frameworks
- Cached assets via CDN
- Optimized images (none currently, but use WebP format if adding)

## Support

For issues related to the documentation site, please open an issue on the [GitHub repository](https://github.com/HELMAB/chhankitek/issues).
