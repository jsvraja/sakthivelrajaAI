# sakthivelraja.ai

Source for https://sakthivelraja.ai, a plain static HTML site (no build step).

## Folder layout

| Path | What it is |
| --- | --- |
| `index.html` | Home page |
| `ta/index.html` | Tamil home page |
| `projects/*/index.html` | Case study pages (Uzhavan AI, voice forms, SEM automation) |
| `articles/*/index.html` | Articles |
| `assets/css/site.css` | Shared styles for every English page |
| `llms.txt` | Plain-text site summary for AI assistants |
| `privacy-policy.html`, `terms.html` | Legal pages |
| `report-*.pdf` | Research report downloads (kept at the root so existing links keep working) |
| `assets/icons/` | Favicons and app icons |
| `assets/images/` | Photos used on the site (portrait) |
| `site.webmanifest` | Web app manifest |
| `robots.txt`, `sitemap.xml` | Search engine files |
| `sem/` | Thedal, the AI SEO + ad campaign tool. A separate Node.js app deployed to Cloud Run, not part of the static site (see `sem/README.md`) |

## How publishing works

The host uses DirectAdmin. Its Git tool pulls this repo's `main` branch into `domains/sakthivelraja.ai/public_html`.

1. Changes are made on a branch and opened as a pull request.
2. Merge the pull request into `main`.
3. In DirectAdmin, open **Advanced Features → Git**, open this repository, click **Pull**, then **Deploy**.

## Adding a new folder on GitHub (web)

Click **Add file → Create new file**, and type the folder name followed by `/` in the file name box, for example `assets/images/`. GitHub turns it into a folder. Then type the file name and commit.
