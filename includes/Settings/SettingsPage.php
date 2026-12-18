<?php
/**
 * Settings screen.
 *
 * @package AIWordPressAssistant
 */

namespace AIWordPressAssistant\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the settings screen.
 *
 * Saved API keys are never printed back into the page: the field stays
 * empty, an empty submission keeps the stored key, and a checkbox removes it.
 */
class SettingsPage {

	private const GROUP = 'ai_wp_assistant_settings';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( private readonly Settings $settings ) {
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
		$output['provider'] = array_key_exists( $provider, $this->settings->get_providers() ) ? $provider : 'openai';

		foreach ( array_keys( $this->settings->get_providers() ) as $id ) {
			$key_field   = $id . '_api_key';
			$model_field = $id . '_model';
			$submitted   = isset( $input[ $key_field ] ) ? trim( sanitize_text_field( (string) $input[ $key_field ] ) ) : '';

			if ( ! empty( $input[ 'clear_' . $key_field ] ) ) {
				$output[ $key_field ] = '';
			} elseif ( '' !== $submitted ) {
				$output[ $key_field ] = $submitted;
			} else {
				$output[ $key_field ] = (string) $current[ $key_field ];
			}

			$model                  = isset( $input[ $model_field ] ) ? sanitize_text_field( (string) $input[ $model_field ] ) : '';
			$model                  = preg_replace( '/[^A-Za-z0-9._:\/-]/', '', $model );
			$output[ $model_field ] = '' !== $model ? $model : Settings::defaults()[ $model_field ];
		}

		$temperature           = isset( $input['temperature'] ) ? trim( (string) $input['temperature'] ) : '';
		$output['temperature'] = ( '' === $temperature || ! is_numeric( $temperature ) )
			? ''
			: (string) max( 0, min( 2, round( (float) $temperature, 2 ) ) );

		return $output;
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'ai-wordpress-admin-assistant' ) );
		}

		$settings = $this->settings->all();
		$name     = Settings::OPTION_NAME;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Assistant Settings', 'ai-wordpress-admin-assistant' ); ?></h1>

			<?php
			// Only screens under Settings show the "Settings saved" notice automatically.
			settings_errors();
			?>

			<p>
				<?php esc_html_e( 'Conversations, and the site data the assistant looks up to answer them, are sent to the provider you choose below. Read its terms and privacy policy before you enable it.', 'ai-wordpress-admin-assistant' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="ai-wp-assistant-provider"><?php esc_html_e( 'AI provider', 'ai-wordpress-admin-assistant' ); ?></label>
						</th>
						<td>
							<select id="ai-wp-assistant-provider" name="<?php echo esc_attr( $name ); ?>[provider]">
								<?php foreach ( $this->settings->get_providers() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['provider'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<?php foreach ( $this->settings->get_providers() as $id => $label ) : ?>
						<?php $this->render_provider_rows( $id, $label, $settings ); ?>
					<?php endforeach; ?>

					<tr>
						<th scope="row">
							<label for="ai-wp-assistant-temperature"><?php esc_html_e( 'Temperature', 'ai-wordpress-admin-assistant' ); ?></label>
						</th>
						<td>
							<input
								id="ai-wp-assistant-temperature"
								type="number"
								min="0"
								max="2"
								step="0.1"
								class="small-text"
								name="<?php echo esc_attr( $name ); ?>[temperature]"
								value="<?php echo esc_attr( $settings['temperature'] ); ?>"
							/>
							<p class="description">
								<?php esc_html_e( 'Optional, 0-2. Leave empty to use the model default. Some models do not accept a custom temperature, and Anthropic ignores it.', 'ai-wordpress-admin-assistant' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the API key and model rows for one provider.
	 *
	 * @param string $id       Provider ID.
	 * @param string $label    Provider label.
	 * @param array  $settings Current settings.
	 *
	 * @return void
	 */
	private function render_provider_rows( string $id, string $label, array $settings ): void {
		$name        = Settings::OPTION_NAME;
		$key_field   = $id . '_api_key';
		$model_field = $id . '_model';
		$has_key     = '' !== (string) $settings[ $key_field ];
		?>
		<tr>
			<th scope="row">
				<label for="ai-wp-assistant-<?php echo esc_attr( $key_field ); ?>">
					<?php
					/* translators: %s: provider name. */
					echo esc_html( sprintf( __( '%s API key', 'ai-wordpress-admin-assistant' ), $label ) );
					?>
				</label>
			</th>
			<td>
				<?php if ( $this->settings->is_api_key_constant( $id ) ) : ?>
					<p>
						<?php
						printf(
							/* translators: %s: PHP constant name. */
							esc_html__( 'Set in wp-config.php with %s.', 'ai-wordpress-admin-assistant' ),
							'<code>' . esc_html( Settings::api_key_constant( $id ) ) . '</code>'
						);
						?>
					</p>
				<?php else : ?>
					<input
						id="ai-wp-assistant-<?php echo esc_attr( $key_field ); ?>"
						type="password"
						class="regular-text"
						name="<?php echo esc_attr( $name . '[' . $key_field . ']' ); ?>"
						value=""
						autocomplete="new-password"
						spellcheck="false"
						placeholder="<?php echo esc_attr( $has_key ? __( 'Saved. Leave empty to keep it.', 'ai-wordpress-admin-assistant' ) : '' ); ?>"
					/>
					<?php if ( $has_key ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name . '[clear_' . $key_field . ']' ); ?>" value="1" />
							<?php esc_html_e( 'Remove saved key', 'ai-wordpress-admin-assistant' ); ?>
						</label>
					<?php endif; ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: PHP constant name. */
							esc_html__( 'You can also define %s in wp-config.php to keep the key out of the database.', 'ai-wordpress-admin-assistant' ),
							'<code>' . esc_html( Settings::api_key_constant( $id ) ) . '</code>'
						);
						?>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="ai-wp-assistant-<?php echo esc_attr( $model_field ); ?>">
					<?php
					/* translators: %s: provider name. */
					echo esc_html( sprintf( __( '%s model', 'ai-wordpress-admin-assistant' ), $label ) );
					?>
				</label>
			</th>
			<td>
				<input
					id="ai-wp-assistant-<?php echo esc_attr( $model_field ); ?>"
					type="text"
					class="regular-text"
					name="<?php echo esc_attr( $name . '[' . $model_field . ']' ); ?>"
					value="<?php echo esc_attr( $settings[ $model_field ] ); ?>"
				/>
				<p class="description">
					<?php
					printf(
						/* translators: %s: default model ID. */
						esc_html__( 'Default: %s', 'ai-wordpress-admin-assistant' ),
						'<code>' . esc_html( Settings::defaults()[ $model_field ] ) . '</code>'
					);
					?>
				</p>
			</td>
		</tr>
		<?php
	}
}
