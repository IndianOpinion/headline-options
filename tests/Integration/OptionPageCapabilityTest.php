<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\Tests\TestCase;
use IndianOpinion\HeadlineOptions\WordPress\Admin;

/**
 * The settings group capability must not override a policy filter that ran
 * first (issue 26).
 */
final class OptionPageCapabilityTest extends TestCase
{
    private const HOOK = 'option_page_capability_' . Admin::GROUP;

    public function testEarlierDoNotAllowSurvives(): void
    {
        add_filter(self::HOOK, static fn (): string => 'do_not_allow', 10, 0);
        (new Admin())->register();

        self::assertSame('do_not_allow', apply_filters(self::HOOK, 'manage_options'));
    }

    public function testEarlierStricterCapabilitySurvives(): void
    {
        add_filter(self::HOOK, static fn (): string => 'manage_network_options', 10, 0);
        (new Admin())->register();

        self::assertSame('manage_network_options', apply_filters(self::HOOK, 'manage_options'));
    }

    public function testDefaultIsManageOptions(): void
    {
        (new Admin())->register();

        self::assertSame('manage_options', apply_filters(self::HOOK, 'manage_options'));
    }

    public function testPluginCapabilityFillsInWhenNoPolicySpoke(): void
    {
        add_filter('headline_options_manage_capability', static fn (): string => 'edit_others_posts');
        (new Admin())->register();

        self::assertSame('edit_others_posts', apply_filters(self::HOOK, 'manage_options'));
    }
}
