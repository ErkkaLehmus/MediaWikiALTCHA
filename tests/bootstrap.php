<?php

$root = dirname( __DIR__ );

spl_autoload_register( static function ( string $class ) use ( $root ): void {
	$prefixes = [
		'MediaWiki\\Extension\\ALTCHA\\' => $root . '/includes/',
		'AltchaOrg\\Altcha\\' => $root . '/vendor/altcha-org/altcha/src/',
	];
	foreach ( $prefixes as $prefix => $directory ) {
		if ( !str_starts_with( $class, $prefix ) ) {
			continue;
		}
		$file = $directory . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
		return;
	}
} );
