<?php
/**
 * Main plugin coordinator.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps and wires the plugin's components together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Shared services, lazily created.
	 *
	 * @var array<string,object>
	 */
	private array $services = array();

	/**
	 * Retrieve the shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use {@see Plugin::instance()}.
	 */
	private function __construct() {}

	/**
	 * Shared options reader.
	 */
	public function options(): Options {
		return $this->services['options'] ??= new Options();
	}

	/**
	 * Shared eligibility gate.
	 */
	public function eligibility(): Eligibility {
		return $this->services['eligibility'] ??= new Eligibility( $this->options(), new Seo_Noindex() );
	}

	/**
	 * Shared Accept-header negotiator.
	 */
	public function negotiator(): Negotiator {
		return $this->services['negotiator'] ??= new Negotiator();
	}

	/**
	 * Shared HTML→Markdown converter.
	 */
	public function converter(): Converter {
		return $this->services['converter'] ??= new Converter( $this->options() );
	}

	/**
	 * Shared content extractor.
	 */
	public function content_extractor(): Content_Extractor {
		return $this->services['content_extractor'] ??= new Content_Extractor( $this->options() );
	}

	/**
	 * Shared YAML frontmatter emitter.
	 */
	public function frontmatter(): Frontmatter {
		return $this->services['frontmatter'] ??= new Frontmatter();
	}

	/**
	 * Shared response-header builder.
	 */
	public function headers(): Headers {
		return $this->services['headers'] ??= new Headers( $this->options() );
	}

	/**
	 * Shared singular renderer.
	 */
	public function renderer(): Renderer {
		return $this->services['renderer'] ??= new Renderer( $this->options(), $this->converter(), $this->frontmatter(), $this->content_extractor() );
	}

	/**
	 * Shared Markdown cache.
	 */
	public function cache(): Cache {
		return $this->services['cache'] ??= new Cache( $this->options() );
	}

	/**
	 * Shared archive renderer.
	 */
	public function archive_renderer(): Archive_Renderer {
		return $this->services['archive_renderer'] ??= new Archive_Renderer( $this->eligibility(), $this->options(), $this->woocommerce() );
	}

	/**
	 * Shared discovery hints.
	 */
	public function discovery(): Discovery {
		return $this->services['discovery'] ??= new Discovery( $this->eligibility(), $this->archive_renderer() );
	}

	/**
	 * Shared llms.txt handler.
	 */
	public function llms_txt(): Llms_Txt {
		return $this->services['llms_txt'] ??= new Llms_Txt( $this->options(), $this->eligibility() );
	}

	/**
	 * Shared WooCommerce product renderer.
	 */
	public function woocommerce(): WooCommerce {
		return $this->services['woocommerce'] ??= new WooCommerce( $this->options(), $this->converter(), $this->frontmatter(), $this->content_extractor() );
	}

	/**
	 * Shared front-end router.
	 */
	public function router(): Router {
		return $this->services['router'] ??= new Router(
			$this->options(),
			$this->eligibility(),
			$this->negotiator(),
			$this->renderer(),
			$this->headers(),
			$this->cache(),
			$this->archive_renderer(),
			$this->woocommerce(),
			$this->content_extractor()
		);
	}

	/**
	 * Shared admin settings screen.
	 */
	public function settings(): Settings {
		return $this->services['settings'] ??= new Settings( $this->options() );
	}

	/**
	 * Register hooks and wire components. Runs once on `plugins_loaded`.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Translations load automatically for WordPress.org-hosted plugins
		// (WP 4.6+), so no manual load_plugin_textdomain() call is needed.
		$this->router()->register();
		$this->cache()->register();
		$this->discovery()->register();
		$this->llms_txt()->register();

		if ( is_admin() ) {
			$this->settings()->register();
		}

		/**
		 * Fires after LLMark has booted its components.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'llmark_booted', $this );
	}

	/**
	 * Activation callback: register routes, then flush so they take effect.
	 */
	public static function activate(): void {
		self::instance()->router()->add_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation callback: drop our rewrite rules.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
