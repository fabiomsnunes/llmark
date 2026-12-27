<?php
/**
 * Request routing for the three Markdown surfaces.
 *
 *  1. `/path.md`           — rewrite suffix (primary; collision-proof with CDNs).
 *  2. `?output_format=md`  — query parameter (WordPress.org parity).
 *  3. `Accept: text/markdown` — RFC 7231 content negotiation.
 *
 * All three converge on the same eligibility gate and renderer. The `.md`
 * surface is strict (ineligible → 404); the other two fall back to normal HTML
 * when a post is ineligible, since the visitor asked for the page anyway.
 *
 * A `.md` request is rewritten into the post's own query, so WordPress, the
 * theme and any page builder render the page exactly as for a visitor. On a
 * cache miss that page is captured at `template_include` and converted:
 * builders that keep their content outside `post_content` only exist there.
 *
 * Markdown is served last on `template_redirect`, so a plugin that restricts
 * access there answers first. Only the 404 of an ineligible `.md` URL is
 * decided early, before anything redirects it to the HTML page.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end router.
 */
final class Router {

	private const QUERY_VAR_MD     = 'llmark_md';
	private const QUERY_VAR_FORMAT = 'output_format';

	/**
	 * Options reader.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Eligibility gate.
	 *
	 * @var Eligibility
	 */
	private Eligibility $eligibility;

	/**
	 * Accept negotiator.
	 *
	 * @var Negotiator
	 */
	private Negotiator $negotiator;

	/**
	 * Singular renderer.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Response headers.
	 *
	 * @var Headers
	 */
	private Headers $headers;

	/**
	 * Markdown cache.
	 *
	 * @var Cache
	 */
	private Cache $cache;

	/**
	 * Archive renderer.
	 *
	 * @var Archive_Renderer
	 */
	private Archive_Renderer $archive_renderer;

	/**
	 * WooCommerce product renderer.
	 *
	 * @var WooCommerce
	 */
	private WooCommerce $woocommerce;

	/**
	 * Content extractor (reads the robots meta of captured pages).
	 *
	 * @var Content_Extractor
	 */
	private Content_Extractor $extractor;

	/**
	 * Whether this request came in through the `.md` suffix.
	 *
	 * @var bool
	 */
	private bool $is_md_route = false;

	/**
	 * Post whose rendered page is captured at `template_include`, with whether
	 * ineligibility found there should 404.
	 *
	 * @var array{post:WP_Post,strict:bool}|null
	 */
	private ?array $pending_capture = null;

