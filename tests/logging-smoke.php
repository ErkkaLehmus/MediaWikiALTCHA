<?php

$source = file_get_contents( dirname( __DIR__ ) . '/includes/ALTCHA.php' );
if ( $source === false ) {
	throw new RuntimeException( 'Unable to read includes/ALTCHA.php' );
}

if ( preg_match( '/\bwfDebug\s*\(/', $source ) === 1 ) {
	throw new RuntimeException( 'Direct wfDebug() call remains in includes/ALTCHA.php' );
}

preg_match_all( '/\bwfDebugLog\s*\(\s*([\'\"])(.*?)\1/', $source, $matches );
if ( count( $matches[0] ) < 5 ) {
	throw new RuntimeException( 'Expected at least five captcha-channel logging call sites' );
}
foreach ( $matches[2] as $channel ) {
	if ( $channel !== 'captcha' ) {
		throw new RuntimeException( "Unexpected debug-log channel: $channel" );
	}
}

echo "ALTCHA logging uses only the captcha channel\n";
