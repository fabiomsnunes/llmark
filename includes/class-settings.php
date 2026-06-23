<?php
/**
 * Admin Settings screen and per-post exclude meta box.
 *
 * Renders the single options form through the core Settings API (so the
 * built-in accessibility and nonce handling come for free) and registers a
 * lightweight "Exclude from Markdown" meta box on every enabled post type. The
 * {@see Settings::sanitize()} method is the testable core: it folds validated
 * input over {@see Options::defaults()} and never trusts a partial payload.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page, settings sanitisation, and the per-post exclude meta box.
 */
final class Settings {

	private const PAGE_SLUG      = 'tokenwise';
	private const SETTINGS_GROUP = 'tokenwise';
	private const META_BOX_ID    = 'tokenwise_exclude';
	private const META_BOX_NONCE = 'tokenwise_exclude_nonce';
	private const MAX_SELECTORS  = 50;

	/**
	 * The boolean toggle settings, in display order.
	 *
	 * @var array<int,string>
	 */
	private const TOGGLES = array(
		'respect_noindex',
		'accept_negotiation',
		'llms_txt',
		'frontmatter',
		'token_headers',
		'archives',
		'woocommerce',
	);

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Construct the settings screen with a shared options reader.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register admin menu, Settings API and meta box hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_exclude_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'add_action_links' ) );
	}

	/**
	 * Prepend a "Settings" link to the plugin's row on the Plugins screen.
	 *
	 * @param mixed $links Existing action links.
	 * @return array<int|string,string>
	 */
	public function add_action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'tokenwise' )
		);
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Add the "Tokenwise" screen under the Settings menu.
	 */
	public function add_settings_page(): void {
		add_options_page(
			esc_html__( 'Tokenwise Markdown', 'tokenwise' ),
			esc_html__( 'Tokenwise', 'tokenwise' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the setting, its section and one field per option.
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			Options::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);

		add_settings_section(
			'tokenwise_main',
			esc_html__( 'Markdown output', 'tokenwise' ),
			array( $this, 'render_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'enabled_post_types',
			esc_html__( 'Post types', 'tokenwise' ),
			array( $this, 'render_post_types_field' ),
			self::PAGE_SLUG,
			'tokenwise_main'
		);

		add_settings_field(
			'ignore_selectors',
			esc_html__( 'Ignore selectors', 'tokenwise' ),
			array( $this, 'render_ignore_selectors_field' ),
			self::PAGE_SLUG,
			'tokenwise_main'
		);

		add_settings_field(
			'toggles',
			esc_html__( 'Behaviour', 'tokenwise' ),
			array( $this, 'render_toggles_field' ),
			self::PAGE_SLUG,
			'tokenwise_main'
		);
	}

	/**
	 * Render the settings form.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::SETTINGS_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Short description shown above the fields.
	 */
	public function render_section_intro(): void {
		echo '<p>' . esc_html__( 'Control which content is served as Markdown to AI agents, and how.', 'tokenwise' ) . '</p>';
	}

	/**
	 * Render the enabled-post-types checkboxes.
	 */
	public function render_post_types_field(): void {
		$enabled = $this->options->enabled_post_types();
		$types   = $this->public_post_types();
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Post types served as Markdown', 'tokenwise' ); ?></legend>
			<?php foreach ( $types as $slug => $object ) : ?>
				<?php $field_id = 'tokenwise_pt_' . $slug; ?>
				<label for="<?php echo esc_attr( $field_id ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $field_id ); ?>"
						name="<?php echo esc_attr( Options::OPTION_KEY ); ?>[enabled_post_types][]"
						value="<?php echo esc_attr( $slug ); ?>"
						<?php checked( in_array( $slug, $enabled, true ) ); ?>
					/>
					<?php echo esc_html( $object->labels->name ); ?>
				</label><br />
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Render the ignore-selectors textarea (one selector per line).
	 */
	public function render_ignore_selectors_field(): void {
		$selectors = $this->options->ignore_selectors();
		?>
		<label for="tokenwise_ignore_selectors" class="screen-reader-text">
			<?php esc_html_e( 'Selectors stripped before conversion', 'tokenwise' ); ?>
		</label>
		<textarea
			id="tokenwise_ignore_selectors"
			name="<?php echo esc_attr( Options::OPTION_KEY ); ?>[ignore_selectors]"
			rows="6"
			cols="40"
			class="large-text code"
		><?php echo esc_textarea( implode( "\n", $selectors ) ); ?></textarea>
		<p class="description"><?php esc_html_e( 'One element selector per line. Matched elements are removed before conversion.', 'tokenwise' ); ?></p>
		<?php
	}

	/**
	 * Render the boolean behaviour toggles as a checkbox group.
	 */
	public function render_toggles_field(): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Markdown behaviour toggles', 'tokenwise' ); ?></legend>
			<?php
			foreach ( self::TOGGLES as $key ) :
				$field_id    = 'tokenwise_toggle_' . $key;
				$checked     = (bool) $this->options->get( $key, false );
				$disabled    = 'woocommerce' === $key && ! $this->is_woocommerce_active();
				$description = $disabled
					? __( 'WooCommerce is not active. Activate it to render products from the WooCommerce data layer.', 'tokenwise' )
					: $this->toggle_description( $key );
				?>
				<label for="<?php echo esc_attr( $field_id ); ?>">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $field_id ); ?>"
						name="<?php echo esc_attr( Options::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]"
						value="1"
						<?php checked( $checked ); ?>
						<?php disabled( $disabled ); ?>
					/>
					<?php echo esc_html( $this->toggle_label( $key ) ); ?>
				</label>
				<?php if ( $disabled && $checked ) : ?>
					<input type="hidden" name="<?php echo esc_attr( Options::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" />
				<?php endif; ?>
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<?php $this->render_toggle_help( $key, $checked ); ?>
				<br />
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Sanitise the submitted settings against the schema.
	 *
	 * Starts from {@see Options::defaults()} so missing keys keep their default,
	 * casts every toggle to a strict boolean, filters post types to existing
	 * public ones, and normalises the selector textarea. Never emits notices on
	 * partial or non-array input.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$clean = Options::defaults();

		if ( ! is_array( $input ) ) {
			return $clean;
		}

		foreach ( self::TOGGLES as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] );
		}

		$clean['enabled_post_types'] = $this->sanitize_post_types( $input['enabled_post_types'] ?? array() );
		$clean['ignore_selectors']   = $this->sanitize_selectors( $input['ignore_selectors'] ?? array() );

		return $clean;
	}

	/**
	 * Register the exclude meta box on every enabled post type.
	 */
	public function add_exclude_meta_box(): void {
		foreach ( $this->options->enabled_post_types() as $post_type ) {
			add_meta_box(
				self::META_BOX_ID,
				esc_html__( 'Markdown', 'tokenwise' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side'
			);
		}
	}

	/**
	 * Render the exclude checkbox inside the meta box.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::META_BOX_ID, self::META_BOX_NONCE );
		$excluded = '' !== (string) get_post_meta( $post->ID, Eligibility::EXCLUDE_META_KEY, true );
		?>
		<label for="tokenwise_exclude">
			<input
				type="checkbox"
				id="tokenwise_exclude"
				name="tokenwise_exclude"
				value="1"
				<?php checked( $excluded ); ?>
			/>
			<?php esc_html_e( 'Exclude from Markdown', 'tokenwise' ); ?>
		</label>
		<?php
	}

	/**
	 * Persist the exclude meta box value.
	 *
	 * Guards run first (nonce, capability, autosave); only then is the meta
	 * written or deleted, which keeps the decision trivially unit-testable.
	 *
	 * @param int $post_id Post being saved.
	 */
	public function save_meta_box( $post_id ): void {
		$post_id = (int) $post_id;

		if ( ! isset( $_POST[ self::META_BOX_NONCE ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::META_BOX_NONCE ] ) );
		if ( ! wp_verify_nonce( $nonce, self::META_BOX_ID ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['tokenwise_exclude'] ) ) {
			update_post_meta( $post_id, Eligibility::EXCLUDE_META_KEY, '1' );
		} else {
			delete_post_meta( $post_id, Eligibility::EXCLUDE_META_KEY );
		}
	}

	/**
	 * The public post types eligible to be enabled (attachments excluded).
	 *
	 * @return array<string,\WP_Post_Type>
	 */
	private function public_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Filter submitted post types to existing public ones.
	 *
	 * @param mixed $value Raw submitted post types.
	 * @return string[]
	 */
	private function sanitize_post_types( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$allowed   = array_keys( $this->public_post_types() );
		$requested = array_unique( array_map( 'sanitize_key', $value ) );

		return array_values( array_intersect( $requested, $allowed ) );
	}

	/**
	 * Normalise the selector textarea: split on newlines, trim, drop empties,
	 * de-duplicate and bound the size.
	 *
	 * @param mixed $value Raw textarea value (string) or array.
	 * @return string[]
	 */
	private function sanitize_selectors( $value ): array {
		if ( is_array( $value ) ) {
			$lines = $value;
		} else {
			$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
			if ( false === $lines ) {
				$lines = array();
			}
		}

		$selectors = array();
		foreach ( $lines as $line ) {
			$selector = sanitize_text_field( (string) $line );
			if ( '' !== $selector ) {
				$selectors[] = $selector;
			}
		}

		$selectors = array_values( array_unique( $selectors ) );

		return array_slice( $selectors, 0, self::MAX_SELECTORS );
	}

	/**
	 * Human label for a behaviour toggle.
	 *
	 * @param string $key Toggle key.
	 */
	private function toggle_label( string $key ): string {
		$labels = array(
			'respect_noindex'    => __( 'Respect noindex (withhold Markdown for noindexed content)', 'tokenwise' ),
			'accept_negotiation' => __( 'Serve Markdown via Accept-header negotiation', 'tokenwise' ),
			'llms_txt'           => __( 'Publish /llms.txt', 'tokenwise' ),
			'frontmatter'        => __( 'Prepend YAML frontmatter', 'tokenwise' ),
			'token_headers'      => __( 'Send token-count headers', 'tokenwise' ),
			'archives'           => __( 'Serve archives as Markdown link lists', 'tokenwise' ),
			'woocommerce'        => __( 'Use the WooCommerce product renderer', 'tokenwise' ),
		);

		return $labels[ $key ] ?? $key;
	}

	/**
	 * Optional help text shown beneath a behaviour toggle. Empty when none.
	 *
	 * @param string $key Toggle key.
	 */
	private function toggle_description( string $key ): string {
		$descriptions = array(
			'respect_noindex' => __( 'Withholds Markdown from content marked noindex in Yoast SEO, Rank Math, SEOPress or All in One SEO, and when the site-wide "Discourage search engines" reading setting is on.', 'tokenwise' ),
		);

		return $descriptions[ $key ] ?? '';
	}

	/**
	 * Extended, HTML help block shown beneath specific toggles (currently only
	 * llms.txt, which needs a live link plus an explainer and a caveat notice).
	 *
	 * @param string $key     Toggle key.
	 * @param bool   $enabled Whether the toggle is currently saved as on.
	 */
	private function render_toggle_help( string $key, bool $enabled ): void {
		if ( 'llms_txt' !== $key ) {
			return;
		}
		?>
		<p class="description">
			<?php esc_html_e( 'Serves a virtual /llms.txt index of your Markdown content for AI assistants.', 'tokenwise' ); ?>
			<?php if ( $enabled ) : ?>
				<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View your llms.txt', 'tokenwise' ); ?></a>
			<?php endif; ?>
		</p>
		<details class="tokenwise-help">
			<summary><?php esc_html_e( 'What is llms.txt?', 'tokenwise' ); ?></summary>
			<p class="description"><?php esc_html_e( 'A Markdown file at the root of your site that helps AI assistants (ChatGPT, Claude, Gemini…) discover your key content.', 'tokenwise' ); ?></p>
			<p class="description"><?php esc_html_e( 'It is generated on the fly, so there is no file to maintain. If you upload a real llms.txt to your site root, your web server serves that instead. Tokenwise takes precedence over other plugins that output a virtual llms.txt.', 'tokenwise' ); ?></p>
			<p class="description"><em><?php esc_html_e( 'Not yet officially supported by the major AI platforms — publishing it now is a low-cost way to future-proof your site.', 'tokenwise' ); ?></em></p>
		</details>
		<?php
	}

	/**
	 * Whether WooCommerce is active, to gate its renderer toggle.
	 */
	private function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