	/**
	 * Construct the router with its collaborators.
	 *
	 * @param Options           $options          Plugin options.
	 * @param Eligibility       $eligibility      Eligibility gate.
	 * @param Negotiator        $negotiator       Accept negotiator.
	 * @param Renderer          $renderer         Renderer.
	 * @param Headers           $headers          Response headers.
	 * @param Cache             $cache            Markdown cache.
	 * @param Archive_Renderer  $archive_renderer Archive renderer.
	 * @param WooCommerce       $woocommerce      WooCommerce product renderer.
	 * @param Content_Extractor $extractor       Content extractor.
	 */
	public function __construct(
		Options $options,
		Eligibility $eligibility,
		Negotiator $negotiator,
		Renderer $renderer,
		Headers $headers,
		Cache $cache,
		Archive_Renderer $archive_renderer,
		WooCommerce $woocommerce,
		Content_Extractor $extractor
	) {
		$this->options          = $options;
		$this->eligibility      = $eligibility;
		$this->negotiator       = $negotiator;
		$this->renderer         = $renderer;
		$this->headers          = $headers;
		$this->cache            = $cache;
		$this->archive_renderer = $archive_renderer;
		$this->woocommerce      = $woocommerce;
		$this->extractor        = $extractor;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_filter( 'request', array( $this, 'resolve_md_route' ) );
		add_filter( 'redirect_canonical', array( $this, 'keep_md_url' ) );
		add_action( 'template_redirect', array( $this, 'prepare_md_route' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_serve_markdown' ), PHP_INT_MAX );
		add_filter( 'wp_headers', array( $this, 'advertise_vary' ) );
	}

	/**
	 * Add the `.md` rewrite rule. Also called on activation before flushing.
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule( '^(.+)\.md/?$', 'index.php?' . self::QUERY_VAR_MD . '=$matches[1]', 'top' );
	}

	/**
	 * Whitelist our query vars.
	 *
	 * @param string[] $vars Registered query vars.
	 * @return string[]
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR_MD;
		$vars[] = self::QUERY_VAR_FORMAT;
		return $vars;
	}

	/**
	 * Rewrite a `.md` request into the query of the post it names, so the main
	 * query, the template and any page builder behave as for the HTML page.
	 * Unresolvable or unsafe paths become a plain 404.
	 *
	 * @param array<string,mixed> $query_vars Parsed query vars.
	 * @return array<string,mixed>
	 */
	public function resolve_md_route( array $query_vars ): array {
		if ( array( self::QUERY_VAR_FORMAT ) === array_keys( $query_vars ) ) {
			return $this->static_front_page_vars( $query_vars );
		}

		if ( ! isset( $query_vars[ self::QUERY_VAR_MD ] ) || '' === (string) $query_vars[ self::QUERY_VAR_MD ] ) {
			return $query_vars;
		}

		$path  = (string) $query_vars[ self::QUERY_VAR_MD ];
		$paged = 0;
		if ( 1 === preg_match( '#^(.+)/page/([0-9]+)/?$#', $path, $match ) ) {
			// url_to_postid() does not resolve paginated paths.
			$path  = $match[1];
			$paged = (int) $match[2];
		}

		$url     = $this->validate_path( $path );
		$post_id = null !== $url ? url_to_postid( $url ) : 0;
		if ( $post_id <= 0 && null !== $url ) {
			$post_id = $this->posts_page_for( $url );
		}
		$post = $post_id > 0 && ! $this->is_shop_page( $post_id ) ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			$archive_vars = null !== $url ? $this->archive_vars_for( (string) $query_vars[ self::QUERY_VAR_MD ] ) : null;
			if ( null === $archive_vars ) {
				return array( 'error' => '404' );
			}
			$this->is_md_route = true;
			return $archive_vars;
		}

		$this->is_md_route = true;
		$query             = $this->query_vars_for( $post );
		if ( $paged > 1 ) {
			$query['paged'] = $paged;
		}
		return $query;
	}

	/**
	 * Query vars of the term or post type archive a path names, or null. Runs
	 * the path through the site's own rewrite rules, so custom bases, nested
	 * terms, pages and language folders resolve as they do for the HTML page.
	 *
	 * @param string $path Requested path without the `.md` suffix.
	 * @return array<string,mixed>|null
	 */
	private function archive_vars_for( string $path ): ?array {
		global $wp_rewrite;

		$taxonomy_vars = array_filter( wp_list_pluck( get_taxonomies( array( 'publicly_queryable' => true ), 'objects' ), 'query_var' ) );
		$path          = trim( $path, '/' );

		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $pattern => $query ) {
			if ( 1 !== preg_match( "#^$pattern#", $path, $matches ) && 1 !== preg_match( "#^$pattern#", rawurldecode( $path ), $matches ) ) {
				continue;
			}

			$query = (string) preg_replace( '!^.+\?!', '', $query );
			parse_str( (string) \WP_MatchesMapRegex::apply( $query, $matches ), $vars );
			$vars = array_filter( $vars, static fn ( $value ) => '' !== $value );

			$archive_keys = array_merge( $taxonomy_vars, array( 'post_type' ) );
			$allowed_keys = array_merge( $archive_keys, array( 'paged', 'lang' ) );
			if ( array() !== array_intersect( $archive_keys, array_keys( $vars ) ) && array() === array_diff( array_keys( $vars ), $allowed_keys ) ) {
				return $vars;
			}
		}
		return null;
	}

