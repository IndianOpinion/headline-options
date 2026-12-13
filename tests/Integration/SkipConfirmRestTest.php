<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use IndianOpinion\HeadlineOptions\Tests\Stubs\WpState;
use IndianOpinion\HeadlineOptions\Tests\TestCase;
use IndianOpinion\HeadlineOptions\WordPress\Editor;

/**
 * The skip-confirm preference is shown in REST user responses only to the
 * user themselves and to someone who may edit that user (issue 22).
 */
final class SkipConfirmRestTest extends TestCase
{
    private function userResponse(int $userId): \WP_REST_Response
    {
        (new Editor(dirname(__DIR__, 2) . '/headline-options.php'))->register();
        $response = new \WP_REST_Response([
            'id' => $userId,
            'name' => 'someone',
            'meta' => [Editor::USER_META_SKIP_CONFIRM => true, 'other_meta' => 'x'],
        ]);
        $out = apply_filters('rest_prepare_user', $response, new \WP_User($userId), new \WP_REST_Request('GET', '/wp/v2/users/' . $userId));
        self::assertInstanceOf(\WP_REST_Response::class, $out);

        return $out;
    }

    public function testAnonymousCallerDoesNotSeeIt(): void
    {
        $data = $this->userResponse(1)->get_data();
        self::assertArrayNotHasKey(Editor::USER_META_SKIP_CONFIRM, $data['meta']);
        self::assertSame('x', $data['meta']['other_meta']);
    }

    public function testOtherLoggedInUserDoesNotSeeIt(): void
    {
        WpState::loginEditor(7);
        $data = $this->userResponse(1)->get_data();
        self::assertArrayNotHasKey(Editor::USER_META_SKIP_CONFIRM, $data['meta']);
    }

    public function testTheUserSeesTheirOwn(): void
    {
        WpState::loginEditor(1);
        $data = $this->userResponse(1)->get_data();
        self::assertTrue($data['meta'][Editor::USER_META_SKIP_CONFIRM]);
    }

    public function testSomeoneWhoMayEditTheUserSeesIt(): void
    {
        WpState::loginEditor(7);
        WpState::$caps['edit_user'] = true;
        $data = $this->userResponse(1)->get_data();
        self::assertTrue($data['meta'][Editor::USER_META_SKIP_CONFIRM]);
    }
}
