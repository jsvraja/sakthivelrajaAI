<?php
// Book shop. Routes (see .htaccess): config, order, verify, callback, resend, webhook, access, download.
// A PDF is only ever sent by "download", and only for an order Razorpay itself reports as paid.
declare(strict_types=1);

require_once __DIR__ . '/../sem/lib/Http.php'; // UserError
require_once __DIR__ . '/../sem/lib/RateLimit.php';
require_once __DIR__ . '/lib/Razorpay.php';
require_once __DIR__ . '/lib/Shop.php';
require_once __DIR__ . '/lib/FakeEntry.php';

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer'); // download links must not leak to other sites

$route = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
$isPage = in_array($route, ['access', 'download', 'callback'], true);

function json(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function page(string $title, string $html, int $status = 200, string $book = '/books/'): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $title = htmlspecialchars($title);
    $name = Shop::BOOKS[$book] ?? 'Books by Sakthivel Raja';
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>$title | $name</title>
      <link rel="icon" type="image/x-icon" href="/assets/icons/favicon.ico">
      <link rel="stylesheet" href="/assets/css/site.css">
      <link rel="stylesheet" href="/assets/css/course.css?v=11">
    </head>
    <body>
    <main class="access">
      <a href="$book" class="brand"><span class="brand-mark" aria-hidden="true">S</span>$name</a>
      <h1>$title</h1>
      $html
      <p class="fine">Need help? Email <a href="mailto:hello@sakthivelraja.ai">hello@sakthivelraja.ai</a></p>
    </main>
    </body>
    </html>
    HTML;
    exit;
}

function post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json(['error' => 'Not found.'], 404);
}

/** One line of text from an array: no control characters, limited length. */
function text(array $from, string $key, int $max): string
{
    $v = is_string($from[$key] ?? null) ? mb_scrub($from[$key], 'UTF-8') : '';
    return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v)), 0, $max);
}

function email(array $in): string
{
    $email = text($in, 'email', 150);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new UserError('Please enter a valid email address.', 422);
    return $email;
}

