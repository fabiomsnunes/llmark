<?php
/**
 * PHP-Scoper configuration.
 *
 * Vendor-prefixes the bundled `league/html-to-markdown` library into the
 * `Tokenwise\Vendor\` namespace so it can never collide with the same library
 * shipped (unscoped) by other plugins. Run via `composer scope`.
 *
 * @package Tokenwise
 */

declare( strict_types=1 );

use Isolated\Symfony\Component\Finder\Finder;

return array(
	'prefix'  => 'Tokenwise\\Vendor',
	'finders' => array(
		Finder::create()
			->files()
			->ignoreVCS( true )
			->name( array( '*.php', 'LICENSE' ) )
			->exclude( array( 'tests', 'Tests', 'docs', 'doc' ) )
			->in( 'vendor/league/html-to-markdown' ),
	),
	'patchers'                => array(),
	'exclude-namespaces'      => array(),
	'exclude-classes'         => array(),
	'exclude-functions'       => array(),
	'exclude-constants'       => array(),
	'expose-global-constants' => false,
	'expose-global-classes'   => false,
	'expose-global-functions' => false,
);
