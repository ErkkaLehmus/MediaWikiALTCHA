<?php

require __DIR__ . '/bootstrap.php';

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use MediaWiki\Extension\ALTCHA\ChallengeService;

$secret = 'standalone-test-only-key';
$tests = [];
$failures = 0;

function service( string $secret, int $expiry = 300 ): ChallengeService {
	return new ChallengeService( $secret, $expiry, 2, 1, 3 );
}

function solvedPayload( ChallengeService $service, string $secret, ?int $expiresAt = null ): array {
	$challengeData = $service->createChallenge( $expiresAt );
	$altcha = new Altcha( hmacSignatureSecret: $secret );
	$challenge = Challenge::fromArray( $challengeData );
	$solution = $altcha->solveChallenge( new SolveChallengeOptions(
		algorithm: new Pbkdf2(),
		challenge: $challenge,
		timeout: 5.0,
	) );
	if ( $solution === null ) {
		throw new RuntimeException( 'Test challenge could not be solved' );
	}
	return [ $challengeData, ( new Payload( $challenge, $solution ) )->toBase64() ];
}

function decodePayload( string $payload ): array {
	return json_decode( base64_decode( $payload, true ), true, 16, JSON_THROW_ON_ERROR );
}

function encodePayload( array $payload ): string {
	return base64_encode( json_encode( $payload, JSON_THROW_ON_ERROR ) );
}

function check( bool $condition, string $message ): void {
	if ( !$condition ) {
		throw new RuntimeException( $message );
	}
}

function test( string $name, callable $callback ): void {
	global $tests, $failures;
	try {
		$callback();
		$tests[] = [ true, $name, '' ];
		echo "PASS: $name\n";
	} catch ( Throwable $e ) {
		$failures++;
		$tests[] = [ false, $name, $e->getMessage() ];
		echo "FAIL: $name: {$e->getMessage()}\n";
	}
}

test( 'valid payload, HMAC-SHA256 signature, and proof-of-work', static function () use ( $secret ): void {
	$service = service( $secret );
	[ $challenge, $payload ] = solvedPayload( $service, $secret );
	$result = $service->verify( $payload, $challenge );
	check( $result->verified, 'Valid payload was rejected: ' . $result->reason );

	$parameters = $challenge['parameters'];
	ksort( $parameters );
	$canonical = json_encode( $parameters, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	$expectedSignature = hash_hmac( 'sha256', $canonical, $secret );
	check( hash_equals( $expectedSignature, $challenge['signature'] ), 'Challenge HMAC-SHA256 mismatch' );

	$data = decodePayload( $payload );
	$solution = $data['solution'];
	$password = hex2bin( $parameters['nonce'] ) . pack( 'N', $solution['counter'] );
	$derivedKey = hash_pbkdf2(
		'sha256',
		$password,
		hex2bin( $parameters['salt'] ),
		$parameters['cost'],
		$parameters['keyLength'],
		true
	);
	check( hash_equals( bin2hex( $derivedKey ), $solution['derivedKey'] ), 'Derived key mismatch' );
	check( str_starts_with( $solution['derivedKey'], $parameters['keyPrefix'] ), 'Proof prefix mismatch' );
} );

test( 'wrong secret fails closed', static function () use ( $secret ): void {
	[ , $payload ] = solvedPayload( service( $secret ), $secret );
	$result = service( 'a-different-test-key' )->verify( $payload );
	check( !$result->verified && $result->reason === 'invalid-signature', 'Wrong secret was accepted' );
} );

test( 'malformed Base64 and JSON are rejected', static function () use ( $secret ): void {
	$service = service( $secret );
	check( $service->verify( 'not base64!' )->reason === 'invalid-payload', 'Malformed Base64 was accepted' );
	check( $service->verify( base64_encode( '{' ) )->reason === 'invalid-payload', 'Malformed JSON was accepted' );
	check( $service->verify( [ 'array' ] )->reason === 'invalid-payload', 'Array input was accepted' );
} );

test( 'tampered challenge signature is rejected', static function () use ( $secret ): void {
	$service = service( $secret );
	[ , $payload ] = solvedPayload( $service, $secret );
	$data = decodePayload( $payload );
	$data['challenge']['parameters']['nonce'] = str_repeat( '0', 32 );
	$result = $service->verify( encodePayload( $data ) );
	check( !$result->verified && $result->reason === 'invalid-signature', 'Tampered challenge was accepted' );
} );

test( 'tampered solution is rejected', static function () use ( $secret ): void {
	$service = service( $secret );
	[ , $payload ] = solvedPayload( $service, $secret );
	$data = decodePayload( $payload );
	$data['solution']['derivedKey'] = str_repeat( '0', 64 );
	$result = $service->verify( encodePayload( $data ) );
	check( !$result->verified && $result->reason === 'invalid-solution', 'Tampered solution was accepted' );
} );

test( 'expired challenge is rejected', static function () use ( $secret ): void {
	$service = service( $secret );
	[ , $payload ] = solvedPayload( $service, $secret, time() - 1 );
	$result = $service->verify( $payload );
	check( !$result->verified && $result->reason === 'expired', 'Expired challenge was accepted' );
} );

test( 'missing secret fails creation and verification', static function () use ( $secret ): void {
	[ , $payload ] = solvedPayload( service( $secret ), $secret );
	$missing = service( '' );
	check( $missing->verify( $payload )->reason === 'missing-secret', 'Missing secret was accepted' );
	try {
		$missing->createChallenge();
		throw new RuntimeException( 'Challenge creation succeeded without a secret' );
	} catch ( RuntimeException $e ) {
		check( $e->getMessage() === 'missing-secret', 'Unexpected missing-secret error' );
	}
} );

test( 'payload must match the issued session challenge', static function () use ( $secret ): void {
	$service = service( $secret );
	[ , $payload ] = solvedPayload( $service, $secret );
	$otherChallenge = $service->createChallenge();
	$result = $service->verify( $payload, $otherChallenge );
	check( !$result->verified && $result->reason === 'challenge-mismatch', 'Mismatched session challenge was accepted' );
} );

test( 'oversized and structurally invalid payloads are rejected', static function () use ( $secret ): void {
	$service = service( $secret );
	[ , $payload ] = solvedPayload( $service, $secret );
	check( $service->verify( str_repeat( 'A', 16400 ) )->reason === 'invalid-payload', 'Oversized payload was accepted' );
	$data = decodePayload( $payload );
	$data['unexpected'] = true;
	check( $service->verify( encodePayload( $data ) )->reason === 'invalid-payload', 'Extra payload field was accepted' );
	$data = decodePayload( $payload );
	$data['solution']['counter'] = 4294967295;
	check( $service->verify( encodePayload( $data ) )->reason === 'invalid-payload', 'Out-of-range counter was accepted' );
} );

test( 'invalid tuning is rejected', static function (): void {
	try {
		new ChallengeService( 'test', 300, 0 );
		throw new RuntimeException( 'Zero PBKDF2 cost was accepted' );
	} catch ( InvalidArgumentException ) {
	}
} );

echo sprintf( "\n%d tests, %d failures on PHP %s\n", count( $tests ), $failures, PHP_VERSION );
exit( $failures === 0 ? 0 : 1 );
