<?php

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core privacy hooks.

namespace AIAdminAssistant\Tests\Integration;

use AIAdminAssistant\Data\ConversationStore;
use AIAdminAssistant\Data\Schema;
use AIAdminAssistant\Privacy;
use AIAdminAssistant\Settings\Settings;

/**
 * Saved conversations: chat saves them, users only reach their own, GDPR.
 */
final class ConversationTest extends IntegrationTestCase {

	private ConversationStore $store;

	protected function setUp(): void {
		parent::setUp();

		( new Schema() )->install();
		$this->store = new ConversationStore();

		update_option(
			Settings::OPTION_NAME,
			array(
				'provider'       => 'openai',
				'openai_api_key' => 'sk-test-integration',
				'openai_model'   => 'gpt-test',
			)
		);

		// Every OpenAI request gets the same plain answer.
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) {
				if ( 'https://api.openai.com/v1/responses' !== $url ) {
					return $pre;
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'model'  => 'gpt-test',
							'output' => array(
								array(
									'type'    => 'message',
									'content' => array(
										array(
											'type' => 'output_text',
											'text' => 'Five posts.',
										),
									),
								),
							),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			0,
			3
		);
	}

	private function rest( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/ai-assistant/v1' . $route );

		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}

	public function test_chat_saves_and_continues_a_conversation(): void {
		$this->act_as( 'administrator' );

		$first = $this->rest( 'POST', '/chat', array( 'message' => 'How many posts do I have?' ) )->get_data();
		$id    = $first['conversation_id'];
		$this->assertGreaterThan( 0, $id );

		$second = $this->rest(
			'POST',
			'/chat',
			array(
				'message'         => 'And pages?',
				'conversation_id' => $id,
			)
		)->get_data();
		$this->assertSame( $id, $second['conversation_id'] );

		$list = $this->rest( 'GET', '/conversations' )->get_data();
		$this->assertSame( 'How many posts do I have?', $list[0]['title'] );

		$conversation = $this->rest( 'GET', '/conversations/' . $id )->get_data();
		$this->assertSame( array( 'user', 'assistant', 'user', 'assistant' ), array_column( $conversation['messages'], 'role' ) );
		$this->assertSame( 'Five posts.', $conversation['messages'][1]['content'] );
	}

	public function test_users_cannot_reach_each_others_conversations(): void {
		$owner = $this->make_user( 'administrator' );
		$id    = $this->store->append(
			0,
			$owner,
			array(
				array(
					'role'    => 'user',
					'content' => 'Secret question',
				),
			)
		);

		$this->act_as( 'administrator' );

		$this->assertSame( array(), $this->rest( 'GET', '/conversations' )->get_data() );
		$this->assertSame( 404, $this->rest( 'GET', '/conversations/' . $id )->get_status() );
		$this->assertSame( 404, $this->rest( 'DELETE', '/conversations/' . $id )->get_status() );

		// Chatting with someone else's ID starts a new conversation instead of writing to theirs.
		$new = $this->rest(
			'POST',
			'/chat',
			array(
				'message'         => 'Hi',
				'conversation_id' => $id,
			)
		)->get_data()['conversation_id'];

		$this->assertNotSame( $id, $new );
		$this->assertCount( 1, $this->store->get( $id, $owner )['messages'] );
	}

	public function test_delete_and_permissions(): void {
		$user_id = $this->act_as( 'administrator' );
		$id      = $this->store->append(
			0,
			$user_id,
			array(
				array(
					'role'    => 'user',
					'content' => 'Q',
				),
			)
		);

		$this->assertSame( 200, $this->rest( 'DELETE', '/conversations/' . $id )->get_status() );
		$this->assertNull( $this->store->get( $id, $user_id ) );

		$this->act_as( 'subscriber' );
		$this->assertSame( 403, $this->rest( 'GET', '/conversations' )->get_status() );
	}

	public function test_saving_can_be_turned_off(): void {
		$this->act_as( 'administrator' );
		add_filter( 'ai_admin_assistant_save_conversations', '__return_false' );

		$data = $this->rest( 'POST', '/chat', array( 'message' => 'Hi' ) )->get_data();

		remove_filter( 'ai_admin_assistant_save_conversations', '__return_false' );
		$this->assertSame( 0, $data['conversation_id'] );
		$this->assertSame( array(), $this->store->list_for_user( get_current_user_id() ) );
	}

	public function test_title_is_trimmed(): void {
		$title = ConversationStore::title_from(
			array(
				array(
					'role'    => 'user',
					'content' => str_repeat( 'word ', 40 ),
				),
			)
		);

		$this->assertSame( 80, mb_strlen( $title ) );
		$this->assertStringEndsWith( '…', $title );
	}

	public function test_personal_data_export_erase_and_user_deletion(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$privacy = new Privacy();
		$user_id = $this->make_user( 'editor' );
		$email   = get_userdata( $user_id )->user_email;

		$this->store->append(
			0,
			$user_id,
			array(
				array(
					'role'    => 'user',
					'content' => 'Best selling spice?',
				),
				array(
					'role'    => 'assistant',
					'content' => 'Garam masala.',
				),
			)
		);

		$this->assertArrayHasKey( 'ai-admin-assistant-conversations', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$export = $privacy->export_conversations( $email );
		$this->assertTrue( $export['done'] );
		$this->assertStringContainsString( 'Garam masala.', wp_json_encode( $export['data'] ) );

		$this->assertSame( 1, $privacy->erase_conversations( $email )['items_removed'] );

		$this->store->append(
			0,
			$user_id,
			array(
				array(
					'role'    => 'user',
					'content' => 'Q',
				),
			)
		);
		wp_delete_user( $user_id );
		$this->assertSame( array(), $this->store->list_for_user( $user_id ) );
	}

	public function test_cleanup_removes_old_conversations(): void {
		global $wpdb;
		$user_id = $this->make_user( 'administrator' );
		$old     = $this->store->append(
			0,
			$user_id,
			array(
				array(
					'role'    => 'user',
					'content' => 'Old',
				),
			)
		);
		$this->store->append(
			0,
			$user_id,
			array(
				array(
					'role'    => 'user',
					'content' => 'New',
				),
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test setup on the plugin's own table.
		$wpdb->update( Schema::conversations_table(), array( 'updated_at' => '2000-01-01 00:00:00' ), array( 'id' => $old ) );
		( new Schema() )->cleanup();

		$this->assertSame( array( 'New' ), array_column( $this->store->list_for_user( $user_id ), 'title' ) );
	}
}
