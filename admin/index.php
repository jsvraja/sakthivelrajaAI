<?php
// The owner's private page: who bought, who took a free book, and how often each book was downloaded.
// The password is ADMIN_PASSWORD in course-store/config.php, never in this public repository.
declare(strict_types=1);

require_once __DIR__ . '/../sem/lib/Http.php'; // UserError
require_once __DIR__ . '/../sem/lib/RateLimit.php';
require_once __DIR__ . '/../courses/lib/Shop.php';
require_once __DIR__ . '/../courses/lib/Report.php';

const COOKIE = 'book_admin';
const HOURS = 12;
const MIN_PASSWORD = 12;

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function h(string|int $v): string
{
    return htmlspecialchars((string) $v);
}

function page(string $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="ta">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Admin | sakthivelraja.ai</title>
      <link rel="icon" type="image/x-icon" href="/assets/icons/favicon.ico">
      <link rel="stylesheet" href="/admin/admin.css?v=2">
      <script src="/admin/admin.js?v=1" defer></script>
    </head>
    <body>
    $body
    </body>
    </html>
    HTML;
    exit;
}

function login(string $error = '', int $status = 200): never
{
    $error = $error === '' ? '' : '<p class="error" role="alert">' . h($error) . '</p>';
    page(<<<HTML
    <main class="login">
      <h1>Admin</h1>
      <form method="post" action="/admin/">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
        $error
        <button type="submit">Login</button>
      </form>
    </main>
    HTML, $status);
}

