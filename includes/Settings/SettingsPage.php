<?php
/**
 * Settings screen.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Settings;

use AIAdminAssistant\WeeklyReport;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the settings screen.
 *
 * Saved API keys are never printed back into the page: the field stays
 * empty, submitting it empty keeps the stored key, and a checkbox removes it.
 */
class SettingsPage {

	private const GROUP = 'ai_admin_assistant_settings';

	/**
	 * Constructor.
	 *
	 * @param Settings               $settings   Settings.
	 * @param OpenRouterConnect|null $openrouter OpenRouter connection flow.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly ?OpenRouterConnect $openrouter = null
	) {
	}

	/**
	 * Register the setting.
	 *
	 * @return void
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Submitted values.
	 *
	 * @return array
	 */
	public function sanitize( mixed $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = $this->settings->all();
		$output  = array();

		$provider           = sanitize_key( $input['provider'] ?? $current['provider'] );
		$output['provider'] = array_key_exists( $provider, $this->settings->get_providers() ) ? $provider : Settings::DEFAULT_PROVIDER;

		foreach ( array_keys( $this->settings->get_providers() ) as $id ) {
			$key_field   = $id . '_api_key';
			$model_field = $id . '_model';
			$typed       = isset( $input[ $key_field . '_new' ] ) ? trim( sanitize_text_field( (string) $input[ $key_field . '_new' ] ) ) : '';

			// The form sends a new key as "{id}_api_key_new" and never the saved one,
			// so "no new key" means "keep". Code that writes the option sends
			// "{id}_api_key" itself, which is stored as given (an empty string clears).
			// This keeps the sanitizer idempotent when WordPress runs it twice.
			if ( ! empty( $input[ 'clear_' . $key_field ] ) ) {
				$output[ $key_field ] = '';
			} elseif ( '' !== $typed ) {
				$output[ $key_field ] = $typed;
			} elseif ( array_key_exists( $key_field, $input ) ) {
				$output[ $key_field ] = trim( sanitize_text_field( (string) $input[ $key_field ] ) );
			} else {
				$output[ $key_field ] = (string) $current[ $key_field ];
			}

			$model                  = self::sanitize_model( (string) ( $input[ $model_field ] ?? '' ) );
			$output[ $model_field ] = '' !== $model ? $model : Settings::defaults()[ $model_field ];
		}//end foreach

		$base_url                 = isset( $input['local_base_url'] ) ? esc_url_raw( trim( (string) $input['local_base_url'] ), array( 'http', 'https' ) ) : (string) $current['local_base_url'];
		$output['local_base_url'] = untrailingslashit( $base_url );

		$temperature           = isset( $input['temperature'] ) ? trim( (string) $input['temperature'] ) : '';
		$output['temperature'] = ( '' === $temperature || ! is_numeric( $temperature ) )
			? ''
			: (string) max( 0, min( 2, round( (float) $temperature, 2 ) ) );

		$days                     = $input['retention_days'] ?? $current['retention_days'];
		$output['retention_days'] = is_numeric( $days ) ? max( 0, min( 3650, (int) $days ) ) : 90;

		$output['report_recipients'] = $current['report_recipients'];
		$output['report_user']       = absint( $input['report_user'] ?? $current['report_user'] );

		if ( array_key_exists( 'report_recipients', $input ) ) {
			$emails = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $input['report_recipients'] ) ), 'is_email' );

			$output['report_recipients'] = implode( ', ', array_slice( array_unique( $emails ), 0, 10 ) );
		}

		// The report runs as the administrator who last saved it, so it never
		// shows more than that person could see.
		if ( '' !== $output['report_recipients'] && current_user_can( 'manage_options' ) ) {
			$output['report_user'] = get_current_user_id();
		}

		// The form sends 0 for an unticked box, so a missing value means "keep".
		$output['daily_brief'] = (bool) ( $input['daily_brief'] ?? $current['daily_brief'] );
		$output['admin_home']  = (bool) ( $input['admin_home'] ?? $current['admin_home'] );

		$roles           = array_map( 'sanitize_key', array_filter( (array) ( $input['roles'] ?? array() ), 'is_string' ) );
		$output['roles'] = array_values( array_intersect( $roles, array_keys( $this->assignable_roles() ) ) );

		return $output;
	}

	/**
	 * Clean a model ID.
	 *
	 * @param string $model Typed model ID.
	 *
	 * @return string
	 */
	public static function sanitize_model( string $model ): string {
		return (string) preg_replace( '/[^A-Za-z0-9._:\/-]/', '', sanitize_text_field( $model ) );
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ai-admin-assistant' ) );
		}

		$settings = $this->settings->all();
		$active   = $this->settings->get_provider();
		?>
		<div class="wrap ai-admin-assistant-settings">
			<h1><?php esc_html_e( 'AI Assistant Settings', 'ai-admin-assistant' ); ?></h1>

			<?php
			// Only screens under Settings show the "Settings saved" notice automatically.
			settings_errors();
			$this->render_connect_result();
			$this->render_report_result();
			?>

			<p>
				<?php esc_html_e( 'Conversations, and the site data the assistant looks up to answer them, are sent to the provider you choose below. Read its terms and privacy policy before you enable it.', 'ai-admin-assistant' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'AI providers', 'ai-admin-assistant' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Connect a provider, then choose which one the assistant uses. OpenRouter connects with one click and gives access to models from many vendors.', 'ai-admin-assistant' ); ?>
				</p>

				<div class="aiaa-providers" role="radiogroup" aria-label="<?php esc_attr_e( 'Active provider', 'ai-admin-assistant' ); ?>">
					<?php foreach ( $this->sorted_providers() as $id => $label ) : ?>
						<?php $this->render_provider_card( $id, $label, $settings, $id === $active ); ?>
					<?php endforeach; ?>
				</div>

				<h2><?php esc_html_e( 'Response options', 'ai-admin-assistant' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="ai-admin-assistant-temperature"><?php esc_html_e( 'Temperature', 'ai-admin-assistant' ); ?></label>
						</th>
						<td>
							<input
								id="ai-admin-assistant-temperature"
								type="number"
								min="0"
								max="2"
								step="0.1"
								class="small-text"
								name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[temperature]"
								value="<?php echo esc_attr( $settings['temperature'] ); ?>"
							/>
							<p class="description">
								<?php esc_html_e( 'Optional, 0-2. Leave empty to use the model default. Some models do not accept a custom temperature, and Anthropic ignores it.', 'ai-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ai-admin-assistant-retention"><?php esc_html_e( 'Keep history for', 'ai-admin-assistant' ); ?></label>
						</th>
						<td>
							<input
								id="ai-admin-assistant-retention"
								type="number"
								min="0"
								max="3650"
								step="1"
								class="small-text"
								name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[retention_days]"
								value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>"
							/>
							<?php esc_html_e( 'days', 'ai-admin-assistant' ); ?>
							<p class="description">
								<?php esc_html_e( 'Saved conversations, the activity log and recorded errors are deleted after this many days. 0 keeps them until you delete them.', 'ai-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Dashboard', 'ai-admin-assistant' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Dashboard', 'ai-admin-assistant' ); ?></legend>
								<?php
								$this->render_checkbox( 'admin_home', __( 'Open the AI dashboard after login', 'ai-admin-assistant' ), $settings );
								$this->render_checkbox( 'daily_brief', __( 'Write a daily brief', 'ai-admin-assistant' ), $settings );
								?>
							</fieldset>
							<p class="description">
								<?php esc_html_e( 'The first applies to administrators; the WordPress Dashboard stays in the menu. The daily brief is a short summary the AI provider writes the first time someone opens the AI dashboard each day, from the figures and problems shown there.', 'ai-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Who can use the assistant', 'ai-admin-assistant' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Roles that can use the assistant', 'ai-admin-assistant' ); ?></legend>
								<?php foreach ( $this->assignable_roles() as $role => $name ) : ?>
									<label>
										<input
											type="checkbox"
											name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[roles][]"
											value="<?php echo esc_attr( $role ); ?>"
											<?php checked( in_array( $role, $settings['roles'], true ) ); ?>
										/>
										<?php echo esc_html( $name ); ?>
									</label><br />
								<?php endforeach; ?>
							</fieldset>
							<p class="description">
								<?php esc_html_e( 'Administrators can always use it. Each tool still checks its own capability, so for example an editor is never told about plugin updates and a shop manager only sees store data their role can see.', 'ai-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ai-admin-assistant-report"><?php esc_html_e( 'Weekly report', 'ai-admin-assistant' ); ?></label>
						</th>
						<td>
							<input
								id="ai-admin-assistant-report"
								type="text"
								class="regular-text"
								name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[report_recipients]"
								value="<?php echo esc_attr( $settings['report_recipients'] ); ?>"
								placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"
								autocomplete="off"
							/>
							<?php if ( '' !== $settings['report_recipients'] ) : ?>
								<a class="button" href="<?php echo esc_url( WeeklyReport::send_now_url() ); ?>"><?php esc_html_e( 'Send now', 'ai-admin-assistant' ); ?></a>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'E-mail addresses, separated by commas, that get a short site report every Monday morning: updates, comments to moderate, Site Health, errors and, with WooCommerce, the week\'s sales. Leave empty to turn it off. The report uses the AI provider and runs with the permissions of the administrator who last saved this setting.', 'ai-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php $this->render_more_tools(); ?>
		</div>
		<?php
	}

	/**
	 * Render an on/off setting.
	 *
	 * @param string $key      Setting key.
	 * @param string $label    Label.
	 * @param array  $settings Current settings.
	 *
	 * @return void
	 */
	private function render_checkbox( string $key, string $label, array $settings ): void {
		$name = Settings::OPTION_NAME . '[' . $key . ']';
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
			<?php echo esc_html( $label ); ?>
		</label><br />
		<?php
	}

	/**
	 * Roles that can be given access: every role except administrator.
	 *
	 * @return array<string, string> Role slug => translated name.
	 */
	private function assignable_roles(): array {
		$roles = array();

		foreach ( wp_roles()->get_names() as $role => $name ) {
			if ( 'administrator' !== $role ) {
				$roles[ $role ] = translate_user_role( $name );
			}
		}

		return $roles;
	}

	/**
	 * Providers in display order: OpenRouter first, as the one-click option.
	 *
	 * @return array<string, string>
	 */
	private function sorted_providers(): array {
		$providers = $this->settings->get_providers();

		if ( isset( $providers['openrouter'] ) ) {
			$providers = array( 'openrouter' => $providers['openrouter'] ) + $providers;
		}

		return $providers;
	}

	/**
	 * Static details shown on each provider card.
	 *
	 * @param string $id Provider ID.
	 *
	 * @return array{icon: string, description: string, key_url: string, terms: string, privacy: string}
	 */
	private function provider_details( string $id ): array {
		$details = array(
			'openrouter' => array(
				'icon'        => 'OR',
				'description' => __( 'One connection to hundreds of models from OpenAI, Anthropic, Google, Meta, Mistral, DeepSeek and more. Billed to your OpenRouter credits.', 'ai-admin-assistant' ),
				'key_url'     => 'https://openrouter.ai/settings/keys',
				'terms'       => 'https://openrouter.ai/terms',
				'privacy'     => 'https://openrouter.ai/privacy',
			),
			'openai'     => array(
				'icon'        => 'AI',
				'description' => __( 'GPT models through the OpenAI Responses API.', 'ai-admin-assistant' ),
				'key_url'     => 'https://platform.openai.com/api-keys',
				'terms'       => 'https://openai.com/policies/terms-of-use/',
				'privacy'     => 'https://openai.com/policies/privacy-policy/',
			),
			'anthropic'  => array(
				'icon'        => 'C',
				'description' => __( 'Claude models through the Anthropic Messages API.', 'ai-admin-assistant' ),
				'key_url'     => 'https://platform.claude.com/settings/keys',
				'terms'       => 'https://www.anthropic.com/legal/commercial-terms',
				'privacy'     => 'https://www.anthropic.com/legal/privacy',
			),
			'local'      => array(
				'icon'        => 'L',
				'description' => __( 'An open model running on your own server with Ollama, LM Studio or another OpenAI-compatible server. No account needed, and site data never leaves your infrastructure. Pick a model that supports tool calling.', 'ai-admin-assistant' ),
				'key_url'     => '',
				'terms'       => '',
				'privacy'     => '',
			),
			'gemini'     => array(
				'icon'        => 'G',
				'description' => __( 'Gemini models through the Gemini Interactions API.', 'ai-admin-assistant' ),
				'key_url'     => 'https://aistudio.google.com/apikey',
				'terms'       => 'https://ai.google.dev/gemini-api/terms',
				'privacy'     => 'https://policies.google.com/privacy',
			),
		);

		return $details[ $id ] ?? array(
			'icon'        => strtoupper( substr( $id, 0, 1 ) ),
			'description' => '',
			'key_url'     => '',
			'terms'       => '',
			'privacy'     => '',
		);
	}

	/**
	 * Render one provider card.
	 *
	 * @param string $id       Provider ID.
	 * @param string $label    Provider label.
	 * @param array  $settings Current settings.
	 * @param bool   $active   Whether this provider is selected.
	 *
	 * @return void
	 */
	private function render_provider_card( string $id, string $label, array $settings, bool $active ): void {
		$details     = $this->provider_details( $id );
		$constant    = $this->settings->is_api_key_constant( $id );
		$connected   = $this->settings->is_provider_ready( $id );
		$is_oauth    = 'openrouter' === $id && null !== $this->openrouter;
		$needs_key   = ! $connected && ! $is_oauth && 'local' !== $id;
		$radio_id    = 'ai-admin-assistant-provider-' . $id;
		$classes     = 'aiaa-provider aiaa-provider--' . $id . ( $active ? ' is-active' : '' ) . ( $connected ? ' is-connected' : '' );
		$status_text = match ( true ) {
			! $connected   => $active ? __( 'Selected, but not connected yet', 'ai-admin-assistant' ) : __( 'Not connected', 'ai-admin-assistant' ),
			'local' === $id => __( 'Server address saved', 'ai-admin-assistant' ),
			$constant      => __( 'Key in wp-config.php', 'ai-admin-assistant' ),
			$is_oauth      => __( 'Connected', 'ai-admin-assistant' ),
			default        => __( 'Key saved', 'ai-admin-assistant' ),
		};
		$status_mod = $connected ? 'on' : ( $active ? 'warn' : 'off' );
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<div class="aiaa-provider__header">
				<span class="aiaa-provider__icon" aria-hidden="true"><?php echo esc_html( $details['icon'] ); ?></span>
				<div class="aiaa-provider__title">
					<h3><?php echo esc_html( $label ); ?></h3>
					<span class="aiaa-status aiaa-status--<?php echo esc_attr( $status_mod ); ?>">
						<?php echo esc_html( $status_text ); ?>
					</span>
				</div>
			</div>

			<?php if ( '' !== $details['description'] ) : ?>
				<p class="aiaa-provider__description"><?php echo esc_html( $details['description'] ); ?></p>
			<?php endif; ?>

			<?php if ( $is_oauth ) : ?>
				<?php $this->render_openrouter_connection( $connected && ! $constant ); ?>
			<?php endif; ?>

			<?php if ( $connected ) : ?>
				<p class="aiaa-test">
					<button type="button" class="button aiaa-test__button" data-provider="<?php echo esc_attr( $id ); ?>">
						<?php esc_html_e( 'Test connection', 'ai-admin-assistant' ); ?>
					</button>
					<span class="aiaa-test__result" role="status"></span>
				</p>
			<?php endif; ?>

			<?php
			// Until there is a key, pasting one is the main thing to do on the card.
			if ( $needs_key ) {
				$this->render_key_field( $id, $label, $settings );
			}
			?>

			<details class="aiaa-provider__config" <?php echo ( $active && ! $connected && 'local' === $id ) ? 'open' : ''; ?>>
				<summary>
					<?php
					if ( 'local' === $id ) {
						esc_html_e( 'Configure server and model', 'ai-admin-assistant' );
					} elseif ( $needs_key ) {
						esc_html_e( 'Choose a model', 'ai-admin-assistant' );
					} else {
						echo esc_html(
							$is_oauth
								? __( 'API key and model', 'ai-admin-assistant' )
								: __( 'Configure API key and model', 'ai-admin-assistant' )
						);
					}
					?>
				</summary>
				<?php if ( 'local' === $id ) : ?>
					<?php $this->render_base_url_field( $settings ); ?>
				<?php endif; ?>
				<?php
				if ( ! $needs_key ) {
					$this->render_key_field( $id, $label, $settings );
				}
				?>
				<?php $this->render_model_field( $id, $label, $settings ); ?>
			</details>

			<div class="aiaa-provider__footer">
				<label class="aiaa-provider__use" for="<?php echo esc_attr( $radio_id ); ?>">
					<input
						type="radio"
						id="<?php echo esc_attr( $radio_id ); ?>"
						name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[provider]"
						value="<?php echo esc_attr( $id ); ?>"
						<?php checked( $active ); ?>
					/>
					<?php esc_html_e( 'Use for the assistant', 'ai-admin-assistant' ); ?>
				</label>
				<span class="aiaa-provider__links">
					<?php if ( '' !== $details['terms'] ) : ?>
						<a href="<?php echo esc_url( $details['terms'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'ai-admin-assistant' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $details['privacy'] ) : ?>
						<a href="<?php echo esc_url( $details['privacy'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy', 'ai-admin-assistant' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Connect / Disconnect controls of the OpenRouter card.
	 *
	 * @param bool $connected Whether a stored (not wp-config.php) key exists.
	 *
	 * @return void
	 */
	private function render_openrouter_connection( bool $connected ): void {
		if ( null === $this->openrouter ) {
			return;
		}

		if ( ! $connected ) {
			?>
			<?php $this->openrouter->render_choices(); ?>
			<p>
				<a class="aiaa-connect" href="<?php echo esc_url( $this->openrouter->connect_url() ); ?>">
					<?php echo OpenRouterConnect::icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
					<?php esc_html_e( 'Connect with OpenRouter and choose a model later', 'ai-admin-assistant' ); ?>
				</a>
			</p>
			<p class="description">
				<?php esc_html_e( 'You sign in at OpenRouter, click Authorize, and come back here connected. No key to copy. Unsaved changes on this page are lost.', 'ai-admin-assistant' ); ?>
			</p>
			<?php
			return;
		}

		$info = $this->openrouter->key_info();
		$this->openrouter->render_choices();
		?>
		<div class="aiaa-connected">
			<?php if ( is_array( $info ) ) : ?>
				<ul class="aiaa-usage">
					<?php if ( ! empty( $info['label'] ) ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: key label. */ __( 'Key: %s', 'ai-admin-assistant' ), $info['label'] ) ); ?></li>
					<?php endif; ?>
					<?php if ( isset( $info['usage'] ) && is_numeric( $info['usage'] ) ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: amount in US dollars. */ __( 'Used: $%s', 'ai-admin-assistant' ), number_format_i18n( (float) $info['usage'], 2 ) ) ); ?></li>
					<?php endif; ?>
					<li>
						<?php
						echo esc_html(
							isset( $info['limit_remaining'] ) && is_numeric( $info['limit_remaining'] )
								/* translators: %s: amount in US dollars. */
								? sprintf( __( 'Limit remaining: $%s', 'ai-admin-assistant' ), number_format_i18n( (float) $info['limit_remaining'], 2 ) )
								: __( 'No spending limit on this key', 'ai-admin-assistant' )
						);
						?>
					</li>
				</ul>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Usage could not be loaded right now.', 'ai-admin-assistant' ); ?></p>
			<?php endif; ?>
			<p>
				<a class="button" href="<?php echo esc_url( $this->openrouter->disconnect_url() ); ?>"><?php esc_html_e( 'Disconnect', 'ai-admin-assistant' ); ?></a>
				<a class="button-link" href="https://openrouter.ai/settings/keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage keys at OpenRouter', 'ai-admin-assistant' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Show the result of a Connect / Disconnect round trip.
	 *
	 * @return void
	 */
	private function render_connect_result(): void {
		// Display only: the value is matched against a fixed list of messages.
		$result   = isset( $_GET[ OpenRouterConnect::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ OpenRouterConnect::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = OpenRouterConnect::result_messages();

		if ( ! isset( $messages[ $result ] ) ) {
			return;
		}

		[ $type, $message ] = $messages[ $result ];
		wp_admin_notice(
			$message,
			array(
				'type'        => $type,
				'dismissible' => true,
			)
		);
	}

	/**
	 * Show the result of "Send now".
	 *
	 * @return void
	 */
	private function render_report_result(): void {
		// Display only: the value is compared with fixed strings.
		$result = isset( $_GET[ WeeklyReport::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ WeeklyReport::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'sent' === $result ) {
			wp_admin_notice(
				__( 'The weekly report was sent.', 'ai-admin-assistant' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( 'failed' === $result ) {
			$key   = 'ai_admin_assistant_report_error_' . get_current_user_id();
			$error = (string) get_transient( $key );
			delete_transient( $key );

			wp_admin_notice(
				/* translators: %s: reason. */
				sprintf( __( 'The weekly report was not sent. %s', 'ai-admin-assistant' ), $error ),
				array(
					'type'        => 'error',
					'dismissible' => true,
				)
			);
		}//end if
	}

	/**
	 * Render the API key field of a provider.
	 *
	 * @param string $id       Provider ID.
	 * @param string $label    Provider label.
	 * @param array  $settings Current settings.
	 *
	 * @return void
	 */
	private function render_key_field( string $id, string $label, array $settings ): void {
		$key_field = $id . '_api_key';
		$field_id  = 'ai-admin-assistant-' . $key_field;
		$has_key   = '' !== (string) $settings[ $key_field ];
		$details   = $this->provider_details( $id );
		?>
		<p class="aiaa-field">
			<label for="<?php echo esc_attr( $field_id ); ?>">
				<?php
				echo esc_html(
					'local' === $id
						? __( 'API key (optional)', 'ai-admin-assistant' )
						/* translators: %s: provider name. */
						: sprintf( __( '%s API key', 'ai-admin-assistant' ), $label )
				);
				?>
			</label>
			<?php if ( $this->settings->is_api_key_constant( $id ) ) : ?>
				<span class="description">
					<?php
					printf(
						/* translators: %s: PHP constant name. */
						esc_html__( 'Set in wp-config.php with %s.', 'ai-admin-assistant' ),
						'<code>' . esc_html( Settings::api_key_constant( $id ) ) . '</code>'
					);
					?>
				</span>
			<?php else : ?>
				<?php if ( '' !== $details['key_url'] ) : ?>
					<span>
						<a href="<?php echo esc_url( $details['key_url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php
							/* translators: %s: website, e.g. platform.openai.com. */
							echo esc_html( sprintf( __( 'Get your key at %s', 'ai-admin-assistant' ), (string) wp_parse_url( $details['key_url'], PHP_URL_HOST ) ) );
							?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'ai-admin-assistant' ); ?></span></a>
					</span>
				<?php endif; ?>
				<input
					id="<?php echo esc_attr( $field_id ); ?>"
					type="password"
					class="regular-text<?php echo 'local' === $id ? '' : ' aiaa-key'; ?>"
					data-provider="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( Settings::OPTION_NAME . '[' . $key_field . '_new]' ); ?>"
					value=""
					autocomplete="new-password"
					spellcheck="false"
					placeholder="<?php echo esc_attr( $has_key ? __( 'Saved. Leave empty to keep it.', 'ai-admin-assistant' ) : '' ); ?>"
				/>
				<span class="aiaa-test__result" role="status"></span>
				<?php if ( $has_key ) : ?>
					<label class="aiaa-inline">
						<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME . '[clear_' . $key_field . ']' ); ?>" value="1" />
						<?php esc_html_e( 'Remove saved key', 'ai-admin-assistant' ); ?>
					</label>
				<?php endif; ?>
				<span class="description">
					<?php
					if ( 'local' !== $id ) {
						esc_html_e( 'A pasted key is tested right away with one short request.', 'ai-admin-assistant' );
						echo ' ';
					}
					?>
					<?php
					printf(
						/* translators: %s: PHP constant name. */
						esc_html__( 'Or define %s in wp-config.php to keep it out of the database.', 'ai-admin-assistant' ),
						'<code>' . esc_html( Settings::api_key_constant( $id ) ) . '</code>'
					);
					?>
				</span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Render the server address field of the local provider.
	 *
	 * @param array $settings Current settings.
	 *
	 * @return void
	 */
	private function render_base_url_field( array $settings ): void {
		?>
		<p class="aiaa-field">
			<label for="ai-admin-assistant-local_base_url"><?php esc_html_e( 'Server address', 'ai-admin-assistant' ); ?></label>
			<input
				id="ai-admin-assistant-local_base_url"
				type="url"
				class="regular-text code"
				name="<?php echo esc_attr( Settings::OPTION_NAME . '[local_base_url]' ); ?>"
				value="<?php echo esc_attr( $settings['local_base_url'] ); ?>"
				placeholder="http://localhost:11434/v1"
				spellcheck="false"
			/>
			<span class="description">
				<?php
				printf(
					/* translators: 1: Ollama address, 2: LM Studio address. */
					esc_html__( 'The OpenAI-compatible address as seen from this web server, for example %1$s for Ollama or %2$s for LM Studio.', 'ai-admin-assistant' ),
					'<code>http://localhost:11434/v1</code>',
					'<code>http://localhost:1234/v1</code>'
				);
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Render the model field of a provider.
	 *
	 * @param string $id       Provider ID.
	 * @param string $label    Provider label.
	 * @param array  $settings Current settings.
	 *
	 * @return void
	 */
	private function render_model_field( string $id, string $label, array $settings ): void {
		$model_field = $id . '_model';
		$field_id    = 'ai-admin-assistant-' . $model_field;
		?>
		<p class="aiaa-field">
			<label for="<?php echo esc_attr( $field_id ); ?>">
				<?php
				echo esc_html(
					'local' === $id
						? __( 'Model', 'ai-admin-assistant' )
						/* translators: %s: provider name. */
						: sprintf( __( '%s model', 'ai-admin-assistant' ), $label )
				);
				?>
			</label>
			<input
				id="<?php echo esc_attr( $field_id ); ?>"
				type="text"
				class="regular-text aiaa-model"
				name="<?php echo esc_attr( Settings::OPTION_NAME . '[' . $model_field . ']' ); ?>"
				value="<?php echo esc_attr( $settings[ $model_field ] ); ?>"
				list="<?php echo esc_attr( $field_id . '-list' ); ?>"
				data-provider="<?php echo esc_attr( $id ); ?>"
				autocomplete="off"
				spellcheck="false"
			/>
			<datalist id="<?php echo esc_attr( $field_id . '-list' ); ?>"></datalist>
			<span class="description">
				<?php
				printf(
					/* translators: %s: default model ID. */
					esc_html__( 'Default: %s', 'ai-admin-assistant' ),
					'<code>' . esc_html( Settings::defaults()[ $model_field ] ) . '</code>'
				);
				if ( 'openrouter' === $id ) {
					echo ' ';
					printf(
						/* translators: %s: link to the OpenRouter model list. */
						esc_html__( 'Pick any model that supports tools from the %s.', 'ai-admin-assistant' ),
						'<a href="https://openrouter.ai/models?supported_parameters=tools" target="_blank" rel="noopener noreferrer">' . esc_html__( 'OpenRouter model list', 'ai-admin-assistant' ) . '</a>'
					);
				}
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * List other AI tools: models reachable through OpenRouter and planned integrations.
	 *
	 * @return void
	 */
	private function render_more_tools(): void {
		$via_openrouter = array(
			array( 'Meta Llama', 'meta-llama/', __( 'Open-weight Llama models.', 'ai-admin-assistant' ) ),
			array( 'Mistral', 'mistralai/', __( 'Mistral and Codestral models from Europe.', 'ai-admin-assistant' ) ),
			array( 'DeepSeek', 'deepseek/', __( 'Low-cost reasoning and chat models.', 'ai-admin-assistant' ) ),
			array( 'xAI Grok', 'x-ai/', __( 'Grok models from xAI.', 'ai-admin-assistant' ) ),
			array( 'Qwen', 'qwen/', __( 'Alibaba Qwen models with strong tool calling.', 'ai-admin-assistant' ) ),
			array( 'Cohere', 'cohere/', __( 'Command models tuned for enterprise and retrieval.', 'ai-admin-assistant' ) ),
		);

		$planned = array(
			array( __( 'WordPress AI Client', 'ai-admin-assistant' ), __( 'Use the AI connection configured in WordPress 7.0+ core, shared by every plugin.', 'ai-admin-assistant' ) ),
			array( __( 'Azure OpenAI and Amazon Bedrock', 'ai-admin-assistant' ), __( 'Enterprise deployments in your own cloud account and region.', 'ai-admin-assistant' ) ),
		);
		?>
		<h2><?php esc_html_e( 'More AI tools', 'ai-admin-assistant' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'These model families work today through OpenRouter: connect it above, then enter a model ID such as the prefix shown.', 'ai-admin-assistant' ); ?>
		</p>
		<ul class="aiaa-tools">
			<?php foreach ( $via_openrouter as [ $name, $prefix, $description ] ) : ?>
				<li class="aiaa-tool">
					<strong><?php echo esc_html( $name ); ?></strong>
					<span class="aiaa-tool__badge"><?php esc_html_e( 'Via OpenRouter', 'ai-admin-assistant' ); ?></span>
					<span><?php echo esc_html( $description ); ?></span>
					<code><?php echo esc_html( $prefix . '…' ); ?></code>
				</li>
			<?php endforeach; ?>
			<?php foreach ( $planned as [ $name, $description ] ) : ?>
				<li class="aiaa-tool aiaa-tool--planned">
					<strong><?php echo esc_html( $name ); ?></strong>
					<span class="aiaa-tool__badge"><?php esc_html_e( 'Planned', 'ai-admin-assistant' ); ?></span>
					<span><?php echo esc_html( $description ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}
}
