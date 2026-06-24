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
 * @package Tokenwise
 */

declare( strict_types=1 );

namespace Tokenwise;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end router.
 */
final class Router {

	private const QUERY_VAR_MD     = 'tokenwise_md';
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
	 * Construct the router with its collaborators.
	 *
	 * @param Options          $options          Plugin options.
	 * @param Eligibility      $eligibility      Eligibility gate.
	 * @param Negotiator       $negotiator       Accept negotiator.
	 * @param Renderer         $renderer         Renderer.
	 * @param Headers          $headers          Response headers.
	 * @param Cache            $cache            Markdown cache.
	 * @param Archive_Renderer $archive_renderer Archive renderer.
	 * @param WooCommerce      $woocommerce      WooCommerce product renderer.
	 */
	public function __construct(
		Options $options,
		Eligibility $eligibility,
		Negotiator $negotiator,
		Renderer $renderer,
		Headers $headers,
		Cache $cache,
		Archive_Renderer $archive_renderer,
		WooCommerce $woocommerce
	) {
		$this->options          = $options;
		$this->eligibility      = $eligibility;
		$this->negotiator       = $negotiator;
		$this->renderer         = $renderer;
		$this->headers          = $headers;
		$this->cache            = $cache;
		$this->archive_renderer = $archive_renderer;
		$this->woocommerce      = $woocommerce;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_markdown' ), 1 );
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
	 * Dispatch the request to a Markdown surface, if any applies.
	 */
	public function maybe_serve_markdown(): void {
		$md_path = (string) get_query_var( self::QUERY_VAR_MD );
		if ( '' !== $md_path ) {
			$this->handle_md_route( $md_path );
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
	 * Serve a non-singular archive as a Markdown link-list when requested via
	 * `?output_format=md` or Accept negotiation.
	 */
	private function maybe_serve_archive(): void {
		if ( ! $this->options->archives_enabled() || ! $this->is_archive_context() ) {
			return;
		}

		$wants_markdown = 'md' === get_query_var( self::QUERY_VAR_FORMAT )
			|| ( $this->options->accept_negotiation() && $this->negotiator->prefers_markdown( $this->accept_header() ) );

		if ( ! $wants_markdown ) {
			return;
		}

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
	 * Whether the current request is a renderable archive (not search/feed/404).
	 */
	private function is_archive_context(): bool {
		if ( is_search() || is_feed() || is_404() ) {
			return false;
		}

		return is_home() || is_archive() || is_post_type_archive()
			|| is_category() || is_tag() || is_tax() || is_author();
	}

	/**
	 * Resolve a `.md` path to a post and serve it (strict: 404 if ineligible).
	 *
	 * @param string $path Captured path before `.md`.
	 */
	private function handle_md_route( string $path ): void {
		$url = $this->validate_path( $path );
		if ( null === $url ) {
			$this->not_found();
			return;
		}

		$post_id = url_to_postid( $url );
		if ( $post_id <= 0 ) {
			$this->not_found();
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			$this->not_found();
			return;
		}

		$this->maybe_serve( $post, true );
	}

	/**
	 * Serve Markdown when eligible; otherwise 404 (strict) or fall through.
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
		if ( null === $rendered ) {
			$rendered = $this->render_post( $post );
			$this->cache->set( $post, $rendered );
		}

		$headers = $this->headers->for_markdown( (string) get_permalink( $post ), $rendered, $post );

		$this->headers->send( $headers );
		status_header( 200 );
		$this->output( (string) $rendered['markdown'] );
	}

	/**
	 * Render a post, delegating to the WooCommerce data-layer renderer for
	 * products and to the general renderer otherwise.
	 *
	 * @param WP_Post $post Post.
	 * @return array{markdown:string,markdown_tokens:int,original_tokens:int,word_count:int}
	 */
	private function render_post( WP_Post $post ): array {
		if ( 'product' === $post->post_type && $this->options->woocommerce_enabled() && $this->woocommerce->is_active() ) {
			return $this->woocommerce->render_product( $post );
		}
		return $this->renderer->render_singular( $post );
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
	 * Output the Markdown body and stop.
	 *
	 * The response Content-Type is text/markdown, not HTML; HTML-escaping the
	 * body would corrupt it, so it is emitted verbatim after the safe renderer.
	 *
	 * @param string $markdown Markdown document.
	 */
	private function output( string $markdown ): void {
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/markdown body, not HTML.
		exit;
	}
}