function remember(string $value, int $expires): void
{
    setcookie(COOKIE, $value, ['expires' => $expires, 'path' => '/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
}

function home(): never
{
    header('Location: /admin/', true, 303);
    exit;
}

function signedIn(Shop $shop): bool
{
    $cookie = $_COOKIE[COOKIE] ?? '';
    if (!is_string($cookie) || !preg_match('/^(\d{10})\.([0-9a-f]{64})$/', $cookie, $m)) return false;
    return (int) $m[1] > time() && hash_equals($shop->adminSignature($m[1]), $m[2]);
}

function csv(string $list, array $head, array $rows): never
{
    $today = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$list-$today.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel shows Tamil text correctly
    // A name typed by a stranger must not run as a formula in Excel.
    $cell = fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'$v" : (string) $v;
    foreach ([$head, ...$rows] as $row) fputcsv($out, array_map($cell, $row), ',', '"', '');
    exit;
}

function mailto(string $email): string
{
    return '<a href="mailto:' . h(str_replace('%40', '@', rawurlencode($email))) . '">' . h($email) . '</a>';
}

/** @param list<string> $head @param list<list<string>> $rows cells are HTML; $numbers are the right-aligned columns */
function table(array $head, array $rows, array $numbers = []): string
{
    $line = function (array $cells, string $tag) use ($numbers, $head) {
        $html = '';
        foreach ($cells as $i => $c) {
            $html .= "<$tag" . (in_array($i, $numbers, true) ? ' class="num"' : '') . ($tag === 'th' ? ' scope="col"' : ' data-label="' . h($head[$i]) . '"') . ">$c</$tag>";
        }
        return "<tr>$html</tr>";
    };
    return '<div class="scroll"><table><thead>' . $line(array_map('h', $head), 'th') . '</thead><tbody>'
        . implode('', array_map(fn($r) => $line($r, 'td'), $rows)) . '</tbody></table></div>';
}

function listing(string $id, string $title, string $note, array $head, array $rows, string $empty, array $buttons, array $numbers = []): string
{
    $n = count($rows);
    $body = "<p class=\"empty\">$empty</p>";
    if ($n) {
        $links = '';
        foreach ($buttons as $list => $label) $links .= "<a class=\"button\" href=\"/admin/?export=$list\">$label</a>";
        $body = "<div class=\"tools\"><input type=\"search\" data-filter=\"$id\" placeholder=\"பெயர், email, book தேடு\" aria-label=\"$title: தேடு\">$links</div>"
            . table($head, $rows, $numbers);
    }
    return "<section id=\"$id\"><h2>$title <span class=\"count\">$n</span></h2><p class=\"note\">$note</p>$body</section>";
}

try {
    $dir = getenv('COURSE_STORE') ?: dirname((string) realpath(__DIR__), 2) . '/course-store'; // as in courses/api.php
    $shop = new Shop($dir);
    $password = $shop->setting('ADMIN_PASSWORD');
    if (strlen($password) < MIN_PASSWORD) {
        page('<main class="login"><h1>Admin</h1><p>இந்த page இன்னும் திறக்கப்படவில்லை. <code>course-store/config.php</code>-ல் <code>ADMIN_PASSWORD</code> சேர்க்கவும் (குறைந்தது ' . MIN_PASSWORD . ' எழுத்துகள்).</p></main>', 503);
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (isset($_POST['logout'])) {
            remember('', 1);
            home();
        }
        if (isset($_POST['give'])) { // the cookie is SameSite=Strict, so another site cannot send this form
            if (!signedIn($shop)) login('', 403);
            $in = fn(string $k, int $max) => is_string($_POST[$k] ?? null) ? mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub($_POST[$k], 'UTF-8'))), 0, $max) : '';
            [$product, $name, $email, $reference] = [$in('product', 20), $in('name', 100), $in('email', 150), $in('reference', 60)];
            if (!isset(Shop::PRODUCTS[$product]) || $name === '' || $reference === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                page('<main class="login"><h1>அனுப்பவில்லை</h1><p>பெயர், சரியான email, payment விவரம் மூன்றும் வேண்டும்.</p><p><a href="/admin/#give">திரும்பப் போ</a></p></main>', 422);
            }
            try {
                $order = $shop->give($product, $name, $email, $reference);
            } catch (UserError $e) {
                page('<main class="login"><h1>அனுப்பவில்லை</h1><p>இந்த book-இன் files இன்னும் server-ல் இல்லை.</p><p><a href="/admin/#give">திரும்பப் போ</a></p></main>', $e->status);
            }
            header('Location: /admin/?given=' . $order['id'] . '#give', true, 303);
            exit;
        }
        try {
            RateLimit::hit('admin-login', 10);
        } catch (UserError $e) {
            login('பல முறை முயன்றாகிவிட்டது. ஒரு மணி நேரம் கழித்து முயலவும்.', 429);
        }
        $typed = $_POST['password'] ?? '';
        if (!is_string($typed) || !hash_equals(hash('sha256', $password), hash('sha256', trim($typed)))) login('Password தவறு.', 403);
        $until = time() + HOURS * 3600;
        remember($until . '.' . $shop->adminSignature((string) $until), $until);
        home();
    }
    if (!signedIn($shop)) login('', isset($_GET['export']) ? 403 : 200);

    $report = new Report($shop, $dir);
    if (is_string($list = $_GET['export'] ?? null)) {
        $file = $report->export($list) ?? home();
        csv($list, ...$file);
    }

    $t = $report->totals();
    $tile = fn(string $label, string $value, string $sub) => "<div class=\"tile\"><dt>$label</dt><dd>$value</dd><dd class=\"sub\">$sub</dd></div>";
    $tiles = $tile('Book வாங்கியவர்கள்', number_format($t['buyers']), "{$t['sold']} orders")
        . $tile('வந்த பணம்', '₹' . number_format($t['rupees']), 'refund கழித்து')
        . $tile('Paid book downloads', number_format($t['downloads']), 'மொத்தம் எத்தனை முறை')
        . $tile('Free book வாங்கியவர்கள்', number_format($t['readers']), "{$t['forms']} முறை, {$t['updates']} பேருக்கு updates வேண்டும்");

    $paidBooks = table(['Book', 'விற்றது', 'Download செய்தவர்கள்', 'Downloads'], array_map(function ($b) {
        $files = implode(' · ', array_map(fn($label, $n) => h("$label $n"), array_keys($b['files']), $b['files']));
        return [h($b['title']), (string) $b['sold'], (string) $b['took'], $b['downloads'] . ($files ? "<small>$files</small>" : '')];
    }, $report->paidBooks()), [1, 2, 3]);
    $freeBooks = table(['Free book', 'வாங்கியவர்கள்', 'Downloads'], array_map(fn($b) => [h($b['title']), (string) $b['people'], (string) $b['forms']], $report->freeBooks()), [1, 2]);

    $order = fn(array $r) => [h($r['date']), h($r['name']), mailto($r['email']), h($r['book']) . '<small>' . h($r['edition']) . '</small>', '₹' . $r['rupees']];
    $buyers = listing('buyers', 'Book வாங்கியவர்கள்', 'பணம் கட்டிய orders. Refund, test payments மேலே உள்ள கணக்கில் சேராது.',
        ['தேதி', 'பெயர்', 'Email', 'Book', 'தொகை', 'Downloads', 'நிலை'],
        array_map(fn($r) => [...$order($r), (string) $r['downloads'], $r['test'] ? '<span class="tag">Test</span>' : ($r['status'] === 'refunded' ? '<span class="tag warn">Refund</span>' : '<span class="tag ok">Paid</span>')], $report->buyers),
        'இன்னும் யாரும் வாங்கவில்லை.', ['buyers' => 'Excel download'], [4, 5]);
    $readers = listing('readers', 'Free book வாங்கியவர்கள்', 'Updates வேண்டும் என்றவர்களுக்கு மட்டும் email, WhatsApp link வரும். மற்றவர்களுக்கு புது book பற்றி எழுத மாட்டோம் என்று privacy policy-யில் சொல்லியிருக்கிறோம்.',
        ['தேதி', 'பெயர்', 'Email / Phone', 'Book', 'Updates', 'எங்கிருந்து'],
        array_map(function ($r) {
            $phone = $r['phone'] === '' ? '' : '+' . $r['phone'];
            $contact = h($r['email'] ?: $phone);
            if ($r['updates']) $contact = $r['email'] ? mailto($r['email']) : "<a href=\"https://wa.me/{$r['phone']}\" target=\"_blank\" rel=\"noopener noreferrer\">$phone</a>";
            return [h($r['date']), h($r['name']), $contact, h($r['book']), $r['updates'] ? '<span class="tag ok">வேண்டும்</span>' : '<span class="tag">வேண்டாம்</span>', h($r['source'])];
        }, $report->readers),
        'இன்னும் யாரும் form நிரப்பவில்லை.', ['updates' => 'Excel: updates வேண்டும் என்றவர்கள்', 'readers' => 'Excel: எல்லாரும்']);
    $unpaid = listing('unpaid', 'பணம் கட்டாமல் விட்டவர்கள்', 'Order ஆரம்பித்து, பணம் கட்டாமல் போனவர்கள். பிறகு அதே book-ஐ வாங்கியவர்கள் இதில் இல்லை.',
        ['தேதி', 'பெயர்', 'Email', 'Book', 'தொகை', 'நிலை'],
        array_map(fn($r) => [...$order($r), $r['test'] ? '<span class="tag">Test</span>' : '<span class="tag warn">கட்டவில்லை</span>'], $report->unpaid),
        'யாரும் இல்லை.', ['unpaid' => 'Excel download'], [4]);

    $options = '';
    foreach (Shop::PRODUCTS as $id => $p) $options .= '<option value="' . $id . '"' . ($id === 'toolkit' ? ' selected' : '') . '>' . h(Shop::title($id) . ', ' . $p['label']) . '</option>';
    $given = is_string($_GET['given'] ?? null) && preg_match('/^order_hand\w+$/', $_GET['given']) ? $shop->order($_GET['given']) : null;
    $done = $given ? '<p class="note" role="status"><strong>' . ($given['emailed'] ? h($given['email']) . '-க்கு link அனுப்பியாச்சு.' : 'Mail போகவில்லை. இந்த link-ஐ நீயே அனுப்பு:') . '</strong> <a href="' . h($shop->accessUrl($given)) . '">அவர்களுடைய download page</a></p>' : '';

    page(<<<HTML
    <header>
      <h1>Book admin</h1>
      <nav><a href="#buyers">Buyers</a><a href="#readers">Free readers</a><a href="#unpaid">Unpaid</a><a href="#give">Link அனுப்பு</a></nav>
      <form method="post" action="/admin/"><button name="logout" value="1" class="plain">Logout</button></form>
    </header>
    <main>
      <dl class="tiles">$tiles</dl>
      <section><h2>எந்த book, எத்தனை</h2>
        <p class="note">Combo வாங்கினால் அதில் உள்ள ஒவ்வொரு book-க்கும் ஒன்று சேரும். ஒருவரே பல முறை download செய்தால் அதுவும் Downloads-ல் சேரும்.</p>
        $paidBooks
        $freeBooks
        <p class="note">Free book-க்கு, form அனுப்பிய எண்ணிக்கைதான் download. Sample PDF downloads எண்ணப்படுவதில்லை.</p>
      </section>
      $buyers
      $readers
      $unpaid
      <section id="give"><h2>பணம் வந்த பிறகு link அனுப்பு</h2>
        <p class="note">Razorpay இல்லாமல் (வெளிநாட்டிலிருந்து dollar-ல்) பணம் கட்டியவர்களுக்கு மட்டும். பணம் உன் account-க்கு வந்ததைப் பார்த்த பிறகு அனுப்பு. இது Buyers list-ல் ₹0 என்று சேரும்.</p>
        $done
        <form method="post" action="/admin/" class="give">
          <label>Book<select name="product">$options</select></label>
          <label>பெயர்<input name="name" maxlength="100" required></label>
          <label>Email<input name="email" type="email" maxlength="150" required></label>
          <label>Payment விவரம்<input name="reference" maxlength="60" placeholder="$5, transaction ID" required></label>
          <button name="give" value="1">Link அனுப்பு</button>
        </form>
      </section>
    </main>
    HTML);
} catch (Throwable $e) {
    error_log('admin: ' . $e->getMessage());
    page('<main class="login"><h1>Admin</h1><p>Data-வைப் படிக்க முடியவில்லை. Server error log-ஐப் பார்க்கவும்.</p></main>', 500);
}
