<?php
declare(strict_types=1);

/**
 * Orders and paid downloads. Everything private sits in one folder next to public_html:
 *   course-store/config.php       Razorpay keys
 *   course-store/files/*          the paid files
 *   course-store/orders/*.json    one file per order
 *   course-store/link-secret.txt  signs download links (created automatically)
 */
final class Shop
{
    // Folder of each book's sales page => its title.
    public const BOOKS = [
        '/courses/ai-zero-to-builder/' => 'AI Zero to Builder',
        '/books/claude-made-simple/' => 'Claude Made Simple',
        '/books/kadaikaararkalukku-ai/' => 'கடைக்காரர்களுக்கு AI', // Tamil only, so it has no ta/ page
        '/books/sontha-kaniniyil-sontha-ai/' => 'சொந்த AI: அடுத்த கட்டம்', // the paid edition; the free one on the same page goes through api/lead.php
        '/books/your-own-ai/' => 'Your Own AI: The Next Step', // the same in English
        '/books/ai-for-your-job-search/' => 'AI for Your Job Search / வேலை தேட AI',
        '/books/make-videos-with-ai/' => 'Make Videos with AI / AI வீடியோ உருவாக்குவது எப்படி',
        '/books/which-ai-for-my-work/' => 'Which AI for My Work? / என் வேலைக்கு எந்த AI?',
    ];
    // Saved orders hold the product and file ids below, so never rename or reuse an id.
    public const FILES = [
        'en' => ['label' => 'English PDF', 'file' => 'english.pdf', 'name' => 'AI-Zero-to-Builder-English.pdf'],
        'ta' => ['label' => 'Tamil PDF', 'file' => 'tamil.pdf', 'name' => 'AI-Zero-to-Builder-Tamil.pdf'],
        'claude-en' => ['label' => 'English PDF', 'file' => 'claude-english.pdf', 'name' => 'Claude-Made-Simple-English.pdf'],
        'claude-ta' => ['label' => 'Tamil PDF', 'file' => 'claude-tamil.pdf', 'name' => 'Claude-Made-Simple-Tamil.pdf'],
        'shop-ta' => ['label' => 'Tamil PDF', 'file' => 'shop-tamil.pdf', 'name' => 'Kadaikaararkalukku-AI-Tamil.pdf'],
        'localai-ta' => ['label' => 'Tamil PDF', 'file' => 'localai-tamil.pdf', 'name' => 'Sontha-AI-Adutha-Kattam-Tamil.pdf'],
        'localai-code' => ['label' => 'Code files', 'file' => 'localai-code.zip', 'name' => 'sontha-ai-code.zip'],
        'localai-en' => ['label' => 'English PDF', 'file' => 'localai-english.pdf', 'name' => 'Your-Own-AI-The-Next-Step.pdf'],
        'localai-code-en' => ['label' => 'Code files', 'file' => 'localai-code-en.zip', 'name' => 'your-own-ai-code.zip'],
        'job-ta' => ['label' => 'Tamil PDF', 'file' => 'job-tamil.pdf', 'name' => 'Velai-Theda-AI-Tamil.pdf'],
        'job-en' => ['label' => 'English PDF', 'file' => 'job-english.pdf', 'name' => 'AI-for-Your-Job-Search-English.pdf'],
        'video-ta' => ['label' => 'Tamil PDF', 'file' => 'video-tamil.pdf', 'name' => 'AI-Video-Uruvakkuvathu-Eppadi-Tamil.pdf'],
        'video-en' => ['label' => 'English PDF', 'file' => 'video-english.pdf', 'name' => 'Make-Videos-with-AI-English.pdf'],
        // 'opens': a page the buyer uses in the browser, as often as they like, instead of a file to save.
        'toolkit-app' => ['label' => 'search page', 'file' => 'toolkit-app.html', 'name' => 'which-ai-for-my-work.html', 'opens' => true],
        'toolkit-ta' => ['label' => 'Tamil PDF', 'file' => 'toolkit-tamil.pdf', 'name' => 'En-Velaikku-Entha-AI-Tamil.pdf'],
        'toolkit-en' => ['label' => 'English PDF', 'file' => 'toolkit-english.pdf', 'name' => 'Which-AI-for-My-Work-English.pdf'],
        'toolkit-xls-ta' => ['label' => 'Tamil Excel sheets', 'file' => 'toolkit-tamil.xlsx', 'name' => 'AI-Toolkit-Sheets-Tamil.xlsx'],
        'toolkit-xls-en' => ['label' => 'English Excel sheets', 'file' => 'toolkit-english.xlsx', 'name' => 'AI-Toolkit-Sheets-English.xlsx'],
    ];
    // Prices in rupees. The same numbers are printed on the sales pages; tests/run.php checks they match.
    public const PRODUCTS = [
        'ta' => ['book' => '/courses/ai-zero-to-builder/', 'label' => 'Tamil edition', 'files' => ['ta'], 'launch' => 149, 'regular' => 249],
        'en' => ['book' => '/courses/ai-zero-to-builder/', 'label' => 'English edition', 'files' => ['en'], 'launch' => 149, 'regular' => 249],
        'both' => ['book' => '/courses/ai-zero-to-builder/', 'label' => 'Tamil + English combo', 'files' => ['ta', 'en'], 'launch' => 199, 'regular' => 349],
        'claude-ta' => ['book' => '/books/claude-made-simple/', 'label' => 'Tamil edition', 'files' => ['claude-ta'], 'launch' => 149, 'regular' => 149],
        'claude-en' => ['book' => '/books/claude-made-simple/', 'label' => 'English edition', 'files' => ['claude-en'], 'launch' => 149, 'regular' => 149],
        'claude-both' => ['book' => '/books/claude-made-simple/', 'label' => 'Tamil + English combo', 'files' => ['claude-ta', 'claude-en'], 'launch' => 199, 'regular' => 199],
        // 'launch_until' is the last day of the launch price, in India time. The regular price follows by itself.
        'shop-ta' => ['book' => '/books/kadaikaararkalukku-ai/', 'label' => 'Tamil edition', 'files' => ['shop-ta'], 'launch' => 49, 'regular' => 199, 'launch_until' => '2027-01-15'],
        'localai-ta' => ['book' => '/books/sontha-kaniniyil-sontha-ai/', 'label' => 'Tamil edition', 'files' => ['localai-ta', 'localai-code'], 'launch' => 299, 'regular' => 299],
        'localai-en' => ['book' => '/books/your-own-ai/', 'label' => 'English edition', 'files' => ['localai-en', 'localai-code-en'], 'launch' => 299, 'regular' => 299],
        'job-ta' => ['book' => '/books/ai-for-your-job-search/', 'label' => 'Tamil edition', 'files' => ['job-ta'], 'launch' => 49, 'regular' => 149, 'launch_until' => '2027-01-15'],
        'job-en' => ['book' => '/books/ai-for-your-job-search/', 'label' => 'English edition', 'files' => ['job-en'], 'launch' => 49, 'regular' => 149, 'launch_until' => '2027-01-15'],
        'video-ta' => ['book' => '/books/make-videos-with-ai/', 'label' => 'Tamil edition', 'files' => ['video-ta'], 'launch' => 49, 'regular' => 149, 'launch_until' => '2027-01-15'],
        'video-en' => ['book' => '/books/make-videos-with-ai/', 'label' => 'English edition', 'files' => ['video-en'], 'launch' => 49, 'regular' => 149, 'launch_until' => '2027-01-15'],
        'toolkit' => ['book' => '/books/which-ai-for-my-work/', 'label' => 'Tamil + English', 'files' => ['toolkit-app', 'toolkit-ta', 'toolkit-en', 'toolkit-xls-ta', 'toolkit-xls-en'], 'launch' => 1, 'regular' => 499, 'launch_until' => '2027-01-15'],
        // These are sold on the pages of both their books, so they belong to no single one.
        'bundle' => ['book' => null, 'title' => 'AI Zero to Builder + Claude Made Simple', 'label' => 'both books, Tamil + English', 'files' => ['ta', 'en', 'claude-ta', 'claude-en'], 'launch' => 299, 'regular' => 299],
        'localai-both' => ['book' => null, 'title' => 'Your Own AI: The Next Step / சொந்த AI: அடுத்த கட்டம்', 'label' => 'Tamil + English combo', 'files' => ['localai-ta', 'localai-code', 'localai-en', 'localai-code-en'], 'launch' => 399, 'regular' => 399],
    ];
    public const LAUNCH_OFFER = true; // false = charge the regular price
    public const MAX_DOWNLOADS = 20; // per order, for each revision of a file

