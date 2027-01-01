<?php

require __DIR__ . '/bootstrap.php';

use MediaWiki\Extension\ALTCHA\OutcomeLogger;
use MediaWiki\Extension\ALTCHA\ScorePolicy;
use MediaWiki\Extension\ALTCHA\ChallengeService;
use MediaWiki\Extension\ALTCHA\TelemetryService;

$tests = 0;
$failures = 0;

function telemetryCheck( bool $condition, string $message ): void {
	if ( !$condition ) {
		throw new RuntimeException( $message );
	}
}

function telemetryTest( string $name, callable $callback ): void {
	global $tests, $failures;
	$tests++;
	try {
		$callback();
		echo "PASS: $name\n";
	} catch ( Throwable $e ) {
		$failures++;
		echo "FAIL: $name: {$e->getMessage()}\n";
	}
}

function telemetryFixture( array $overrides = [] ): array {
	$service = new ChallengeService( 'telemetry-test-key', 300, 2, 1, 3 );
	$challenge = $service->createChallenge();
	$id = '1234567890';
	$data = [
		'v' => 1,
		'id' => $id,
		'challenge' => $challenge['signature'],
		'render' => 5000,
		'solve' => 1200,
		'mouse' => 4,
		'focus' => 2,
		'key' => 3,
		'honeypot' => 0,
	];
	foreach ( $overrides as $key => $value ) {
		$data[$key] = $value;
	}
	$raw = json_encode( $data, JSON_THROW_ON_ERROR );
	return [ $challenge, $id, $raw, $data ];
}

telemetryTest( 'known-good telemetry scores high', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture();
	$result = ( new TelemetryService() )->verify( $raw, $challenge, $id );
	telemetryCheck( $result->valid && $result->score >= 0.5, 'Known-good telemetry did not score high' );
	telemetryCheck( strlen( $raw ) < 1024, 'Telemetry is not compact' );
} );

telemetryTest( 'keyboard-only interaction is equivalent to mouse interaction', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture( [ 'mouse' => 0, 'key' => 5, 'focus' => 1 ] );
	$result = ( new TelemetryService() )->verify( $raw, $challenge, $id );
	telemetryCheck( $result->valid && $result->score >= 0.5, 'Keyboard-only telemetry was penalized' );
} );

telemetryTest( 'machine-like telemetry scores low', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture( [
		'render' => 25,
		'solve' => 5,
		'mouse' => 0,
		'focus' => 0,
		'key' => 0,
	] );
	$result = ( new TelemetryService() )->verify( $raw, $challenge, $id );
	telemetryCheck( $result->valid && $result->score < 0.5, 'Machine-like telemetry did not score low' );
} );

telemetryTest( 'honeypot always produces the worst score', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture( [ 'honeypot' => 1 ] );
	$result = ( new TelemetryService() )->verify( $raw, $challenge, $id );
	telemetryCheck( $result->valid && $result->honeypot && $result->score === 0.0, 'Honeypot did not score zero' );
	$withoutBank = ScorePolicy::evaluate( $result->score, 0.5, true, false );
	telemetryCheck( !$withoutBank->passed && !$withoutBank->stepUp, 'Honeypot passed without a question bank' );
	$withBank = ScorePolicy::evaluate( $result->score, 0.5, true, true );
	telemetryCheck( !$withBank->passed && $withBank->stepUp, 'Honeypot did not force step-up with a question bank' );
} );

telemetryTest( 'missing telemetry is rejected', static function (): void {
	[ $challenge, $id ] = telemetryFixture();
	$service = new TelemetryService();
	foreach ( [ null, '', '   ' ] as $raw ) {
		$result = $service->verify( $raw, $challenge, $id );
		telemetryCheck( !$result->valid && $result->reason === 'missing-telemetry', 'Missing telemetry was accepted' );
	}
} );

telemetryTest( 'malformed telemetry and client-computed scores are rejected', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture();
	$service = new TelemetryService();
	$invalid = [ '{', '[]', $raw ];
	foreach ( $invalid as $index => $candidate ) {
		if ( $index === 2 ) {
			$candidate = json_decode( $candidate, true, 8, JSON_THROW_ON_ERROR );
			$candidate['score'] = 1.0;
			$candidate = json_encode( $candidate, JSON_THROW_ON_ERROR );
		}
		$result = $service->verify( $candidate, $challenge, $id );
		telemetryCheck( !$result->valid, 'Malformed telemetry or a client score was accepted' );
	}
	foreach ( [ [ 'render' => -1 ], [ 'solve' => 1.5 ], [ 'challenge' => [] ], [ 'mouse' => 1000001 ] ] as $override ) {
		[ $otherChallenge, $otherId, $candidate ] = telemetryFixture( $override );
		$result = $service->verify( $candidate, $otherChallenge, $otherId );
		telemetryCheck( !$result->valid && $result->reason === 'invalid-telemetry', 'Invalid field types or ranges were accepted' );
	}
} );

telemetryTest( 'oversized telemetry is rejected', static function (): void {
	[ $challenge, $id ] = telemetryFixture();
	$result = ( new TelemetryService() )->verify( str_repeat( 'A', 1025 ), $challenge, $id );
	telemetryCheck( !$result->valid && $result->reason === 'telemetry-oversized', 'Oversized telemetry was accepted' );
} );

telemetryTest( 'telemetry replayed from another challenge or captcha ID is rejected', static function (): void {
	[ $challenge, $id, $raw ] = telemetryFixture();
	[ $otherChallenge, $otherId ] = telemetryFixture();
	$service = new TelemetryService();
	$wrongChallenge = $service->verify( $raw, $otherChallenge, $id );
	telemetryCheck( !$wrongChallenge->valid && $wrongChallenge->reason === 'telemetry-mismatch', 'Cross-challenge telemetry was accepted' );
	$wrongId = $service->verify( $raw, $challenge, '9999999999' );
	telemetryCheck( !$wrongId->valid && $wrongId->reason === 'telemetry-mismatch', 'Cross-session telemetry was accepted' );
} );

telemetryTest( 'low score with empty question bank passes with a warning line', static function (): void {
	$decision = ScorePolicy::evaluate( 0.1, 0.5, false, false );
	telemetryCheck( $decision->passed && !$decision->stepUp, 'Low score without a question bank did not pass' );
	telemetryCheck( $decision->warning === 'low score, no step-up configured', 'Warning text is missing' );
	$line = OutcomeLogger::line( 'passed', 0.1, $decision->reason, true );
	telemetryCheck( str_contains( $line, 'low score, no step-up configured' ), 'Warning line was not prominent' );
	telemetryCheck( str_contains( $line, 'outcome=passed score=0.100' ), 'Outcome or score is missing from the log line' );
} );

telemetryTest( 'high score passes without step-up or warning', static function (): void {
	$decision = ScorePolicy::evaluate( 0.9, 0.5, false, true );
	telemetryCheck( $decision->passed && !$decision->stepUp && $decision->warning === null, 'High score did not pass cleanly' );
} );

echo sprintf( "\n%d telemetry tests, %d failures on PHP %s\n", $tests, $failures, PHP_VERSION );
exit( $failures === 0 ? 0 : 1 );
