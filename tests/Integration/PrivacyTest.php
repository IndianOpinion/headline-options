<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\Storage\SetStore;
use IndianOpinion\HeadlineOptions\Tests\Stubs\WpState;
use IndianOpinion\HeadlineOptions\Tests\TestCase;
use IndianOpinion\HeadlineOptions\WordPress\Editor;
use IndianOpinion\HeadlineOptions\WordPress\Privacy;

/**
 * Personal data export and erasure cover the candidate sets and the
 * skip-confirm preference (issue 23).
 */
final class PrivacyTest extends TestCase
{
    private function seed(): void
    {
        update_post_meta(10, SetStore::META_KEY, [
            [
                'id' => 'set-a', 'user_id' => 5, 'created_at' => '2026-12-01T10:00:00Z',
                'candidates' => [['text' => 'Canary headline one'], ['text' => 'Canary headline two']],
                'chosen_index' => null, 'chosen_by' => null, 'chosen_at' => null,
            ],
            [
                'id' => 'set-b', 'user_id' => 8, 'created_at' => '2026-12-01T09:00:00Z',
                'candidates' => [['text' => 'Someone else']],
                'chosen_index' => 0, 'chosen_by' => 5, 'chosen_at' => '2026-12-01T09:05:00Z',
            ],
        ]);
        update_post_meta(11, SetStore::META_KEY, [
            ['id' => 'set-c', 'user_id' => 8, 'created_at' => '2026-12-02T10:00:00Z', 'candidates' => [['text' => 'Not theirs']], 'chosen_by' => null],
        ]);
        update_post_meta(12, 'other_meta', 'x');
        WpState::$userMeta[5][Editor::USER_META_SKIP_CONFIRM] = '1';
        WpState::$userMeta[8][Editor::USER_META_SKIP_CONFIRM] = '1';
    }

    /**
     * @return array<string, mixed>
     */
    private function callbacks(string $filter): array
    {
        (new Privacy())->register();
        $list = apply_filters($filter, []);
        self::assertIsArray($list);
        self::assertArrayHasKey('headline-options', $list);

        return $list['headline-options'];
    }

    public function testExporterListsSetsAndPreference(): void
    {
        $this->seed();
        $exporter = $this->callbacks('wp_privacy_personal_data_exporters');
        self::assertSame('Headline options', $exporter['exporter_friendly_name']);
        $result = ($exporter['callback'])('user5@example.test', 1);
        self::assertTrue($result['done']);
        $ids = array_column($result['data'], 'item_id');
        self::assertSame(['headline-options-preferences-5', 'headline-options-set-set-a', 'headline-options-set-set-b'], $ids);
        $flat = json_encode($result['data']);
        self::assertStringContainsString('Canary headline one', (string) $flat);
        self::assertStringNotContainsString('Not theirs', (string) $flat);
    }

    public function testExporterForUnknownEmailIsEmpty(): void
    {
        $this->seed();
        self::assertSame(['data' => [], 'done' => true], Privacy::export('nobody@elsewhere.test', 1));
    }

    public function testEraserAnonymisesSetsAndDeletesPreference(): void
    {
        $this->seed();
        $eraser = $this->callbacks('wp_privacy_personal_data_erasers');
        $result = ($eraser['callback'])('user5@example.test', 1);
        self::assertTrue($result['items_removed']);
        self::assertFalse($result['items_retained']);
        self::assertTrue($result['done']);

        $sets = (new SetStore())->all(10);
        self::assertSame(0, $sets[0]['user_id']);
        self::assertSame('Canary headline one', $sets[0]['candidates'][0]['text']);
        self::assertSame(8, $sets[1]['user_id']);
        self::assertSame(0, $sets[1]['chosen_by']);
        self::assertSame(8, (new SetStore())->all(11)[0]['user_id']);
        self::assertArrayNotHasKey(Editor::USER_META_SKIP_CONFIRM, WpState::$userMeta[5]);
        self::assertSame('1', WpState::$userMeta[8][Editor::USER_META_SKIP_CONFIRM]);

        $again = Privacy::export('user5@example.test', 1);
        self::assertSame([], $again['data']);
    }

    public function testPagesThroughManyPosts(): void
    {
        for ($id = 1; $id <= Privacy::PAGE_SIZE + 3; $id++) {
            update_post_meta($id, SetStore::META_KEY, [['id' => 'set-' . $id, 'user_id' => 5, 'candidates' => []]]);
        }
        $first = Privacy::export('user5@example.test', 1);
        self::assertFalse($first['done']);
        self::assertCount(Privacy::PAGE_SIZE, $first['data']);
        $second = Privacy::export('user5@example.test', 2);
        self::assertTrue($second['done']);
        self::assertCount(3, $second['data']);

        self::assertFalse(Privacy::erase('user5@example.test', 1)['done']);
        self::assertTrue(Privacy::erase('user5@example.test', 2)['done']);
        self::assertSame(0, (new SetStore())->all(Privacy::PAGE_SIZE + 3)[0]['user_id']);
    }
}