    private array $config;
    private ?Razorpay $api = null;

    public function __construct(private string $dir)
    {
        $file = "$dir/config.php";
        $this->config = is_file($file) ? (array) (include $file) : [];
    }

    public function setting(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }

    public function testMode(): bool
    {
        return !str_starts_with($this->setting('RAZORPAY_KEY_ID'), 'rzp_live_');
    }

    /** Test payments cost nothing, so with test keys only someone who knows the test code may buy. */
    private function mayBuy(string $testCode): bool
    {
        $code = $this->setting('TEST_CODE');
        return !$this->testMode() || ($code !== '' && hash_equals($code, $testCode));
    }

    /** @return array<string,int> product => price in rupees, only what can really be sold right now */
    public function offers(string $testCode = ''): array
    {
        if ($this->setting('RAZORPAY_KEY_ID') === '' || $this->setting('RAZORPAY_KEY_SECRET') === '' || !$this->mayBuy($testCode)) return [];
        $offers = [];
        foreach (self::PRODUCTS as $id => $product) {
            foreach ($product['files'] as $f) if (!is_readable($this->pdf($f))) continue 2;
            $offers[$id] = self::price($id);
        }
        return $offers;
    }

    public static function price(string $product, ?int $now = null): int
    {
        $p = self::PRODUCTS[$product];
        $today = (new DateTime('@' . ($now ?? time())))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d');
        return $p[self::LAUNCH_OFFER && $today <= ($p['launch_until'] ?? $today) ? 'launch' : 'regular'];
    }