try {
    $shop = new Shop(getenv('COURSE_STORE') ?: dirname((string) realpath(__DIR__), 2) . '/course-store');
    $raw = (string) file_get_contents('php://input');
    $in = json_decode($raw, true);
    $in = is_array($in) ? $in : [];

    switch ($route) {
        case 'config':
            $offers = $shop->offers(text($_GET, 'test', 100));
            json(['open' => $offers !== [], 'test' => $offers !== [] && $shop->testMode(), 'offers' => (object) $offers]);

        case 'order':
            post();
            RateLimit::hit('course-order', 60);
            $name = text($in, 'name', 100);
            if ($name === '') throw new UserError('Please enter your name.', 422);
            $email = email($in);
            // The download link goes to this email, so a made-up one would lose the buyer their book. Test payments may use any.
            if (!$shop->testMode() && ($fake = FakeEntry::find($name, $email))) {
                json(['error' => $fake === 'name' ? 'Please enter your real name.' : 'Please enter your own email. The download link is sent there.',
                    'field' => $fake === 'name' ? 'name' : 'email', 'fake' => true], 422);
            }
            $order = $shop->createOrder(text($in, 'product', 20), $name, $email, text($in, 'test', 100));
            // Optional, separate from fulfilment. Keep the public source path free of query strings.
            if (($in['meta_opt_in'] ?? false) === true && !$order['test'] && empty($in['test'])) {
                try {
                    require_once __DIR__.'/lib/MetaBooks.php';
                    $path = $in['meta_path'] ?? '';
                    if (!is_string($path) || !isset(Shop::BOOKS[$path])) {
                        $path = Shop::PRODUCTS[$order['product']]['book'] ?? '/books/';
                    }
                    MetaBooks::remember($order, $path);
                } catch (Throwable $e) {
                    error_log('MetaBooks: skipped tracking, check private store permissions');
                }
            }
            json(['order_id' => $order['id'], 'amount' => $order['amount'], 'product' => Shop::PRODUCTS[$order['product']]['label'], 'key_id' => $shop->setting('RAZORPAY_KEY_ID')]);

        case 'verify':
            post();
            RateLimit::hit('course-verify', 120);
            $id = text($in, 'order_id', 60);
            $order = $shop->order($id);
            if (!$order || !$shop->validCheckout($id, text($in, 'payment_id', 60), text($in, 'signature', 128))) {
                throw new UserError('We could not confirm this payment.', 403);
            }
            $order = $shop->sync($order);
            json($order['status'] === 'paid' ? ['paid' => true, 'url' => $shop->accessUrl($order)] : ['paid' => false]);

        // Razorpay sends the buyer here with a form post when they pay inside the Instagram or Facebook app (course.js).
        case 'callback':
            $id = text($_POST, 'razorpay_order_id', 60);
            $payment = text($_POST, 'razorpay_payment_id', 60);
            if ($id === '' || $payment === '') { // opened by hand, or the payment failed
                if (!isset($_POST['error'])) { header('Location: /books/', true, 303); exit; }
                $meta = is_array($_POST['error']) ? json_decode(text($_POST['error'], 'metadata', 500), true) : null;
                $failed = is_array($meta) ? text($meta, 'order_id', 60) : '';
                $order = $failed !== '' ? $shop->order($failed) : null;
                $book = Shop::PRODUCTS[$order['product'] ?? '']['book'] ?? '/books/';
                page('Payment was not completed.', '<p>You have not bought the book yet. If your bank shows a deduction, email us and we will check it.</p><div class="access-links"><a class="btn btn-solid" href="' . $book . '#buy">Try again</a></div>', 200, $book);
            }
            RateLimit::hit('course-verify', 120);
            $order = $shop->order($id);
            if (!$order || !$shop->validCheckout($id, $payment, text($_POST, 'razorpay_signature', 128))) {
                throw new UserError('We could not confirm this payment. If you have paid, your money is safe: email us and we will send your book.', 403);
            }
            $order = $shop->sync($order);
            for ($i = 0; $i < 2 && $order['status'] !== 'paid'; $i++) { sleep(2); $order = $shop->sync($order); } // the bank can be a few seconds late
            if ($order['status'] === 'paid') { header('Location: ' . $shop->accessUrl($order), true, 303); exit; }
            page('Your payment is being confirmed.', '<p>Your download link will come by email to <strong>' . htmlspecialchars($order['email']) . '</strong>. If it does not arrive, write to us with payment ID ' . htmlspecialchars($payment) . '.</p>', 200, Shop::PRODUCTS[$order['product']]['book'] ?? '/books/');

        case 'resend':
            post();
            RateLimit::hit('course-resend', 10);
            $shop->resend(email($in));
            json(['ok' => true]); // same answer either way, so nobody can test who bought

        case 'webhook':
            post();
            if (!$shop->validWebhook($raw, (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''))) json(['error' => 'Bad signature.'], 400);
            $id = $in['payload']['payment']['entity']['order_id'] ?? '';
            $order = is_string($id) && str_starts_with($id, 'order_') ? $shop->order($id) : null;
            if ($order) $shop->sync($order); // other payments on the same Razorpay account are ignored
            json(['ok' => true]);

        case 'access':
            $order = $shop->paidOrder(text($_GET, 'order', 60), text($_GET, 'key', 64));
            $links = '';
            $dates = [];
            foreach (Shop::PRODUCTS[$order['product']]['files'] as $f) {
                $href = htmlspecialchars('/courses/api/download?' . http_build_query(['order' => $order['id'], 'key' => $shop->token($order), 'file' => $f]));
                $links .= "<a class=\"btn btn-solid\" href=\"$href\">" . (Shop::opens($f) ? 'Open the ' : 'Download ') . htmlspecialchars(Shop::fileLabel($f, $order['product'])) . '</a>';
                $dates[] = ucfirst(Shop::fileLabel($f, $order['product'])) . ' updated ' . (new DateTime('@' . filemtime($shop->pdf($f))))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('j F Y');
            }
            $email = htmlspecialchars($order['email']);
            $note = $order['emailed']
                ? "<p>We also sent this page's link to <strong>$email</strong>. If you don't see it, check your spam folder.</p>"
                : '<p>Please bookmark this page now, so you can download the PDF again later.</p>';
            page('Your download is ready.', "<div class=\"access-links\">$links</div><p class=\"fine\">" . implode(' · ', $dates) . "</p><p>When we revise a book, this same page gives you the new version at no extra cost.</p>$note<p class=\"fine\">Payment ID: " . htmlspecialchars((string) $order['payment_id']) . '</p>', 200, Shop::PRODUCTS[$order['product']]['book'] ?? '/books/');

        case 'download':
            $order = $shop->paidOrder(text($_GET, 'order', 60), text($_GET, 'key', 64));
            $file = text($_GET, 'file', 20);
            if (!$shop->allows($order, $file)) throw new UserError('This edition is not part of your order.', 403);
            $path = $shop->pdf($file);
            if (!is_readable($path)) throw new RuntimeException("Missing course file $path");
            $head = ($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD';
            if (!$head) $shop->countDownload($order, $file);
            header('Content-Type: ' . match (pathinfo($path, PATHINFO_EXTENSION)) {
                'zip' => 'application/zip',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'html' => 'text/html; charset=utf-8',
                default => 'application/pdf',
            });
            header('Content-Disposition: ' . (Shop::opens($file) ? 'inline' : 'attachment') . '; filename="' . Shop::FILES[$file]['name'] . '"');
            header('Content-Length: ' . filesize($path));
            while (ob_get_level()) ob_end_clean();
            if (!$head) readfile($path);
            exit;

        default:
            json(['error' => 'Not found.'], 404);
    }
} catch (UserError $e) {
    $isPage ? page('Download not available', '<p>' . htmlspecialchars($e->getMessage()) . '</p>', $e->status) : json(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('courses: ' . $e->getMessage());
    $message = 'Something went wrong on our side. If you have already paid, your money is safe: email hello@sakthivelraja.ai and we will send your book.';
    $isPage ? page('Please try again', "<p>$message</p>", 500) : json(['error' => $message], 500);
}
