<?php
declare(strict_types=1);

/**
 * Spots names, emails and phone numbers typed only to get past a form: "test", "example@gmail.com", 9999999999.
 * Used by api/lead.php and courses/api.php. It refuses only what is plainly a placeholder: turning a real reader
 * or buyer away costs more than one fake row, so short names, initials and unusual names must always pass.
 */
final class FakeEntry
{
    private const WORDS = ['test', 'tests', 'testing', 'tester', 'example', 'sample', 'demo', 'dummy', 'fake',
        'abc', 'abcd', 'abcde', 'xyz', 'aaa', 'xxx', 'qwerty', 'qwertyuiop'];
    private const NAME_WORDS = ['name', 'first', 'last', 'user', 'username', 'buyer', 'customer', 'entry',
        'none', 'null', 'undefined', 'unknown', 'anonymous', 'டெஸ்ட்', 'டெஸ்டிங்', 'சோதனை', 'உதாரணம்', 'பெயர்'];
    private const FILLER = ['my', 'your', 'full', 'உங்கள்']; // fake only next to another word: My is also a name
    private const DOMAINS = ['test', 'testing', 'example', 'sample', 'dummy', 'fake', 'abc', 'xyz', 'domain', 'yourdomain', 'asdf', 'a', 'b'];
    private const RESERVED_TLDS = ['test', 'example', 'invalid', 'localhost']; // no mail address can end in these
    private const MASH = '/^(?:asdf|asd|sdf|dfg|fgh|ghj|hjk|jkl|qwer|qwe|zxcv|zxc|xcv)+[a-z]?$/';

    /** @return ?string which of the two is fake: 'name', 'contact' or null */
    public static function find(string $name, string $contact): ?string
    {
        if (self::name($name)) return 'name';
        return (str_contains($contact, '@') ? self::email($contact) : self::phone($contact)) ? 'contact' : null;
    }

    public static function name(string $name): bool
    {
        // Letters with their vowel signs, so Tamil words stay whole. Digits and symbols only separate words.
        preg_match_all('/\p{L}[\p{L}\p{M}]*/u', mb_strtolower($name, 'UTF-8'), $m);
        $words = $m[0];
        if (!$words || $words[0] === 'test') return true;
        if (count($words) === 1 && self::mash($words[0])) return true;
        $words = array_diff($words, self::FILLER);
        return $words && array_diff($words, self::WORDS, self::NAME_WORDS) === [];
    }

    public static function email(string $email): bool
    {
        $email = strtolower(trim($email));
        $at = (int) strrpos($email, '@');
        $local = explode('+', substr($email, 0, $at))[0];
        $host = explode('.', substr($email, $at + 1));
        if (in_array(end($host), self::RESERVED_TLDS, true)) return true;
        if (in_array($host[0], self::DOMAINS, true) && count($host) === 2) return true;
        $plain = str_replace(['.', '_', '-'], '', $local);
        // Gmail has no address shorter than six characters.
        if (in_array(implode('.', $host), ['gmail.com', 'googlemail.com'], true) && strlen($plain) < 6) return true;
        // test1 and abc123 are placeholders; abc2004 can be a person.
        $word = (string) preg_replace('/(?:\d{1,2}|123\d*)$/', '', $plain);
        return in_array($word, [...self::WORDS, 'testuser', 'testmail', 'testemail', 'yourname', 'youremail'], true) || self::mash($word);
    }

    public static function phone(string $phone): bool
    {
        $digits = (string) preg_replace('/\D/', '', $phone);
        $last = substr($digits, -10);
        return preg_match('/^(\d)\1+$/', $last) === 1
            || in_array($last, ['1234567890', '0123456789', '9876543210', '0987654321', '1234512345'], true)
            || preg_match('/^0?1234567/', $digits) === 1;
    }

    private static function mash(string $word): bool
    {
        return preg_match(self::MASH, $word) === 1 || preg_match('/^(\p{L})\1{3,}$/u', $word) === 1;
    }
}
