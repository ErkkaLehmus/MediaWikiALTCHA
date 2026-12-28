<?php

require __DIR__ . '/bootstrap.php';

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

$root = dirname( __DIR__ ) . '/vendor/altcha-org/altcha/src/';
$count = 0;
$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
foreach ( $iterator as $file ) {
	if ( !$file->isFile() || $file->getExtension() !== 'php' ) {
		continue;
	}
	$relative = substr( $file->getPathname(), strlen( $root ), -4 );
	$class = 'AltchaOrg\\Altcha\\' . str_replace( '/', '\\', $relative );
	if ( !class_exists( $class ) && !interface_exists( $class ) && !enum_exists( $class ) ) {
		throw new RuntimeException( "Unable to load $class" );
	}
	$count++;
}

echo "$count vendored classes/interfaces/enums loaded on PHP ", PHP_VERSION, "\n";