	/**
	 * Whether a post is WooCommerce's shop page, which shows the product archive.
	 *
	 * @param int $post_id Post ID.
	 */
	private function is_shop_page( int $post_id ): bool {
		return function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) === $post_id;
	}

	/**
	 * The posts page ID when a URL is its permalink. url_to_postid() only
	 * returns singular matches, and some WordPress versions treat the posts
	 * page as the blog index instead.
	 *
	 * @param string $url Absolute URL without the `.md` suffix.
	 */
	private function posts_page_for( string $url ): int {
		$posts_page_id = (int) get_option( 'page_for_posts' );
		if ( 'page' !== get_option( 'show_on_front' ) || $posts_page_id <= 0 ) {
			return 0;
		}
		return untrailingslashit( (string) get_permalink( $posts_page_id ) ) === untrailingslashit( $url ) ? $posts_page_id : 0;
	}

	/**
	 * Keep `?output_format=md` on the home URL pointing at a static front page.
	 * Any query var makes WordPress drop the front page and load the posts
	 * index, so the request would get the blog archive instead.
	 *
	 * @param array<string,mixed> $query_vars Parsed query vars (only output_format).
	 * @return array<string,mixed>
	 */
	private function static_front_page_vars( array $query_vars ): array {
		$front_page_id = (int) get_option( 'page_on_front' );
		if ( 'page' !== get_option( 'show_on_front' ) || $front_page_id <= 0 ) {
			return $query_vars;
		}
		return $query_vars + array( 'page_id' => $front_page_id );
	}

	/**
	 * Keep `.md` URLs: canonical redirection would send them to the HTML page.
	 *
	 * @param string|false $redirect_url Proposed redirect.
	 * @return string|false
	 */
	public function keep_md_url( $redirect_url ) {
		return $this->is_md_route ? false : $redirect_url;
	}

	/**
	 * Ensure HTML responses also advertise `Vary: Accept` so caches key on it.
	 *
	 * @param array<string,string> $wp_headers Core response headers.
	 * @return array<string,string>
	 */
	public function advertise_vary( array $wp_headers ): array {
		if ( ! $this->options->accept_negotiation() ) {
			return $wp_headers;
		}

		$existing = isset( $wp_headers['Vary'] ) ? (string) $wp_headers['Vary'] : '';
		$tokens   = array_filter( array_map( 'trim', explode( ',', $existing ) ), static fn ( $token ) => '' !== $token );

		foreach ( $tokens as $token ) {
			if ( 0 === strcasecmp( $token, 'Accept' ) ) {
				return $wp_headers;
			}
		}

		$tokens[]           = 'Accept';
		$wp_headers['Vary'] = implode( ', ', $tokens );
		return $wp_headers;
	}

	/**
	 * Turn a `.md` request that can't be served into a 404, and keep the others
	 * on their URL until {@see Router::maybe_serve_markdown()} runs.
	 */
	public function prepare_md_route(): void {
		if ( ! $this->is_md_route ) {
			return;
		}

		$post     = get_queried_object();
		$servable = is_singular() && $post instanceof WP_Post
			? $this->eligibility->is_eligible( $post )
			: $this->is_archive_servable();
		if ( ! $servable ) {
			$this->not_found();
			return;
		}

		// WooCommerce's "Geolocate (with page caching support)" would bounce the
		// request to `/x.md/?v=hash`; the Markdown does not vary by location.
		remove_action( 'template_redirect', array( 'WC_Cache_Helper', 'geolocation_ajax_redirect' ) );
	}

	/**
	 * Dispatch the request to a Markdown surface, if any applies.
	 */
	public function maybe_serve_markdown(): void {
		if ( $this->is_md_route ) {
			// Only servable `.md` requests are still not a 404 here.
			if ( ! is_404() ) {
				$this->redirect_trailing_slash();
			}

			$post = get_queried_object();
			if ( is_singular() && $post instanceof WP_Post ) {
				$this->maybe_serve( $post, true );
			} elseif ( $this->is_archive_servable() ) {
				$this->serve_archive();
			} else {
				$this->not_found();
			}
			return;
		}

		if ( ! is_singular() ) {
			$this->maybe_serve_archive();
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( 'md' === get_query_var( self::QUERY_VAR_FORMAT ) ) {
			$this->maybe_serve( $post, false );
			return;
		}

		if ( $this->options->accept_negotiation() && $this->negotiator->prefers_markdown( $this->accept_header() ) ) {
			$this->maybe_serve( $post, false );
		}
	}

	/**
	 * Send `/path.md/` to `/path.md`, so each page has a single Markdown URL.
	 */
	private function redirect_trailing_slash(): void {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$url         = $this->without_trailing_slash( $request_uri );
		if ( null !== $url && wp_safe_redirect( $url, 301, 'LLMark' ) ) {
			exit;
		}
	}

	/**
	 * The absolute URL of a `.md/` request without its trailing slash, query
	 * string kept, or null when there is no slash to remove.
	 *
	 * The host is always the site's own: a request for `//other.host/x.md/`
	 * must not turn into a redirect to that host.
	 *
	 * @param string $request_uri Request path and query string.
	 */
	private function without_trailing_slash( string $request_uri ): ?string {
		$parts = explode( '?', $request_uri, 2 );
		if ( 1 !== preg_match( '#\.md/+$#', $parts[0] ) ) {
			return null;
		}

		$home   = (array) wp_parse_url( home_url( '/' ) );
		$origin = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		return $origin . '/' . trim( $parts[0], '/' ) . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}

	/**
	 * Serve a non-singular archive as a Markdown link-list when requested via
	 * `?output_format=md` or Accept negotiation.
	 */
	private function maybe_serve_archive(): void {
		if ( ! $this->is_archive_servable() ) {
			return;
		}

		$wants_markdown = 'md' === get_query_var( self::QUERY_VAR_FORMAT )
			|| ( $this->options->accept_negotiation() && $this->negotiator->prefers_markdown( $this->accept_header() ) );

		if ( $wants_markdown ) {
			$this->serve_archive();
		}
	}

	/**
	 * Serve the current archive query as a Markdown link-list.
	 */
	private function serve_archive(): void {
		global $wp_query;
		if ( ! $wp_query instanceof \WP_Query ) {
			return;
		}

		$rendered = $this->archive_renderer->render_archive( $wp_query );
		$headers  = $this->headers->for_markdown( $this->archive_renderer->canonical_url(), $rendered, null );

		$this->headers->send( $headers );
		status_header( 200 );
		$this->output( (string) $rendered['markdown'] );
	}

	/**
	 * Whether the current request is an archive that may be served as Markdown
	 * (never search, feeds or 404).
	 */
	private function is_archive_servable(): bool {
		if ( ! $this->options->archives_enabled() || is_search() || is_feed() || is_404() ) {
			return false;
		}
		if ( is_category() || is_tag() || is_tax() || is_post_type_archive() ) {
			return $this->eligibility->is_archive_eligible( get_queried_object() );
		}
		return is_home() || is_archive();
	}

	/**
	 * Query vars that load a post as the main query.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	private function query_vars_for( WP_Post $post ): array {
		if ( 'page' === $post->post_type ) {
			return array( 'page_id' => $post->ID );
		}
		if ( 'attachment' === $post->post_type ) {
			return array( 'attachment_id' => $post->ID );
		}
		return array(
			'p'         => $post->ID,
			'post_type' => $post->post_type,
		);
	}

	/**
	 * Serve Markdown when eligible; otherwise 404 (strict) or fall through.
	 *
	 * A cached render or a WooCommerce product is served at once. Anything else
	 * waits for the page to render and is converted from it.
	 *
	 * @param WP_Post $post   Candidate post.
	 * @param bool    $strict Whether ineligibility should 404 (vs. serve HTML).
	 */
	private function maybe_serve( WP_Post $post, bool $strict ): void {
		if ( ! $this->eligibility->is_eligible( $post ) ) {
			if ( $strict ) {
				$this->not_found();
			}
			return;
		}

		$rendered = $this->cache->get( $post );
		if ( null === $rendered && $this->is_woocommerce_product( $post ) ) {
			$rendered = $this->woocommerce->render_product( $post );
			if ( ! is_user_logged_in() ) {
				$this->cache->set( $post, $rendered );
			}
		}

		if ( null !== $rendered ) {
			$this->send_markdown( $post, $rendered );
			return;
		}

		$this->pending_capture = array(
			'post'   => $post,
			'strict' => $strict,
		);

		add_filter( 'exit_on_http_head', '__return_false' );
		add_filter( 'template_include', array( $this, 'capture_page' ), PHP_INT_MAX );
	}

	/**
	 * Render the page template into a buffer and serve its Markdown instead.
	 *
	 * Runs last on `template_include`, so every theme and builder has already
	 * chosen the template. A logged-in visitor gets their own view, which is
	 * never cached for others.
	 *
	 * @param string $template Template WordPress is about to load.
	 * @return string
	 */
	public function capture_page( $template ) {
		remove_filter( 'template_include', array( $this, 'capture_page' ), PHP_INT_MAX );

		$pending               = $this->pending_capture;
		$this->pending_capture = null;
		if ( null === $pending || ! is_string( $template ) || '' === $template || ! is_readable( $template ) ) {
			return $template;
		}

		$page_html = $this->render_template( $template );
		$page      = $this->extractor->parse_page( $page_html );

		if ( null !== $page && $this->options->respect_noindex() && $this->extractor->has_noindex( $page ) ) {
			if ( ! $pending['strict'] ) {
				$this->output( $page_html );
			}
			// The page template already ran, so a second (404) template would
			// print wp_head twice: answer with a bare 404 instead.
			$this->not_found();
			header( 'Content-Type: text/plain; charset=utf-8' );
			$this->output( "Not Found\n" );
		}

		$rendered = $this->renderer->render_singular( $pending['post'], $page_html, $page );
		if ( ! is_user_logged_in() ) {
			$this->cache->set( $pending['post'], $rendered );
		}
		$this->send_markdown( $pending['post'], $rendered );
		return $template;
	}

	/**
	 * Load a template the way `load_template()` does and return its output.
	 *
	 * @param string $template Template path.
	 */
	private function render_template( string $template ): string {
		// Templates rely on these globals being in scope, as in load_template().
		global $posts, $post, $wp_did_header, $wp_query, $wp_rewrite, $wpdb, $wp_version, $wp, $id, $comment, $user_ID;

		if ( is_array( $wp_query->query_vars ) ) {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- mirrors load_template(): older templates read query vars ($paged...) directly.
			extract( $wp_query->query_vars, EXTR_SKIP );
		}

		ob_start();
		try {
			include $template;
		} finally {
			$page = (string) ob_get_clean();
		}
		return $page;
	}

	/**
	 * Send the Markdown headers and body for a post, then stop.
	 *
	 * @param WP_Post             $post     Post.
	 * @param array<string,mixed> $rendered Renderer result.
	 */
	private function send_markdown( WP_Post $post, array $rendered ): void {
		$headers = $this->headers->for_markdown( (string) get_permalink( $post ), $rendered, $post );

		$this->headers->send( $headers );
		status_header( 200 );
		$this->output( (string) $rendered['markdown'] );
	}

	/**
	 * Whether a post is rendered from the WooCommerce data layer.
	 *
	 * @param WP_Post $post Post.
	 */
	private function is_woocommerce_product( WP_Post $post ): bool {
		return 'product' === $post->post_type && $this->options->woocommerce_enabled() && $this->woocommerce->is_active();
	}

	/**
	 * Validate and bound a captured `.md` path, returning a resolvable URL.
	 *
	 * @param string $path Raw captured path.
	 * @return string|null Absolute URL, or null when the path is unsafe.
	 */
	private function validate_path( string $path ): ?string {
		if ( strlen( $path ) > 2048 ) {
			return null;
		}

		$decoded = rawurldecode( $path );
		if ( str_contains( $path, '..' ) || str_contains( $decoded, '..' ) || str_contains( $decoded, "\0" ) ) {
			return null;
		}

		return home_url( '/' . ltrim( $path, '/' ) );
	}

	/**
	 * The sanitised `Accept` request header.
	 */
	private function accept_header(): string {
		if ( ! isset( $_SERVER['HTTP_ACCEPT'] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) );
	}

	/**
	 * Emit a clean 404 and stop, letting WordPress render its 404 template.
	 */
	private function not_found(): void {
		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Output a response body and stop.
	 *
	 * The body is either Markdown (Content-Type text/markdown) or a page the
	 * theme already rendered and escaped; escaping it again would corrupt it.
	 *
	 * @param string $body Response body.
	 */
	private function output( string $body ): void {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown body or an already-rendered page.
		exit;
	}
}
