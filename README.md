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
| `api/lead.php`, `assets/js/lead.js`, `assets/css/lead.css` | Enquiry form, mobile contact bar and lead tracking. Leads are mailed to `SELLER_EMAIL` with the course mail setup and saved to `course-store/leads.csv`, outside `public_html` (see `courses/README.md`). Set `WHATSAPP` at the top of `lead.js` to show the WhatsApp button |
| `assets/css/course.css` | Book list, sales page, guide and home course band styles. Browsers keep it for 30 days, so raise `?v=` in every page that links it when it changes |
| `assets/css/home.css` | Styles used only by the two home pages: books stall, business solutions, projects. Books are listed on the home pages only in the books stall (newest first) |
| `assets/js/home.js` | "What can AI do for my work?" on the home pages: pick a task, copy its prompt |
| `books/` | Books list (English, Tamil), the Claude Made Simple sales pages and the free sample PDFs in `books/samples/`. Free books are in `books/free/`, linked from their own page |
| `courses/` | AI Zero to Builder sales pages (English, Tamil) and the PHP that takes payment and hands out the paid PDFs of every book; see `courses/README.md` |
| `admin/` | Private page for the owner: buyers, free book readers, download counts and Excel files. Opens with `ADMIN_PASSWORD` from `course-store/config.php`; see `courses/README.md` |
| `uzhavan/` | Tamil voice demo (PHP): speech to text, Claude, text to speech; see `uzhavan/README.md` |
| `llms.txt` | Plain-text site summary for AI assistants |
| `privacy-policy.html`, `terms.html`, `refund-policy.html` | Legal pages |
| `report-*.pdf` | Research report downloads (kept at the root so existing links keep working) |
| `assets/icons/` | Favicons and app icons |
| `assets/images/` | Photos used on the site (portrait) |
| `site.webmanifest` | Web app manifest |
| `robots.txt`, `sitemap.xml` | Search engine files |
| `sem/` | Thedal, the AI SEO + ad campaign tool (PHP, runs on the same hosting at `/sem/`; see `sem/README.md`) |

## How publishing works

The host uses DirectAdmin. Its Git tool pulls this repo's `main` branch into `domains/sakthivelraja.ai/public_html`.

1. Changes are made on a branch and opened as a pull request.
2. Merge the pull request into `main`. The **Deploy to sakthivelraja.ai** GitHub Action then calls the DirectAdmin Git webhook, which pulls and deploys `main` automatically.
3. If the Action fails, in DirectAdmin open **Advanced Features → Git**, open this repository, click **Pull**, then **Deploy**.

One-time setup: copy the **Webhook URL** from DirectAdmin's Git page for this repository and add it on GitHub under **Settings → Secrets and variables → Actions** as a secret named `DA_WEBHOOK_URL`. The Action can also be run by hand from the Actions tab.

## Adding a new folder on GitHub (web)

Click **Add file → Create new file**, and type the folder name followed by `/` in the file name box, for example `assets/images/`. GitHub turns it into a folder. Then type the file name and commit.
