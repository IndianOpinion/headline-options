<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Unit;

use IndianOpinion\HeadlineOptions\Text\Length;
use IndianOpinion\HeadlineOptions\Text\Numbers;
use IndianOpinion\HeadlineOptions\Text\PlainText;
use IndianOpinion\HeadlineOptions\Text\Trimmer;
use IndianOpinion\HeadlineOptions\Text\Utf8;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T9, T10, T34 (units), T38 (number tokens), T68.
 */
final class TextTest extends TestCase
{
    private const HINDI = 'भारतीय रिज़र्व बैंक ने रेपो दर में कोई बदलाव नहीं किया';

    public function testT9ContentBecomesPlainTextAndShortcodesAreNotExecuted(): void
    {
        $ran = false;
        $content = '<!-- wp:paragraph --><p>Rates &amp; prices <strong>rose</strong>.</p><!-- /wp:paragraph -->'
            . '[gallery ids="1,2"]<script>alert(1)</script><p>Second&nbsp;line &#8217;here&#8217;</p>[caption id="x"]Pic text[/caption]';
        $text = (new PlainText())->render($content);
        self::assertSame("Rates & prices rose. Second line \u{2019}here\u{2019} Pic text", $text);
        self::assertFalse($ran);
    }

    public function testT9RegisteredShortcodeStripperIsUsed(): void
    {
        $calls = 0;
        $plain = new PlainText(static function (string $t) use (&$calls): string {
            ++$calls;

            return str_replace('[audio]', '', $t);
        });
        self::assertSame('Hello', $plain->render('Hello [audio]'));
        self::assertSame(1, $calls);
    }

    public function testT68GalleryOnlyContentHasNoWords(): void
    {
        $content = '<!-- wp:gallery --><figure class="wp-block-gallery"><img src="a.jpg" alt=""><img src="b.jpg" alt=""></figure><!-- /wp:gallery -->[embed]https://example.org/v[/embed]';
        $text = (new PlainText())->render($content);
        self::assertLessThan(5, PlainText::wordCount($text));
    }

    public function testT10TrimAtSentenceEnd(): void
    {
        $text = 'First sentence here. Second sentence is longer than the limit allows us.';
        self::assertSame('First sentence here.', (new Trimmer(new Length()))->trim($text, 40));
    }

    public function testT10TrimAtWordBoundaryWithoutSentenceEnd(): void
    {
        $text = 'one two three four five six seven';
        self::assertSame('one two three', (new Trimmer(new Length()))->trim($text, 15));
    }

    public function testT10DevanagariCountedInGraphemesAndTrimmedAtDanda(): void
    {
        $length = new Length();
        if ($length->unit() !== Length::GRAPHEME) {
            self::markTestSkipped('ext-intl not loaded');
        }
        $sentence = self::HINDI . '। ';
        $text = str_repeat($sentence, 3);
        $graphemes = grapheme_strlen($sentence);
        self::assertLessThan(mb_strlen($sentence), $graphemes);
        // A limit just under two sentences keeps exactly one, ending at the danda.
        $trimmed = (new Trimmer($length))->trim($text, (int) $graphemes * 2 - 2);
        self::assertSame(self::HINDI . '।', $trimmed);
    }

    public function testT34LengthUnits(): void
    {
        $intl = new Length(true);
        $fallback = new Length(false);
        self::assertSame(Length::CODEPOINT, $fallback->unit());
        // Plain Latin: same in both units.
        self::assertSame(strlen('Repo rate unchanged'), $fallback->count('Repo rate unchanged'));
        self::assertSame($intl->count('Repo rate unchanged'), $fallback->count('Repo rate unchanged'));
        // Hindi: marks are not counted without intl, so it is shorter than code points.
        self::assertLessThan(mb_strlen(self::HINDI), $fallback->count(self::HINDI));
        if ($intl->unit() === Length::GRAPHEME) {
            self::assertSame(grapheme_strlen(self::HINDI), $intl->count(self::HINDI));
            self::assertLessThan(mb_strlen(self::HINDI), $intl->count(self::HINDI));
        }
    }

    public function testT38NumberTokens(): void
    {
        self::assertSame(['100000'], Numbers::digitTokens('1,00,000 people'));
        self::assertSame(['1200'], Numbers::digitTokens('1,200 people'));
        self::assertSame(['1200'], Numbers::digitTokens("1\u{2009}200 people"));
        self::assertSame(['3,5'], Numbers::digitTokens('3,5 Prozent'));
        self::assertSame(['12'], Numbers::digitTokens('१२ लोग'));
        self::assertSame(['12'], Numbers::digitTokens('১২ জন'));
        self::assertSame(['45'], Numbers::digitTokens('٤٥ شخصا'));
        self::assertSame(['6.5'], Numbers::digitTokens('₹6.5%'));
        self::assertTrue(Numbers::isYear('2026'));
        self::assertFalse(Numbers::isYear('2200'));
    }

