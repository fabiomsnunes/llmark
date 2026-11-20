<?php
/**
 * Content extraction from rendered pages and HTML clean-up tests.
 *
 * @package LLMark
 */

declare( strict_types=1 );

namespace LLMark\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use LLMark\Content_Extractor;
use LLMark\Options;

/**
 * @covers \LLMark\Content_Extractor
 */
final class ContentExtractorTest extends TestCase {

	private Content_Extractor $extractor;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $text ): string => trim( (string) preg_replace( '/<[^>]*>/', '', $text ) ) );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		$this->extractor = new Content_Extractor( new Options() );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function extract( string $page_html, string $title ): string {
		$page = $this->extractor->parse_page( $page_html );
		$this->assertNotNull( $page );
		return $this->extractor->from_page( $page, $title );
	}

	private function page( string $body, string $head = '' ): string {
		return '<!DOCTYPE html><html><head><meta charset="utf-8">' . $head . '</head><body>' . $body . '</body></html>';
	}

	public function test_main_region_is_used_without_header_and_footer(): void {
		$html = $this->extract(
			$this->page( '<header>Site nav</header><main id="brx-content"><section><h2>Pricing</h2><p>Plans</p></section></main><footer>Copyright</footer>' ),
			'Pricing page'
		);

		$this->assertStringContainsString( 'Pricing', $html );
		$this->assertStringNotContainsString( 'Site nav', $html );
		$this->assertStringNotContainsString( 'Copyright', $html );
	}

	public function test_single_content_wrapper_wins_over_the_region(): void {
		$html = $this->extract(
			$this->page( '<main><div class="post-meta">By Ana</div><div class="entry-content"><p>Body text</p></div><div class="related">More posts</div></main>' ),
			'Title'
		);

		$this->assertStringContainsString( 'Body text', $html );
		$this->assertStringNotContainsString( 'More posts', $html );
	}

	public function test_several_content_wrappers_keep_the_whole_region(): void {
		$html = $this->extract(
			$this->page( '<main><div class="entry-content"><p>First</p></div><div class="entry-content"><p>Second</p></div></main>' ),
			'Title'
		);

		$this->assertStringContainsString( 'First', $html );
		$this->assertStringContainsString( 'Second', $html );
	}

	public function test_body_is_used_when_the_page_has_no_main(): void {
		$html = $this->extract( $this->page( '<nav>Menu</nav><div><p>Only text</p></div>' ), 'Title' );

		$this->assertStringContainsString( 'Only text', $html );
		$this->assertStringNotContainsString( 'Menu', $html );
	}

	public function test_repeated_title_heading_is_removed(): void {
		$html = $this->extract( $this->page( '<main><h1> My  Post </h1><p>Text</p></main>' ), 'My Post' );

		$this->assertStringNotContainsString( '<h1', $html );
		$this->assertStringContainsString( 'Text', $html );
	}

	public function test_a_different_h1_is_kept(): void {
		$html = $this->extract( $this->page( '<main><h1>Welcome</h1><p>Text</p></main>' ), 'Home' );

		$this->assertStringContainsString( '<h1>Welcome</h1>', $html );
	}

	public function test_page_without_text_returns_empty(): void {
		$this->assertSame( '', $this->extract( $this->page( '<main><div class="spacer"></div></main>' ), 'Title' ) );
	}

	public function test_comments_and_post_navigation_are_removed(): void {
		$html = $this->extract(
			$this->page( '<main><p>Article</p><div id="comments">Leave a reply</div><nav class="post-navigation">Next post</nav></main>' ),
			'Title'
		);

		$this->assertStringNotContainsString( 'Leave a reply', $html );
		$this->assertStringNotContainsString( 'Next post', $html );
	}

	public function test_dialogs_and_nosnippet_blocks_are_removed(): void {
		$html = $this->extract(
			$this->page( '<div><p>Landing copy</p></div><div role="dialog">Cookie banner</div><div aria-modal="true">Popup</div><div data-nosnippet="true">Hidden from snippets</div>' ),
			'Title'
		);

		$this->assertStringContainsString( 'Landing copy', $html );
		$this->assertStringNotContainsString( 'Cookie banner', $html );
		$this->assertStringNotContainsString( 'Popup', $html );
		$this->assertStringNotContainsString( 'Hidden from snippets', $html );
	}

	public function test_utf8_text_survives(): void {
		$html = $this->extract( $this->page( '<main><p>Ação, coração e €</p></main>' ), 'Title' );

		$this->assertStringContainsString( 'Ação, coração e €', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public function test_youtube_iframe_becomes_a_watch_link(): void {
		$html = $this->extractor->clean( '<figure><iframe src="https://www.youtube.com/embed/abc123?feature=oembed" title="Demo video"></iframe></figure>' );

		$this->assertStringContainsString( '<a href="https://www.youtube.com/watch?v=abc123">Demo video</a>', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_iframe_without_http_source_is_dropped(): void {
		$html = $this->extractor->clean( '<p>Before</p><iframe src="javascript:alert(1)"></iframe>' );

		$this->assertStringNotContainsString( 'iframe', $html );
		$this->assertStringNotContainsString( 'javascript', $html );
	}

	public function test_audio_and_video_become_file_links(): void {
		$html = $this->extractor->clean( '<audio src="https://cdn.test/a/song.mp3"></audio><video><source src="https://cdn.test/clip.mp4"></video>' );

		$this->assertStringContainsString( '<a href="https://cdn.test/a/song.mp3">song.mp3</a>', $html );
		$this->assertStringContainsString( '<a href="https://cdn.test/clip.mp4">clip.mp4</a>', $html );
	}

	public function test_layout_containers_become_divs(): void {
		$html = $this->extractor->clean( '<figure class="wp-block-table"><table><tr><td>A</td></tr></table><figcaption>Caption</figcaption></figure>' );

		$this->assertStringNotContainsString( '<figure', $html );
		$this->assertStringNotContainsString( '<figcaption', $html );
		$this->assertStringContainsString( '<table>', $html );
	}

	public function test_loose_image_gets_its_own_paragraph(): void {
		$html = $this->extractor->clean( '<figure><a href="/big.jpg"><img src="/small.jpg" alt=""></a><figcaption>Caption</figcaption></figure>' );

		$this->assertStringContainsString( '<p><a href="/big.jpg"><img', $html );
	}

	public function test_configured_class_and_id_selectors_are_removed(): void {
		Functions\when( 'get_option' )->justReturn( array( 'ignore_selectors' => array( '.cookie-banner', '#promo', 'div.ad' ) ) );
		$extractor = new Content_Extractor( new Options() );

		$html = $extractor->clean( '<p>Keep</p><div class="x cookie-banner">Cookies</div><div id="promo">Sale</div><div class="ad">Ad</div><p class="ad">Para ad</p>' );

		$this->assertStringContainsString( 'Keep', $html );
		$this->assertStringContainsString( 'Para ad', $html );
		$this->assertStringNotContainsString( 'Cookies', $html );
		$this->assertStringNotContainsString( 'Sale', $html );
		$this->assertStringNotContainsString( '>Ad<', $html );
	}

	/**
	 * @dataProvider selectors
	 */
	public function test_selector_translation( string $selector, string $expected ): void {
		$this->assertSame( $expected, $this->extractor->to_xpath( $selector ) );
	}

	public static function selectors(): array {
		return array(
			'tag'            => array( 'nav', 'nav' ),
			'class'          => array( '.promo', '*[contains(concat(" ", normalize-space(@class), " "), " promo ")]' ),
			'id'             => array( '#comments', '*[@id="comments"]' ),
			'attribute'      => array( '[role=main]', '*[@role="main"]' ),
			'bare attribute' => array( '[hidden]', '*[@hidden]' ),
			'combinator'     => array( 'main p', '' ),
			'pseudo-class'   => array( 'p:first-child', '' ),
			'empty'          => array( '', '' ),
		);
	}

	public function test_robots_noindex_meta_is_detected(): void {
		$this->assertTrue( $this->extractor->has_noindex( $this->extractor->parse_page( $this->page( '<p>x</p>', '<meta name="robots" content="follow, noindex">' ) ) ) );
		$this->assertTrue( $this->extractor->has_noindex( $this->extractor->parse_page( $this->page( '<p>x</p>', '<meta name="googlebot" content="NOINDEX">' ) ) ) );
		$this->assertFalse( $this->extractor->has_noindex( $this->extractor->parse_page( $this->page( '<p>x</p>', '<meta name="robots" content="index, follow">' ) ) ) );
		$this->assertFalse( $this->extractor->has_noindex( $this->extractor->parse_page( $this->page( '<p>noindex in text</p>' ) ) ) );
	}
}
