# sakthivelraja.ai

Source for https://sakthivelraja.ai, a plain static HTML site (no build step).

## Folder layout

| Path | What it is |
| --- | --- |
| `index.html` | Home page |
| `privacy-policy.html`, `terms.html` | Legal pages |
| `report-*.pdf` | Research report downloads (kept at the root so existing links keep working) |
| `assets/icons/` | Favicons and app icons |
| `site.webmanifest` | Web app manifest |
| `robots.txt`, `sitemap.xml` | Search engine files |
| `.cpanel.yml` | Tells cPanel which files to copy to the live site |

## How publishing works

1. Changes are made on a branch and opened as a pull request.
2. After the pull request is merged into `main`, open cPanel → **Git Version Control** → this repository → **Pull or Deploy**.
3. Click **Update from Remote**, then **Deploy HEAD Commit**. cPanel runs `.cpanel.yml` and copies the files into `public_html`.

## Adding a new folder on GitHub (web)

Click **Add file → Create new file**, and type the folder name followed by `/` in the file name box, for example `assets/images/`. GitHub turns it into a folder. Then type the file name and commit.