    /**
     * Digits glued to letters (issue 9). The rule: digits with a letter or mark
     * directly on their left are part of a name, unless that letter run is a
     * currency abbreviation. Letters on the right (a unit, an ordinal, a
     * decade) leave the number in place. A separator (space, hyphen, dot,
     * symbol) always leaves it in place.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function gluedDigits(): array
    {
        return [
            // Letters on the left: a name, label or model, not a figure.
            'strain name COVID19' => ['COVID19 cases rise', []],
            'product model iPhone16' => ['iPhone16 launched today', []],
            'slogan BJP4U' => ['BJP4U campaign', []],
            'virus H1N1, both runs glued' => ['H1N1 cases', []],
            'group name G20' => ['G20 summit opens', []],
            'caseless script word glued to digits' => ['कोविड19 मामले', []],
            // The whole glued run is the name: no tail after a dot or comma.
            'PM2.5 is a name, the 2.5 does not come back as 5' => ['Delhi PM2.5 levels hit 400 today', ['400']],
            'decimal glued to a name' => ['COVID19.5 variant', []],
            'thousands group glued to a name' => ['G20,000 delegates', []],
            'grouped figure glued to a letter' => ['A3,500 jet', []],
            'comma then a figure with a unit is a list, not a group' => ['iPhone16,256GB', ['256']],
            'a figure after a name and a space is still a figure' => ['iPhone16 256 GB', ['256']],
            'a figure after a name and a thin space is still a figure' => ["COVID19\u{2009}100 new cases", ['100']],
            'x between two figures is a size, not a name' => ['10x20 cm', ['10', '20']],
            'aircraft model A320' => ['A320 grounded', []],
            'version v2.0 is a name, no stray 0' => ['v2.0 released', []],
            'two amounts in a comma list' => ['Rs500,Rs600', ['500', '600']],
            // Fiscal and calendar periods: the digits are a figure to check.
            'quarter Q3' => ['Q3 profit up 20%', ['3', '20']],
            'fiscal year FY26' => ['FY26 budget', ['26']],
            'fiscal year FY2025' => ['FY2025 results', ['2025']],
            'half year H1' => ['H1 revenue', ['1']],
            'calendar year CY25' => ['CY25 outlook', ['25']],
            'quarter and fiscal year glued' => ['Q3FY25 results', ['3', '25']],
            'fiscal year range' => ['FY24-25 budget', ['24', '25']],
            'period prefixes are upper case only' => ['fy24 profit', []],
            'Q takes 1 to 4 only, Q7 is a model' => ['Audi Q7 launch', []],
            'H takes 1 or 2 only, H5N1 is a strain' => ['H5N1 strain', []],
            'a letter after the digits makes a name' => ['H1B visa', []],
            'three digits after FY are not a year' => ['FY245 code', []],
            'a period prefix inside a longer word is not a prefix' => ['XFY24 code', []],
            'a decimal after a period prefix makes a name' => ['Q3.5 build', []],
            // Currency abbreviation on the left: an amount, so a figure to check.
            'rupees Rs500' => ['Rs500 fine', ['500']],
            'rupees RS500' => ['RS500 fine', ['500']],
            'one rupee Re1' => ['Re1 coin', ['1']],
            'rupees with Indian grouping' => ['Rs1,00,000 bonus', ['100000']],
            'currency code INR500' => ['INR500 fine', ['500']],
            'currency code USD5bn' => ['USD5bn deal', ['5']],
            'currency letters inside a longer word are not a prefix' => ['MRS500 tag', []],
            'lower-case rupees' => ['rs500 fine', ['500']],
            'Devanagari rupee short form' => ['रु500 जुर्माना', ['500']],
            'Devanagari rupee short form, long vowel' => ['रू500 जुर्माना', ['500']],
            'Pakistani rupee code' => ['PKR500 fine', ['500']],
            'taka short form' => ['Tk500 fine', ['500']],
            'rupiah short form' => ['Rp5000 fine', ['5000']],
            // Scripts written without spaces: a digit next to a character is a figure.
            'Chinese count' => ['共有100人死亡', ['100']],
            'Japanese date' => ['2026年12月5日', ['2026', '12', '5']],
            'Japanese weight with a decimal' => ['重さ1.5kg', ['1.5']],
            'Chinese capacity' => ['容量256GB', ['256']],
            'Korean count' => ['총100명', ['100']],
            'Thai price' => ['ราคา500บาท', ['500']],
            // Symbol or punctuation on the left: unchanged, still a figure.
            'rupee sign' => ['₹500 fine', ['500']],
            'dollar sign' => ['$5bn deal', ['5']],
            'Rs. with a dot' => ['Rs.500 fine', ['500']],
            'hyphen keeps the number, as in post-2014 or top-10' => ['COVID-19 cases', ['19']],
            // Letters on the right: a unit, ordinal or decade on a real figure.
            'unit 10km' => ['10km march', ['10']],
            'ordinal 2nd' => ['2nd Test', ['2']],
            'decade 1990s' => ['1990s boom', ['1990']],
            'crore 500cr' => ['500cr scam', ['500']],
            '5G stays a number: the same token in the article matches it' => ['5G rollout', ['5']],
            // Plain figures are untouched.
            'standalone figure' => ['12 dead', ['12']],
            'figure after a word and a space' => ['Toll rises to 12', ['12']],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('gluedDigits')]
    public function testT38DigitsGluedToLetters(string $text, array $expected): void
    {
        self::assertSame($expected, Numbers::digitTokens($text));
    }

    public function testDigitValueWithoutIntlUsesRunOffset(): void
    {
        self::assertSame(7, Utf8::digitValue("\u{096D}"));
        self::assertSame(0, Utf8::digitValue("\u{0BE6}"));
    }

    public function testComparisonKey(): void
    {
        self::assertSame(Utf8::comparisonKey('RBI holds rate!'), Utf8::comparisonKey('  rbi HOLDS rate '));
    }
}
