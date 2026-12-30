<?php
declare(strict_types=1);

/** What the admin page shows. Reads the orders and free-readers.csv in course-store/ and changes nothing. */
final class Report
{
    // "book" in free-readers.csv (see FREE_BOOKS in api/lead.php) => title.
    private const FREE_TITLES = [
        'sontha-kaniniyil-sontha-ai' => 'சொந்தக் கணினியில் சொந்த AI',
        'your-own-ai' => 'Your Own AI',
        'resume-checklist-en' => 'Resume checklist, English',
        'resume-checklist-ta' => 'Resume checklist, Tamil',
    ];

    /** @var list<array> paid and refunded orders */
    public array $buyers = [];
    /** @var list<array> orders that were started but not paid */
    public array $unpaid = [];
    /** @var list<array> */
    public array $readers = [];

    public function __construct(Shop $shop, string $dir)
    {
        $bought = [];
        $open = [];
        foreach ($shop->orders() as $o) {
            if (!isset(Shop::PRODUCTS[$o['product']])) continue;
            $row = [
                'date' => self::ist($o['paid_at'] ?? $o['created_at']),
                'name' => $o['name'],
                'email' => $o['email'],
                'book' => Shop::title($o['product']),
                'edition' => Shop::PRODUCTS[$o['product']]['label'],
                'rupees' => intdiv((int) $o['amount'], 100),
                'status' => $o['status'],
                'downloads' => array_sum($o['downloads']),
                'payment_id' => (string) $o['payment_id'],
                'test' => (bool) $o['test'],
                'product' => $o['product'],
                'files' => self::perFile($o['downloads']),
            ];
            $who = strtolower($o['email']) . '|' . $o['product'];
            if ($o['status'] === 'created') {
                $open[] = [$who, $row];
            } else {
                $this->buyers[] = $row;
                $bought[$who] = true;
            }
        }
        // Someone who closed the payment window and then paid on a second try is a buyer, not an unpaid order.
        foreach ($open as [$who, $row]) if (!isset($bought[$who])) $this->unpaid[] = $row;
        usort($this->buyers, fn($a, $b) => $b['date'] <=> $a['date']);
        $this->readers = array_reverse(self::freeReaders("$dir/free-readers.csv"));
    }

    private static function ist(string $time): string
    {
        return (new DateTime($time))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d H:i');
    }

    /** Saved counts are per revision ("claude-en-1766900000"); this adds them up per file. */
    private static function perFile(array $downloads): array
    {
        $files = [];
        foreach ($downloads as $revision => $n) {
            $file = preg_replace('/-\d+$/', '', (string) $revision);
            $files[$file] = ($files[$file] ?? 0) + (int) $n;
        }
        return $files;
    }

