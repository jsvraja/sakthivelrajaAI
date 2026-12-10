<?php
// Platform text limits. Google RSA: headline 30, description 90, path 15.
// Sitelink text 25, lines 35; callout 25; snippet value 25. Meta headline ~40, description ~30.
final class Limits
{
    const HEADLINE = 30, DESCRIPTION = 90, PATH = 15, SITELINK_TEXT = 25, SITELINK_LINE = 35,
        CALLOUT = 25, SNIPPET = 25, PMAX_LONG = 90, META_HEADLINE = 40, META_DESCRIPTION = 30;

    public static function fits(string $s, int $limit): bool
    {
        return Text::len($s) <= $limit;
    }

    public static function annotate(array $list, int $limit): array
    {
        return array_map(function ($t) use ($limit) {
            $t = trim(is_array($t) ? ($t['text'] ?? '') : (string) $t);
            return ['text' => $t, 'len' => Text::len($t), 'limit' => $limit, 'ok' => Text::len($t) <= $limit];
        }, $list);
    }

    public static function cleanPath(?string $p): string
    {
        return mb_substr(preg_replace('/[^\p{L}\p{N}-]/u', '', preg_replace('/\s+/', '-', (string) $p)), 0, self::PATH);
    }

    public static function annotateGoogle(array $g): array
    {
        foreach ($g['adGroups'] as &$ag) {
            $ag['headlines'] = self::annotate($ag['headlines'], self::HEADLINE);
            $ag['descriptions'] = self::annotate($ag['descriptions'], self::DESCRIPTION);
            $ag['path1'] = self::cleanPath($ag['path1']);
            $ag['path2'] = self::cleanPath($ag['path2']);
        }
        unset($ag);
        $g['callouts'] = self::annotate($g['callouts'], self::CALLOUT);
        $g['snippet']['values'] = self::annotate($g['snippet']['values'], self::SNIPPET);
        $g['sitelinks'] = array_map(fn($s) => $s + ['ok' => self::fits($s['text'], self::SITELINK_TEXT) && self::fits($s['line1'], self::SITELINK_LINE) && self::fits($s['line2'], self::SITELINK_LINE)], $g['sitelinks']);
        $g['pmax']['headlines'] = self::annotate($g['pmax']['headlines'], self::HEADLINE);
        $g['pmax']['longHeadlines'] = self::annotate($g['pmax']['longHeadlines'], self::PMAX_LONG);
        $g['pmax']['descriptions'] = self::annotate($g['pmax']['descriptions'], self::DESCRIPTION);
        return $g;
    }

    public static function annotateMeta(array $m): array
    {
        foreach ($m['ads'] as &$a) {
            $a['headlineOk'] = self::fits($a['headline'], self::META_HEADLINE);
            $a['descriptionOk'] = self::fits($a['description'], self::META_DESCRIPTION);
            $a['primaryLen'] = Text::len($a['primaryText']);
        }
        unset($a);
        return $m;
    }
}
