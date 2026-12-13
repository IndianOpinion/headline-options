<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\WordPress;

use IndianOpinion\HeadlineOptions\Storage\SetStore;

/**
 * Personal data exporter and eraser (Tools, Export / Erase Personal Data).
 *
 * Two things the plugin stores point at a user: the candidate sets in post
 * meta keep the id of the user who asked for them (`user_id`) and of the
 * user who chose one (`chosen_by`), and the user meta
 * `headline_options_skip_confirm` keeps one preference. Export lists both.
 * Erase deletes the preference and sets the two user fields of a set to 0.
 * The rest of a set (headline candidates, scores, hashes, model) is about
 * the post, not the person, and is kept.
 */
final class Privacy
{
    public const ID = 'headline-options';
    public const PAGE_SIZE = 50;

    public function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public static function exporters($exporters)
    {
        if (is_array($exporters)) {
            $exporters[self::ID] = [
                'exporter_friendly_name' => 'Headline options',
                'callback' => [self::class, 'export'],
            ];
        }

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public static function erasers($erasers)
    {
        if (is_array($erasers)) {
            $erasers[self::ID] = [
                'eraser_friendly_name' => 'Headline options',
                'callback' => [self::class, 'erase'],
            ];
        }

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, $page);
        $items = [];
        if ($page === 1) {
            $skip = get_user_meta($userId, Editor::USER_META_SKIP_CONFIRM, true);
            if ($skip !== '' && $skip !== null && $skip !== false) {
                $items[] = [
                    'group_id' => 'headline-options-preferences',
                    'group_label' => 'Headline options preferences',
                    'item_id' => 'headline-options-preferences-' . $userId,
                    'data' => [
                        ['name' => 'Ask before replacing the headline', 'value' => self::truthy($skip) ? 'No' : 'Yes'],
                    ],
                ];
            }
        }
        $postIds = self::postIds($page);
        $store = new SetStore();
        foreach ($postIds as $postId) {
            foreach ($store->all($postId) as $set) {
                $asked = (int) ($set['user_id'] ?? 0) === $userId;
                $chose = (int) ($set['chosen_by'] ?? 0) === $userId;
                if (!$asked && !$chose) {
                    continue;
                }
                $texts = [];
                foreach (is_array($set['candidates'] ?? null) ? $set['candidates'] : [] as $candidate) {
                    if (is_array($candidate) && is_string($candidate['text'] ?? null)) {
                        $texts[] = $candidate['text'];
                    }
                }
                $items[] = [
                    'group_id' => 'headline-options-sets',
                    'group_label' => 'Headline suggestions',
                    'item_id' => 'headline-options-set-' . (string) ($set['id'] ?? $postId),
                    'data' => [
                        ['name' => 'Post ID', 'value' => (string) $postId],
                        ['name' => 'Created at', 'value' => (string) ($set['created_at'] ?? '')],
                        ['name' => 'Requested by you', 'value' => $asked ? 'Yes' : 'No'],
                        ['name' => 'Chosen by you', 'value' => $chose ? 'Yes' : 'No'],
                        ['name' => 'Chosen at', 'value' => $chose ? (string) ($set['chosen_at'] ?? '') : ''],
                        ['name' => 'Candidates', 'value' => implode("\n", $texts)],
                    ],
                ];
            }
        }

        return ['data' => $items, 'done' => count($postIds) < self::PAGE_SIZE];
    }

    /**
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public static function erase(string $email, int $page = 1): array
    {
        $out = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        $userId = self::userId($email);
        if ($userId === 0) {
            return $out;
        }
        $page = max(1, $page);
        if ($page === 1 && get_user_meta($userId, Editor::USER_META_SKIP_CONFIRM, true) !== '') {
            if (delete_user_meta($userId, Editor::USER_META_SKIP_CONFIRM)) {
                $out['items_removed'] = true;
            } else {
                $out['items_retained'] = true;
                $out['messages'][] = 'Headline options could not delete the confirm preference.';
            }
        }
        $postIds = self::postIds($page);
        $store = new SetStore();
        foreach ($postIds as $postId) {
            $sets = $store->all($postId);
            $changed = false;
            foreach ($sets as $i => $set) {
                if ((int) ($set['user_id'] ?? 0) === $userId) {
                    $sets[$i]['user_id'] = 0;
                    $changed = true;
                }
                if ((int) ($set['chosen_by'] ?? 0) === $userId) {
                    $sets[$i]['chosen_by'] = 0;
                    $changed = true;
                }
            }
            if (!$changed) {
                continue;
            }
            if ($store->replace($postId, $sets)) {
                $out['items_removed'] = true;
            } else {
                $out['items_retained'] = true;
                $out['messages'][] = sprintf('Headline options could not update the suggestions stored on post %d.', $postId);
            }
        }
        $out['done'] = count($postIds) < self::PAGE_SIZE;

        return $out;
    }

    private static function userId(string $email): int
    {
        $user = get_user_by('email', $email);

        return $user instanceof \WP_User ? (int) $user->ID : 0;
    }

    private static function truthy(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    /**
     * One page of the ids of posts that hold candidate sets, in id order.
     * Erasing changes values only, never rows, so the pages stay stable.
     *
     * @return list<int>
     */
    private static function postIds(int $page): array
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            return [];
        }
        $sql = $wpdb->prepare(
            'SELECT post_id FROM %i WHERE meta_key = %s ORDER BY post_id ASC LIMIT %d OFFSET %d',
            $wpdb->postmeta,
            SetStore::META_KEY,
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE
        );
        if (!is_string($sql)) {
            return [];
        }
        $ids = $wpdb->get_col($sql);

        return array_values(array_map('intval', is_array($ids) ? $ids : []));
    }
}