    private static function freeReaders(string $path): array
    {
        $fh = is_file($path) ? fopen($path, 'r') : false;
        if (!$fh) return [];
        flock($fh, LOCK_SH);
        $rows = [];
        $head = fgetcsv($fh, null, ',', '"', '') ?: [];
        $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($head[0] ?? ''));
        while (($line = fgetcsv($fh, null, ',', '"', '')) !== false) {
            if (count($line) !== count($head)) continue;
            // api/lead.php puts ' before a cell that a spreadsheet would run as a formula, such as +91...
            $r = array_combine($head, array_map(fn($v) => preg_replace("/^'(?=[=+\\-@])/", '', (string) $v), $line));
            $contact = $r['contact'] ?? '';
            $email = str_contains($contact, '@');
            $book = $r['book'] ?? '';
            $rows[] = [
                'date' => $r['received_ist'] ?? '',
                'name' => $r['name'] ?? '',
                'email' => $email ? $contact : '',
                'phone' => $email ? '' : self::phone($contact),
                'book' => self::FREE_TITLES[$book] ?? $book,
                'updates' => ($r['wants_updates'] ?? '') === 'yes',
                'source' => $r['source'] ?? '',
            ];
        }
        fclose($fh);
        return $rows;
    }

    /** Digits with the country code. Ten digits, with or without a leading 0, are an Indian number. */
    private static function phone(string $v): string
    {
        $d = preg_replace('/\D/', '', $v);
        if (!str_starts_with(trim($v), '+') && strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
        return strlen($d) === 10 && !str_starts_with(trim($v), '+') ? "91$d" : $d;
    }

    private static function people(array $rows): int
    {
        return count(array_unique(array_map(fn($r) => strtolower($r['email'] ?: $r['phone'] ?? ''), $rows)));
    }

    public function totals(): array
    {
        $paid = $this->paid();
        return [
            'buyers' => self::people($paid),
            'sold' => count($paid),
            'rupees' => array_sum(array_column($paid, 'rupees')),
            'downloads' => array_sum(array_column($paid, 'downloads')),
            'readers' => self::people($this->readers),
            'forms' => count($this->readers),
            'updates' => self::people(array_filter($this->readers, fn($r) => $r['updates'])),
        ];
    }

    private function paid(): array
    {
        return array_filter($this->buyers, fn($r) => $r['status'] === 'paid' && !$r['test']);
    }

    /** Paid books, most sold first. A combo of two books counts as one sale of each. */
    public function paidBooks(): array
    {
        $books = [];
        foreach (Shop::BOOKS as $url => $title) {
            $files = [];
            foreach (Shop::PRODUCTS as $p) if ($p['book'] === $url) $files = array_merge($files, $p['files']);
            $files = array_unique($files);
            $row = ['title' => $title, 'sold' => 0, 'took' => 0, 'downloads' => 0, 'files' => []];
            foreach ($this->paid() as $o) {
                if (!array_intersect(Shop::PRODUCTS[$o['product']]['files'], $files)) continue;
                $row['sold']++;
                $mine = array_intersect_key($o['files'], array_flip($files));
                if ($mine) $row['took']++;
                foreach ($mine as $f => $n) {
                    $row['downloads'] += $n;
                    $label = Shop::FILES[$f]['label'];
                    $row['files'][$label] = ($row['files'][$label] ?? 0) + $n;
                }
            }
            $books[] = $row;
        }
        usort($books, fn($a, $b) => $b['sold'] <=> $a['sold']);
        return $books;
    }

    public function freeBooks(): array
    {
        $by = array_fill_keys(self::FREE_TITLES, []);
        foreach ($this->readers as $r) $by[$r['book']][] = $r;
        return array_map(fn($title, $rows) => ['title' => (string) $title, 'forms' => count($rows), 'people' => self::people($rows)], array_keys($by), $by);
    }

    /** @return array{0:list<string>,1:list<array>}|null header and rows of one Excel file */
    public function export(string $list): ?array
    {
        $orders = fn(array $rows) => [
            ['Date (IST)', 'Name', 'Email', 'Book', 'Edition', 'Rupees', 'Status', 'Downloads', 'Payment ID'],
            array_map(fn($r) => [$r['date'], $r['name'], $r['email'], $r['book'], $r['edition'], $r['rupees'], $r['test'] ? 'test' : $r['status'], $r['downloads'], $r['payment_id']], $rows),
        ];
        $readers = fn(array $rows) => [
            ['Date (IST)', 'Name', 'Email', 'Phone', 'Book', 'Wants updates', 'Came from'],
            // The space keeps Excel from turning a long number into 9.19E+11.
            array_map(fn($r) => [$r['date'], $r['name'], $r['email'], preg_replace('/^(\d{2})(\d{5})(\d{5})$/', '$1 $2 $3', $r['phone']), $r['book'], $r['updates'] ? 'yes' : 'no', $r['source']], $rows),
        ];
        return match ($list) {
            'buyers' => $orders($this->buyers),
            'unpaid' => $orders($this->unpaid),
            'readers' => $readers($this->readers),
            'updates' => $readers(array_values(array_filter($this->readers, fn($r) => $r['updates']))),
            default => null,
        };
    }
}
