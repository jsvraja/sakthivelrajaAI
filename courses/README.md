# Book shop

Sales pages: `/courses/ai-zero-to-builder/`, `/books/claude-made-simple/`, `/books/ai-for-your-job-search/` and `/books/make-videos-with-ai/`, each with a Tamil version in `ta/`, `/books/which-ai-for-my-work/`, an AI toolkit sold as one product in both languages, also with a `ta/` page, and `/books/kadaikaararkalukku-ai/`, a Tamil-only book with one page. `/books/` lists them. AI Zero to Builder keeps its first address, because buyers and Google already have it. `api.php` takes payment through Razorpay and sends the PDF only for a paid order.

**This repository is public. Never commit the paid PDFs or any key.** They live on the server in a folder next to `public_html`, which no web address can reach:

```
domains/sakthivelraja.ai/
├── public_html/          <- this repository
└── course-store/         <- create by hand, once
    ├── config.php        <- copy of config.sample.php with the real keys
    ├── files/english.pdf
    ├── files/tamil.pdf
    ├── files/claude-english.pdf
    ├── files/claude-tamil.pdf
    ├── files/shop-tamil.pdf   (கடைக்காரர்களுக்கு AI)
    ├── files/localai-tamil.pdf   (சொந்த AI: அடுத்த கட்டம்)
    ├── files/localai-code.zip   (its code files; the book is not sold without them)
    ├── files/localai-english.pdf   (Your Own AI: The Next Step)
    ├── files/localai-code-en.zip   (its code files; the combo needs all four localai files)
    ├── files/job-tamil.pdf   (வேலை தேட AI)
    ├── files/job-english.pdf   (AI for Your Job Search)
    ├── files/video-tamil.pdf   (AI வீடியோ உருவாக்குவது எப்படி)
    ├── files/video-english.pdf   (Make Videos with AI)
    ├── files/toolkit-app.html   (Which AI for My Work?: the search page, opened in the browser from the buyer's link)
    ├── files/toolkit-tamil.pdf, toolkit-english.pdf   (the same content as PDFs)
    ├── files/toolkit-tamil.xlsx, toolkit-english.xlsx   (its Excel sheets; the toolkit is not sold until all five files are there)
    ├── meta-config.php   <- optional, the Meta token (see Meta ads tracking)
    ├── meta-events/      <- created automatically, purchases waiting to be sent to Meta
    ├── leads.csv         <- created automatically, every website enquiry (api/lead.php)
    ├── free-readers.csv  <- created automatically, everyone who filled the form for a free book (api/lead.php)
    ├── orders/           <- created automatically, one file per order
    └── link-secret.txt   <- created automatically; do not delete, old download links depend on it
```

Until the config and a book's PDFs are in place, its page changes to "Sales open soon" once the server has answered, and no order can be made. So upload a new book's PDFs before its page goes live. The two-book bundle needs all four PDFs of its books.

## Setup

1. In DirectAdmin's File Manager, open `domains/sakthivelraja.ai/`, create `course-store`, and inside it `files`.
2. Upload the two PDFs into `files` as `english.pdf` and `tamil.pdf`.
3. Create `course-store/config.php` from `config.sample.php` and paste in the Razorpay **test** keys. Choose a hard-to-guess `TEST_CODE`.
4. In Razorpay, under Account & Settings → Webhooks, add `https://sakthivelraja.ai/courses/api/webhook` with the events `payment.authorized`, `payment.captured`, `order.paid` and `refund.processed`. Use the same secret as `RAZORPAY_WEBHOOK_SECRET`.
5. Open `/courses/ai-zero-to-builder/?test=YOUR_CODE` and make a test payment. Check the download and both emails.
6. Replace the test keys with the live ones (`rzp_live_...`) and add the webhook again in live mode. Sales are now open to everyone.

## Emails

With `RESEND_API_KEY` set in `course-store/config.php`, mail goes through Resend; if Resend refuses it, or no key is set, the hosting server sends it. In Resend the domain must show **Verified**, which needs every DNS record listed there, including the `send` TXT record. Refusals are written to the PHP error log.

## Meta ads tracking

Only for buyers who tick the optional box in the order form (`#bookMetaOptIn`). The page sends `InitiateCheckout` through the Meta Pixel, which Tag Manager loads. The order's browser details wait in `course-store/meta-events/`, and once the order is paid `meta-worker.php` sends `Purchase` to Meta. Do not add a `Purchase` or `InitiateCheckout` tag in Tag Manager as well, or sales are counted twice.

