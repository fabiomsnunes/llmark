<?php
/**
 * What the site's multilingual plugin (WPML or Polylang) knows: the home URL of
 * each language and the translations of a post. Everything is empty without one.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads languages and translations from WPML or Polylang.
 */
final class Languages {

	/**
	 * Languages of each site, read once: every Markdown link asks for them.
	 *
	 * @var array<int,array<string,array{name:string,url:string}>>
	 */
	private static array $by_site = array();

	/**
	 * Home URL and name of every language, by language code.
	 *
	 * @return array<string,array{name:string,url:string}>
	 */
	public static function all(): array {
		return self::$by_site[ get_current_blog_id() ] ??= self::read();
	}

	/**
	 * The code of the current language, or an empty string.
	 */
	public static function current(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language();
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
		return (string) apply_filters( 'wpml_current_language', '' );
	}

	/**
	 * Home URL of the current language. Polylang leaves `home_url()` alone
	 * outside themes.
	 */
	public static function home_url(): string {
		$url = self::all()[ self::current() ]['url'] ?? '';
		return '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * Read the languages from the multilingual plugin.
	 *
	 * @return array<string,array{name:string,url:string}>
	 */
	private static function read(): array {
		$languages = array();

		if ( function_exists( 'pll_languages_list' ) ) {
			$names = pll_languages_list( array( 'fields' => 'name' ) );
			$urls  = pll_languages_list( array( 'fields' => 'search_url' ) ); // `home_url` can be the front page's own URL.
			foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $index => $code ) {
				$languages[ $code ] = array(
					'name' => (string) ( $names[ $index ] ?? $code ),
					'url'  => (string) ( $urls[ $index ] ?? '' ),
				);
			}
			return $languages;
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
		$wpml_languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		foreach ( is_array( $wpml_languages ) ? $wpml_languages : array() as $code => $language ) {
			$languages[ $code ] = array(
				'name' => (string) ( $language['native_name'] ?? $code ),
				'url'  => (string) apply_filters( 'wpml_permalink', trailingslashit( (string) get_option( 'home' ) ), $code, true ),
			);
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return $languages;
	}

	/**
	 * Whether a URL or path is the home page of the site in any language.
	 *
	 * @param string $url Absolute URL or path.
	 */
	public static function is_home( string $url ): bool {
		$path = self::path( $url );
		if ( self::path( home_url( '/' ) ) === $path ) {
			return true;
		}
		foreach ( self::all() as $language ) {
			if ( self::path( $language['url'] ) === $path ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * IDs of the translations of a post, itself left out.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type slug.
	 * @return int[]
	 */
	public static function translations( int $post_id, string $post_type ): array {
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$ids = array_values( pll_get_post_translations( $post_id ) );
		} else {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
			$group        = apply_filters( 'wpml_element_trid', null, $post_id, 'post_' . $post_type );
			$translations = $group ? apply_filters( 'wpml_get_element_translations', array(), $group, 'post_' . $post_type ) : array();
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$ids = array_column( is_array( $translations ) ? $translations : array(), 'element_id' );
		}
		return array_values( array_diff( array_map( 'intval', $ids ), array( 0, $post_id ) ) );
	}

	/**
	 * The path of a URL, without slashes around it.
	 *
	 * @param string $url URL.
	 */
	private static function path( string $url ): string {
		return trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	}
}