    public static function title(string $product): string
    {
        return self::PRODUCTS[$product]['title'] ?? self::BOOKS[self::PRODUCTS[$product]['book']];
    }

    /** What the buyer sees on the download button: the bundle also needs the book's name. */
    public static function fileLabel(string $file, string $product): string
    {
        $label = self::FILES[$file]['label'];
        if (self::PRODUCTS[$product]['book']) return $label;
        foreach (self::PRODUCTS as $p) if ($p['book'] && in_array($file, $p['files'], true)) return self::BOOKS[$p['book']] . ' ' . $label;
        return $label;
    }

    public function pdf(string $file): string
    {
        return $this->dir . '/files/' . self::FILES[$file]['file'];
    }

    /** Changes whenever a revised PDF is uploaded over the old one. Buyers always get the newest file. */
    private function revision(string $file): string
    {
        return $file . '-' . filemtime($this->pdf($file));
    }

    private function api(): Razorpay
    {
        return $this->api ??= new Razorpay(
            $this->setting('RAZORPAY_KEY_ID'),
            $this->setting('RAZORPAY_KEY_SECRET'),
            getenv('COURSE_RAZORPAY_URL') ?: 'https://api.razorpay.com/v1', // the tests point this at a stand-in
        );
    }

    // ---------------------------------------------------------------- orders