1. Create `course-store/meta-config.php` with `<?php return ['token' => 'YOUR_CONVERSIONS_API_TOKEN'];`. Never commit it.
2. In DirectAdmin, add a cron job that runs every 5 minutes: `php /full/path/to/public_html/courses/meta-worker.php`. It must run as the same user as the website, with PHP 8.1 or newer and cURL.

The free book form works the same way: `Lead` is sent through the Pixel only if the reader ticks `#freeMetaOptIn` (`assets/js/free-book.js`). Do not add a `Lead` tag in Tag Manager as well.

A purchase not sent within 24 hours of payment is dropped. Failures are written to the PHP error log as `MetaBooks:`. Without the token or the cron job sales work as usual; only the Meta purchase events are missing.

## How a sale works

1. The server creates the Razorpay order, so the browser cannot change the price.
2. After payment, the browser's signature is checked, then the server asks Razorpay whether the money was captured. Only that answer marks the order paid.
3. The buyer gets a private, signed download page, also sent by email. Each revision can be downloaded 20 times per order.
   In the Instagram and Facebook apps' own browser Razorpay's pop-ups do not open, so there Razorpay posts the result to `/courses/api/callback`, which makes the same two checks and opens the download page. Google Analytics gets no `purchase` event for those sales.
4. If the buyer closes the browser early, the webhook does step 2 and the email still goes out.
5. A full refund in Razorpay closes the download link.

## Fake entries

`lib/FakeEntry.php` refuses placeholders such as "test", `example@gmail.com` or 9999999999 in the free book form, the order form and the enquiry form, before anything is saved. Add words there; keep the rules narrow, because `tests/run.php` also lists real names that must pass. To try a form yourself, use your own name and email. Test payments (test keys and `TEST_CODE`) accept anything.

## Admin page

`https://sakthivelraja.ai/admin/` shows who bought or took a free book, the counts per book, and gives both lists as Excel (CSV) files. It only reads `course-store/`; nothing can be changed there.

To open it, add `'ADMIN_PASSWORD' => 'a long password',` (12 characters or more) to `course-store/config.php`. A login lasts 12 hours. Changing the password ends every open login.

- Downloads of paid books are counted by the server. For a free book it counts the forms sent, which is when its PDF is handed out. Sample PDFs are direct links and are not counted.
- Free readers who did not tick the updates box are shown without contact links: the privacy policy promises not to write to them about new books.
- Test payments are listed but never counted.

## Buyers outside India

Razorpay charges in rupees only, and international cards are not switched on. The toolkit's page therefore asks visitors whose clock is not on India time whether they have an Indian account (`assets/js/abroad.js`); in India the same choice is behind a link. With an account they use the normal checkout. Without one they send a request through `api/lead.php`, which arrives as an enquiry with "Buyer outside India". Reply with the payment details. When the money has arrived, open `/admin/`, "Link அனுப்பு", and enter the name, email and transaction ID: the buyer gets a normal download link by email, and the order is saved as ₹0. The dollar price is printed on the two sales pages only.

## Releasing a revision

Upload the new PDF over the old one in `course-store/files/`, with the same name. Everyone who bought that edition gets the new file from their existing link, and the download count starts again. No code change is needed. The toolkit's search page works the same way: upload a new `toolkit-app.html` and every buyer sees it the next time they open it. It has no download limit. Buyers are not notified automatically.

`orders/` is the record of who bought, so include `course-store/` in the hosting backups.

## Adding a book

1. In `lib/Shop.php` add the book to `BOOKS`, its PDFs to `FILES` and its editions to `PRODUCTS`. Never rename an existing id: saved orders use them.
2. Copy `books/claude-made-simple/` for the new pages and change `data-book`, `data-title`, the options and the text.
3. Add a card to `books/index.html` and `books/ta/index.html`, the pages to `sitemap.xml` and `llms.txt`, and a free sample to `books/samples/`.
4. Upload the paid PDFs to `course-store/files/`. The book goes on sale as soon as they are there.

## Changing prices

Prices are in `PRODUCTS` in `lib/Shop.php` and printed on the sales pages (the options, the "from" price, the questions and the JSON-LD), the two Books pages, the two home pages and `llms.txt`. A product with `launch_until` moves to its regular price by itself after that day (India time). On the pages, `data-until` and `data-then` (`assets/js/launch.js`) change the printed price at the same moment, so change the date in both places. To end the launch offer of the other books, set `LAUNCH_OFFER` to `false` and change the pages to the regular prices. `php tests/run.php` fails if the options on the sales pages differ from what is charged.

## Tests

`php courses/tests/run.php` runs the whole flow against a stand-in for Razorpay, with no network or real keys. `php courses/tests/admin.php` does the same for the admin page; the two can run side by side.
