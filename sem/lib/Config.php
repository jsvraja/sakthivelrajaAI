<?php
// Settings come from sem/config.php (created by hand on the server, never committed),
// falling back to environment variables. See config.sample.php.
final class Config
{
    private static ?array $c = null;

    public static function get(string $key, $default = null)
    {
        if (self::$c === null) {
            $file = dirname(__DIR__) . '/config.php';
            self::$c = is_file($file) ? (array) (include $file) : [];
        }
        $v = self::$c[$key] ?? getenv($key);
        return ($v === false || $v === '' || $v === null) ? $default : $v;
    }
}
