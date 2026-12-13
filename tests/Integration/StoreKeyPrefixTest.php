<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\Tests\Stubs\WpState;
use IndianOpinion\HeadlineOptions\Tests\TestCase;
use IndianOpinion\HeadlineOptions\WordPress\Services;
use IndianOpinion\HeadlineOptions\WordPress\Uninstaller;
use IndianOpinion\LlmJson\Client;
use IndianOpinion\LlmJson\Transport\HttpResponse;

/**
 * The model client's cooldown and failure state is kept under this
 * plugin's own prefix, not the library default shared with other plugins
 * (issue 25).
 */
final class StoreKeyPrefixTest extends TestCase
{
    public function testClientUsesThePluginPrefix(): void
    {
        $seen = null;
        add_filter('headline_options_llm_client', static function (Client $client) use (&$seen): Client {
            $seen = $client->options()->storeKeyPrefix();

            return $client;
        }, 20);
        $this->configure();
        $resolved = Services::instance()->resolveCaller();
        self::assertNotNull($resolved['caller']);
        self::assertSame('headline_options_llm', $seen);
    }

    public function testFailureStateIsWrittenUnderThePluginPrefix(): void
    {
        $this->configure();
        $this->editorPost();
        $this->transport->push(new HttpResponse(503, [], '{"error":"busy"}'), new HttpResponse(503, [], '{"error":"busy"}'), new HttpResponse(503, [], '{"error":"busy"}'));
        $this->dispatch('POST', '/headline-options/v1/posts/10/generate', [
            'title' => 'Repo rate unchanged',
            'content' => WpState::$posts[10]->post_content,
            'excerpt' => '',
        ]);
        $keys = array_keys(WpState::$transients[WpState::$blog] ?? []);
        $client = array_values(array_filter($keys, static fn (string $k): bool => str_contains($k, '.f.') || str_contains($k, '.c.')));
        self::assertNotSame([], $client, 'the failing call should leave failure state');
        foreach ($client as $key) {
            self::assertStringStartsWith('headline_options_llm.', $key);
        }
        foreach ($keys as $key) {
            self::assertStringStartsNotWith('llmjson.', $key);
        }
    }

    public function testUninstallRemovesPrefixedTransientRows(): void
    {
        \wpdb::$queries = [];
        Uninstaller::run();
        $sql = implode("\n", \wpdb::$queries);
        self::assertStringContainsString('wp_options WHERE option_name LIKE \'\_transient\_headline\_options\_llm.%\'', $sql);
        self::assertStringContainsString('wp_options WHERE option_name LIKE \'\_transient\_timeout\_headline\_options\_llm.%\'', $sql);
        self::assertStringNotContainsString('wp_sitemeta', $sql);
    }

    public function testUninstallOnMultisiteRemovesNetworkRows(): void
    {
        WpState::$multisite = true;
        WpState::$sites = [1, 2];
        \wpdb::$queries = [];
        Uninstaller::run();
        $sql = implode("\n", \wpdb::$queries);
        self::assertStringContainsString('DELETE FROM wp_sitemeta WHERE meta_key LIKE \'\_site\_transient\_headline\_options\_llm.%\'', $sql);
        self::assertStringContainsString('DELETE FROM wp_sitemeta WHERE meta_key LIKE \'\_site\_transient\_timeout\_headline\_options\_llm.%\'', $sql);
    }
}
