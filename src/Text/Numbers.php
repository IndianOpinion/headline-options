<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Text;

/**
 * Finds numbers in text and turns them into comparable digit strings.
 *
 * Native digits are mapped to ASCII first. Grouping separators are removed
 * only in three patterns: Western (`1,200,000`), Indian (`12,00,000`) and
 * thin or narrow no-break space (`1 200`). Everything else is compared as
 * written, so a decimal comma (`3,5`) stays `3,5` and never becomes `35`.
 * Numbers are never parsed as floats.
 *
 * Digits glued to a letter on their left are part of a name, not a figure:
 * `COVID19`, `iPhone16`, `G20`, `A320`, `PM2.5`. The whole glued run is the
 * name, including a decimal (`PM2.5`) or digits after a comma (`G20,000`),
 * so no tail of it comes back as a number. A comma followed by digits and a
 * letter ends the name (`iPhone16,256GB` gives 256), and so does any space
 * (`iPhone16 256 GB` gives 256). This applies only to scripts that put spaces between words
 * (Latin, Devanagari and the like). In Chinese, Japanese, Korean, Thai, Lao,
 * Khmer, Myanmar and Tibetan text a digit run next to a character is a
 * figure (`共有100人`, `2026年12月5日`).
 *
 * Exceptions that keep the figure: a currency short form standing as its own
 * word (`Rs500`, `rs500`, `Re1`, `INR500`, `PKR500`, `Tk500`, `Rp5000`,
 * `रु500`, `रू500`), an `x` between two figures (`10x20`), and a fiscal or
 * calendar period (`FY24`, `FY2025`, `CY25`, `Q3`, `H1`, `Q3FY25`; see
 * PERIOD). Letters on the right (`10km`, `2nd`, `1990s`, `5G`) and any
 * separator on the left (`COVID-19`, `Rs.500`, `₹500`) leave the number in
 * place.
 */
final class Numbers
{
    /** Scripts written without spaces between words. */
    private const NO_SPACE = '\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Bopomofo}'
        . '\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}\p{Tibetan}';

    /**
     * Each lookbehind branch has a fixed length, as PCRE2 before 10.43
     * requires. A currency short form must start a word.
     */
    private const CURRENCY = '(?<=(?<![\p{L}\p{M}])(?i:rs|re|tk|rp))'
        . '|(?<=(?<![\p{L}\p{M}])(?:रु|रू))'
        . '|(?<=(?<![\p{L}\p{M}])(?i:inr|usd|eur|gbp|aed|pkr|npr|lkr|bdt))';

    /**
     * A fiscal or calendar period whose digits are a figure: `FY` or `CY`
     * with two or four digits, `Q` with 1 to 4, `H` with 1 or 2, and a
     * quarter or half glued to a year (`Q3FY25`). The prefix must be the
     * whole word in capitals: `fy24`, `XFY24`, `Q7`, `H5N1`, `H1B` and
     * `Q3.5` are still names. Each lookbehind branch has a fixed length.
     */
    private const PERIOD_END = '(?![\p{L}\p{M}\p{Nd}]|[.,]\p{Nd})';

    private const PERIOD = '(?<period>'
        . '(?:(?<=(?<![\p{L}\p{M}\p{Nd}])(?:FY|CY))|(?<=(?<![\p{L}\p{M}\p{Nd}])(?:Q[1-4]|H[12])(?:FY|CY)))'
        . '(?:[0-9]{4}|[0-9]{2})' . self::PERIOD_END
        . '|(?:(?<=(?<![\p{L}\p{M}\p{Nd}])Q)[1-4]|(?<=(?<![\p{L}\p{M}\p{Nd}])H)[12])'
        . '(?:(?=(?:FY|CY)(?:[0-9]{4}|[0-9]{2})' . self::PERIOD_END . ')|' . self::PERIOD_END . ')'
        . ')';

    private const PATTERN = '/(?:'
        // A figure: nothing glued on the left, or a currency short form, or
        // an "x" between two figures.
        . '(?:(?<!\d)(?:(?<![\p{L}\p{M}])|(?<=[' . self::NO_SPACE . ']))|' . self::CURRENCY . '|(?<=\d[xX]))'
        . '(?:'
        . '(?<indian>\d{1,2}(?:,\d{2})+,\d{3})'
        . '|(?<western>\d{1,3}(?:,\d{3})+)'
        . '|(?<spaced>\d{1,3}(?:[\x{2009}\x{202F}]\d{3})+)'
        . '|(?<plain>\d+)'
        . ')(?<decimal>[.,]\d+)?(?![\d])'
        // Or a fiscal or calendar period such as FY24 or Q3.
        . '|' . self::PERIOD
        // Or a name: the whole digit run glued to a letter of a spaced
        // script, matched only so that it is skipped as one piece.
        . '|(?<=[\p{L}\p{M}])(?<![' . self::NO_SPACE . '])'
        . '(?<glued>\d+(?:\.\d+|,\d+(?![\p{L}\p{M}\d]))*)'
        . ')/u';

    /**
     * Digit tokens found in the text, in order, normalised.
     *
     * @return list<string>
     */
    public static function digitTokens(string $text): array
    {
        $text = Utf8::asciiDigits($text);
        if (preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER) === false) {
            return [];
        }
        $out = [];
        foreach ($matches as $m) {
            if (($m['period'] ?? '') !== '') {
                $out[] = $m['period'];
                continue;
            }
            if (isset($m['glued'])) {
                // A name such as COVID19 or PM2.5: skipped as one piece.
                continue;
            }
            $integer = '';
            foreach (['indian', 'western', 'spaced', 'plain'] as $group) {
                if (isset($m[$group]) && $m[$group] !== '') {
                    $integer = $m[$group];
                    break;
                }
            }
            $integer = str_replace([',', "\u{2009}", "\u{202F}"], '', $integer);
            $out[] = $integer . ($m['decimal'] ?? '');
        }

        return $out;
    }

    /**
     * Number words found in the text, as the lower-case words.
     *
     * @param array<string, string> $words word => digit value
     * @return list<string>
     */
    public static function wordTokens(string $text, array $words): array
    {
        if ($words === []) {
            return [];
        }
        $out = [];
        foreach (Utf8::words(Utf8::fold($text)) as $word) {
            if (isset($words[$word])) {
                $out[] = $word;
            }
        }

        return $out;
    }

    /** True for a four-digit year from 1800 to 2100. */
    public static function isYear(string $token): bool
    {
        return preg_match('/^\d{4}$/', $token) === 1 && (int) $token >= 1800 && (int) $token <= 2100;
    }
}
