<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\Generation\EndpointGuard;
use IndianOpinion\HeadlineOptions\Tests\TestCase;
use IndianOpinion\HeadlineOptions\WordPress\Admin;
use IndianOpinion\HeadlineOptions\WordPress\Services;

/**
 * The compatible base URL must not reach a private, loopback, link-local or
 * reserved address, or go out over plain http, unless the site opts in
 * with a filter (issue 24).
 */
final class BaseUrlGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        EndpointGuard::useResolver(static fn (string $host): array => match ($host) {
            'api.example.com' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'],
            'rebind.example.com' => ['93.184.216.34', '10.0.0.5'],
            'metadata.example.com' => ['169.254.169.254'],
            default => [],
        });
    }

    protected function tearDown(): void
    {
        EndpointGuard::useResolver(null);
        parent::tearDown();
    }

    private function compatible(string $url): array
    {
        $this->configure(['provider' => 'compatible', 'base_url' => $url]);

        return Services::instance()->resolveCaller();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refused(): array
    {
        return [
            'loopback v4' => ['https://127.0.0.1:8956/headline-options'],
            'loopback other' => ['https://127.0.0.2/v1'],
            'loopback v6' => ['https://[::1]/v1'],
            'private 10' => ['https://10.1.2.3/v1'],
            'private 172' => ['https://172.16.0.1/v1'],
            'private 192' => ['https://192.168.1.5/v1'],
            'link-local metadata' => ['https://169.254.169.254/latest'],
            'cgnat' => ['https://100.64.0.1/v1'],
            'unique local v6' => ['https://[fd00::1]/v1'],
            'link-local v6' => ['https://[fe80::1]/v1'],
            'mapped v4' => ['https://[::ffff:127.0.0.1]/v1'],
            'unspecified' => ['https://0.0.0.0/v1'],
            'plain http to LAN' => ['http://192.168.1.5:8956/ho'],
            'plain http to public' => ['http://api.example.com/v1'],
            'name resolving to metadata' => ['https://metadata.example.com/v1'],
            'name with one private answer' => ['https://rebind.example.com/v1'],
            'name that does not resolve' => ['https://nowhere.example.com/v1'],
        ];
    }

    /**
     * @dataProvider refused
     */
    public function testRefusedByDefault(string $url): void
    {
        $resolved = $this->compatible($url);
        self::assertNull($resolved['caller']);
        self::assertSame('unsafe_url', $resolved['reason']);
    }

    public function testPublicHttpsIsAllowed(): void
    {
        $resolved = $this->compatible('https://api.example.com/v1');
        self::assertNotNull($resolved['caller']);
        self::assertSame('', $resolved['reason']);
    }

    public function testFilterOptsInToALocalProvider(): void
    {
        $seen = null;
        add_filter('headline_options_allow_local_base_url', static function (bool $allow, string $url) use (&$seen): bool {
            $seen = $url;

            return true;
        });
        $resolved = $this->compatible('http://127.0.0.1:11434/v1');
        self::assertNotNull($resolved['caller']);
        self::assertSame('http://127.0.0.1:11434/v1', $seen);
    }

    public function testGenerateMakesNoRequestToARefusedUrl(): void
    {
        $this->configure(['provider' => 'compatible', 'base_url' => 'https://127.0.0.1:8956/headline-options']);
        $this->editorPost();
        $r = $this->dispatch('POST', '/headline-options/v1/posts/10/generate', [
            'title' => 'Repo rate unchanged',
            'content' => \IndianOpinion\HeadlineOptions\Tests\Stubs\WpState::$posts[10]->post_content,
            'excerpt' => '',
        ]);
        self::assertSame(503, $r->status);
        self::assertSame('headline_options_not_configured', $r->data['code']);
        self::assertStringContainsString('compatible base URL is refused', $r->data['message']);
        self::assertSame([], $this->transport->requests());
    }

    public function testAdminScreenSaysWhy(): void
    {
        $this->compatible('https://10.0.0.1/v1');
        $messages = implode(' ', array_column(Admin::noticeMessages(), 1));
        self::assertStringContainsString('compatible base URL is refused', $messages);
    }

    public function testOtherProvidersAreNotChecked(): void
    {
        $this->configure(['provider' => 'openai', 'base_url' => 'https://127.0.0.1/v1']);
        self::assertNotNull(Services::instance()->resolveCaller()['caller']);
    }
}