    public function createOrder(string $product, string $name, string $email, string $testCode): array
    {
        $price = $this->offers($testCode)[$product] ?? null;
        if ($price === null) throw new UserError('This edition is not on sale right now.', 409);
        $this->linkSecret(); // fail now, not after the buyer has paid, if the folder is not writable
        $amount = $price * 100;
        $remote = $this->api()->createOrder($amount, ['product' => self::title($product) . ", $product", 'email' => $email]);
        $order = [
            'id' => (string) $remote['id'],
            'product' => $product,
            'amount' => $amount,
            'name' => $name,
            'email' => $email,
            'test' => $this->testMode(),
            'status' => 'created', // created -> paid -> refunded
            'payment_id' => null,
            'created_at' => date('c'),
            'paid_at' => null,
            'emailed' => false,
            'downloads' => [],
        ];
        $path = $this->orderPath($order['id']);
        if (!is_dir(dirname($path))) @mkdir(dirname($path), 0700, true);
        if (@file_put_contents($path, json_encode($order, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException("Cannot write $path");
        }
        return $order;
    }

    /** For a buyer who paid outside the checkout, such as in dollars: saves a paid order and mails its link. Admin page only. */
    public function give(string $product, string $name, string $email, string $reference): array
    {
        foreach (self::PRODUCTS[$product]['files'] as $f) if (!is_readable($this->pdf($f))) throw new UserError('This product has no files on the server yet.', 409);
        $order = [
            'id' => 'order_hand' . bin2hex(random_bytes(8)),
            'product' => $product,
            'amount' => 0, // no rupees came through Razorpay
            'name' => $name,
            'email' => $email,
            'test' => $this->testMode(),
            'status' => 'paid',
            'payment_id' => $reference,
            'created_at' => date('c'),
            'paid_at' => date('c'),
            'emailed' => false,
            'downloads' => [],
        ];
        $path = $this->orderPath($order['id']);
        if (!is_dir(dirname($path))) @mkdir(dirname($path), 0700, true);
        if (@file_put_contents($path, json_encode($order, JSON_PRETTY_PRINT), LOCK_EX) === false) throw new RuntimeException("Cannot write $path");
        $sent = $this->mailLink($order);
        return $this->update($order['id'], fn(array $o) => ['emailed' => $sent] + $o);
    }

    private function orderPath(string $id): string
    {
        if (!preg_match('/^order_[A-Za-z0-9]{6,40}$/', $id)) throw new UserError('Order not found.', 404);
        return $this->dir . "/orders/$id.json";
    }

    public function order(string $id): ?array
    {
        $path = $this->orderPath($id);
        if (!is_file($path)) return null;
        $fh = fopen($path, 'r');
        flock($fh, LOCK_SH);
        $order = json_decode((string) stream_get_contents($fh), true);
        fclose($fh);
        return is_array($order) ? $order : null;
    }

    /** @return list<array> every saved order, paid or not, newest first */
    public function orders(): array
    {
        $all = [];
        foreach (glob($this->dir . '/orders/order_*.json') ?: [] as $path) {
            if ($order = $this->order(basename($path, '.json'))) $all[] = $order;
        }
        usort($all, fn($a, $b) => strtotime($b['created_at']) <=> strtotime($a['created_at']));
        return $all;
    }

    /** Changes an order under a lock. $change gets the latest copy and returns the new one. */
    private function update(string $id, callable $change): array
    {
        $fh = fopen($this->orderPath($id), 'r+');
        if (!$fh) throw new RuntimeException("Cannot open order $id");
        flock($fh, LOCK_EX);
        $order = json_decode((string) stream_get_contents($fh), true);
        if (!is_array($order)) throw new RuntimeException("Order $id is unreadable");
        $order = $change($order);
        $json = json_encode($order, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        rewind($fh);
        fwrite($fh, $json);
        ftruncate($fh, strlen($json));
        fclose($fh);
        return $order;
    }

    // --------------------------------------------------------------- payment

    /** Checks the signature Razorpay's checkout hands to the browser after a payment. */
    public function validCheckout(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', "$orderId|$paymentId", $this->setting('RAZORPAY_KEY_SECRET')), $signature);
    }

    public function validWebhook(string $rawBody, string $signature): bool
    {
        $secret = $this->setting('RAZORPAY_WEBHOOK_SECRET');
        return $secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /**
     * Asks Razorpay what really happened to an order and stores the answer. This is the only place
     * an order becomes paid (or refunded); the browser and the webhook only say "look again".
     */
    public function sync(array $order): array
    {
        if ($order['test'] !== $this->testMode()) return $order; // made with the other set of keys
        $captured = $refunded = null;
        foreach ($this->api()->payments($order['id']) as $p) {
            if ((int) ($p['amount'] ?? 0) < $order['amount'] || ($p['currency'] ?? '') !== 'INR') continue;
            if ($p['status'] === 'authorized') $p = $this->api()->capture($p['id'], (int) $p['amount']);
            if ($p['status'] === 'captured') $captured = $p['id'];
            if ($p['status'] === 'refunded') $refunded = $p['id'];
        }
        $status = $captured ? 'paid' : ($refunded ? 'refunded' : $order['status']);
        if ($status === $order['status']) return $order;

        $newlyPaid = false;
        $order = $this->update($order['id'], function (array $o) use ($status, $captured, $refunded, &$newlyPaid) {
            $newlyPaid = $status === 'paid' && $o['paid_at'] === null; // true for one caller only
            if ($newlyPaid) $o['paid_at'] = date('c');
            $o['status'] = $status;
            $o['payment_id'] = $captured ?? $refunded;
            return $o;
        });
        if ($newlyPaid) {
            $sent = $this->mailLink($order);
            $this->mailSeller($order);
            $order = $this->update($order['id'], fn(array $o) => ['emailed' => $sent] + $o);
        }
        return $order;
    }

    // -------------------------------------------------------------- download

    private function linkSecret(): string
    {
        $path = $this->dir . '/link-secret.txt';
        $fh = @fopen($path, 'c+');
        if (!$fh) throw new RuntimeException("Cannot write $path");
        flock($fh, LOCK_EX);
        $secret = trim((string) stream_get_contents($fh));
        if (strlen($secret) < 64) {
            $secret = bin2hex(random_bytes(32));
            rewind($fh);
            fwrite($fh, $secret);
            fflush($fh);
            @chmod($path, 0600);
        }
        fclose($fh);
        return $secret;
    }

    /** Signs the admin login. It changes with the password, so a new password ends every open login. */
    public function adminSignature(string $data): string
    {
        return hash_hmac('sha256', "admin|$data|" . $this->setting('ADMIN_PASSWORD'), $this->linkSecret());
    }

    public function token(array $order): string
    {
        return hash_hmac('sha256', 'download|' . $order['id'], $this->linkSecret());
    }

    public function accessUrl(array $order): string
    {
        return '/courses/api/access?' . http_build_query(['order' => $order['id'], 'key' => $this->token($order)]);
    }

    /** The paid order behind a download link, or a UserError saying why it does not open. */
    public function paidOrder(string $id, string $key): array
    {
        $order = $this->order($id);
        if (!$order || !hash_equals($this->token($order), $key)) throw new UserError('This download link is not valid.', 403);
        if ($order['status'] === 'refunded') throw new UserError('This order was refunded, so the download is closed.', 403);
        if ($order['status'] !== 'paid' || ($order['test'] && !$this->testMode())) {
            throw new UserError('This order has not been paid.', 403);
        }
        return $order;
    }

    public function allows(array $order, string $file): bool
    {
        return in_array($file, self::PRODUCTS[$order['product']]['files'], true);
    }

    /** True for a page that is used in the browser: it has no download limit. */
    public static function opens(string $file): bool
    {
        return self::FILES[$file]['opens'] ?? false;
    }

    public function countDownload(array $order, string $file): void
    {
        $revision = $this->revision($file); // a new revision starts a new count
        $limited = !self::opens($file);
        $this->update($order['id'], function (array $o) use ($revision, $limited) {
            $n = $o['downloads'][$revision] ?? 0;
            if ($limited && $n >= self::MAX_DOWNLOADS) {
                throw new UserError('This link has reached its download limit. Please email us and we will help.', 429);
            }
            $o['downloads'][$revision] = $n + 1;
            return $o;
        });
    }

    // ----------------------------------------------------------------- email

    /** Mails the link again for every paid order of this address, checking recent unpaid ones first. */
    public function resend(string $email): void
    {
        $checks = 5;
        foreach (array_reverse(glob($this->dir . '/orders/order_*.json') ?: []) as $path) {
            $order = $this->order(basename($path, '.json'));
            if (!$order || strcasecmp($order['email'], $email) !== 0) continue;
            if ($order['status'] === 'created' && strtotime($order['created_at']) > time() - 30 * 86400 && $checks-- > 0) {
                $this->sync($order); // paid but the browser closed: this also sends the first mail
                continue;
            }
            if ($order['status'] === 'paid' && $order['test'] === $this->testMode()) $this->mailLink($order);
        }
    }

    private function mailLink(array $order): bool
    {
        $title = self::title($order['product']);
        $body = "Hi {$order['name']},\n\n"
            . "Thank you for buying $title (" . self::PRODUCTS[$order['product']]['label'] . ").\n\n"
            . "Your download page:\nhttps://sakthivelraja.ai" . $this->accessUrl($order) . "\n\n"
            . "Keep this mail. When we revise a book, the same link gives you the new version at no extra cost.\n"
            . "The link is yours alone, so please do not forward it.\n"
            . "Payment ID: {$order['payment_id']}\n\n"
            . "Any trouble? Just reply to this mail.\n\nSakthivel Raja\nsakthivelraja.ai\n";
        return $this->mail($order['email'], "Your download: $title", $body);
    }

    private function mailSeller(array $order): void
    {
        $title = self::title($order['product']);
        $body = ($order['test'] ? "TEST PAYMENT, no real money.\n\n" : '')
            . "Book: $title\n"
            . 'Edition: ' . self::PRODUCTS[$order['product']]['label'] . "\n"
            . 'Amount: Rs. ' . $order['amount'] / 100 . "\n"
            . "Buyer: {$order['name']} <{$order['email']}>\nPayment ID: {$order['payment_id']}\nOrder ID: {$order['id']}\n";
        $this->mail($this->seller(), "Book sold: $title", $body);
    }

    private function from(): string
    {
        return $this->setting('MAIL_FROM') ?: 'hello@sakthivelraja.ai';
    }

    private function seller(): string
    {
        return $this->setting('SELLER_EMAIL') ?: 'hello@sakthivelraja.ai';
    }

    /** Mails the owner about a website enquiry (api/lead.php). Returns how it went out: resend, server or no. */
    public function mailEnquiry(string $subject, string $body, string $replyTo): string
    {
        return $this->deliver($this->seller(), $subject, $body, $replyTo);
    }

    private function mail(string $to, string $subject, string $body): bool
    {
        return $this->deliver($to, $subject, $body, $this->seller()) !== 'no';
    }

    /** Sends through Resend when its key is set, because mail from the hosting server may not reach Gmail. */
    private function deliver(string $to, string $subject, string $body, string $replyTo): string
    {
        if ($this->setting('RESEND_API_KEY') !== '' && $this->resendMail($to, $subject, $body, $replyTo)) return 'resend';
        $from = $this->from();
        $sent = @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), chunk_split(base64_encode($body)), [
            'From' => "Sakthivel Raja <$from>",
            'Reply-To' => $replyTo ?: $this->seller(),
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Transfer-Encoding' => 'base64',
        ], '-f' . $from);
        if (!$sent) error_log("courses: mail to $to was not accepted by the mail server");
        return $sent ? 'server' : 'no';
    }

    private function resendMail(string $to, string $subject, string $body, string $replyTo): bool
    {
        $ch = curl_init(getenv('COURSE_RESEND_URL') ?: 'https://api.resend.com/emails'); // the tests use a stand-in
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode([
                'from' => 'Sakthivel Raja <' . $this->from() . '>',
                'to' => [$to],
                'reply_to' => $replyTo ?: $this->seller(),
                'subject' => $subject,
                'text' => $body,
            ], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $this->setting('RESEND_API_KEY')],
            CURLOPT_USERAGENT => 'course-shop/1.0',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
        ]);
        $answer = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($status >= 200 && $status < 300) return true;
        error_log("courses: Resend refused mail to $to: HTTP $status " . substr((string) $answer, 0, 300));
        return false;
    }
}
