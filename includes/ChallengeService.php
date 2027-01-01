<?php

namespace MediaWiki\Extension\ALTCHA;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\ChallengeParameters;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

class ChallengeService {
	private const ALGORITHM = 'PBKDF2/SHA-256';
	private const KEY_LENGTH = 32;
	private const MAX_COUNTER = 4294967295;

	public function __construct(
		private readonly string $secret,
		private readonly int $expiry = 300,
		private readonly int $cost = 5000,
		private readonly int $minCounter = 5000,
		private readonly int $maxCounter = 10000,
		private readonly int $maxPayloadLength = 16384,
	) {
		if ( PHP_INT_SIZE < 8 ) {
			throw new InvalidArgumentException( '64-bit PHP is required' );
		}
		if ( $this->expiry < 1 || $this->expiry > 604800 ) {
			throw new InvalidArgumentException( 'expiry must be between 1 and 604800 seconds' );
		}
		if ( $this->cost < 1 || $this->cost > 1000000 ) {
			throw new InvalidArgumentException( 'cost must be between 1 and 1000000' );
		}
		if (
			$this->minCounter < 0 ||
			$this->maxCounter < $this->minCounter ||
			$this->maxCounter > self::MAX_COUNTER
		) {
			throw new InvalidArgumentException( 'counter range is invalid' );
		}
		if ( $this->maxPayloadLength < 1024 || $this->maxPayloadLength > 65536 ) {
			throw new InvalidArgumentException( 'maxPayloadLength must be between 1024 and 65536 bytes' );
		}
	}

	public function createChallenge( ?int $expiresAt = null ): array {
		if ( $this->secret === '' ) {
			throw new RuntimeException( 'missing-secret' );
		}

		$altcha = new Altcha( hmacSignatureSecret: $this->secret );
		$challenge = $altcha->createChallenge( new CreateChallengeOptions(
			algorithm: new Pbkdf2(),
			cost: $this->cost,
			counter: random_int( $this->minCounter, $this->maxCounter ),
			expiresAt: $expiresAt ?? time() + $this->expiry,
		) );

		return $challenge->toArray();
	}

	public function verifyChallengeSignature( array $challenge ): bool {
		$parameters = $challenge['parameters'] ?? null;
		$signature = $challenge['signature'] ?? null;
		if ( $this->secret === '' || !is_array( $parameters ) || !is_string( $signature ) ) {
			return false;
		}
		try {
			$canonical = ChallengeParameters::fromArray( $parameters )->toCanonicalJson();
		} catch ( Throwable ) {
			return false;
		}
		return hash_equals( hash_hmac( 'sha256', $canonical, $this->secret ), $signature );
	}

	public function verify( mixed $payload, ?array $expectedChallenge = null ): VerificationResult {
		if ( $this->secret === '' ) {
			return new VerificationResult( false, 'missing-secret' );
		}

		try {
			$data = $this->decodeAndValidate( $payload );
		} catch ( InvalidArgumentException ) {
			return new VerificationResult( false, 'invalid-payload' );
		}

		try {
			$altcha = new Altcha( hmacSignatureSecret: $this->secret );
			$result = $altcha->verifySolution( new VerifySolutionOptions(
				payload: $data,
				algorithm: new Pbkdf2(),
			) );
		} catch ( Throwable ) {
			return new VerificationResult( false, 'verification-error' );
		}

		if ( !$result->verified ) {
			$reason = match ( true ) {
				$result->expired => 'expired',
				$result->invalidSignature === true => 'invalid-signature',
				$result->invalidSolution === true => 'invalid-solution',
				default => 'verification-failed',
			};
			return new VerificationResult( false, $reason );
		}

		$signature = $data['challenge']['signature'];
		if ( $expectedChallenge !== null ) {
			$expectedSignature = $expectedChallenge['signature'] ?? null;
			if ( !is_string( $expectedSignature ) || !hash_equals( $expectedSignature, $signature ) ) {
				return new VerificationResult( false, 'challenge-mismatch' );
			}
		}

		return new VerificationResult( true, 'verified', $signature );
	}

	private function decodeAndValidate( mixed $payload ): array {
		if (
			!is_string( $payload ) ||
			$payload === '' ||
			strlen( $payload ) > $this->maxPayloadLength ||
			strlen( $payload ) % 4 !== 0 ||
			preg_match( '/\A[A-Za-z0-9+\/]+={0,2}\z/', $payload ) !== 1
		) {
			throw new InvalidArgumentException( 'invalid-base64' );
		}

		$decoded = base64_decode( $payload, true );
		if ( !is_string( $decoded ) || base64_encode( $decoded ) !== $payload ) {
			throw new InvalidArgumentException( 'invalid-base64' );
		}

		try {
			$data = json_decode( $decoded, true, 16, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			throw new InvalidArgumentException( 'invalid-json', 0, $e );
		}

		if (
			!is_array( $data ) ||
			array_is_list( $data ) ||
			!self::hasKeys( $data, [ 'challenge', 'solution' ] ) ||
			!is_array( $data['challenge'] ) ||
			array_is_list( $data['challenge'] ) ||
			!self::hasKeys( $data['challenge'], [ 'parameters', 'signature' ] ) ||
			!is_array( $data['challenge']['parameters'] ) ||
			array_is_list( $data['challenge']['parameters'] ) ||
			!is_array( $data['solution'] ) ||
			array_is_list( $data['solution'] )
		) {
			throw new InvalidArgumentException( 'invalid-structure' );
		}

		$parameters = $data['challenge']['parameters'];
		$solution = $data['solution'];
		if (
			!self::hasKeys( $parameters, [
				'algorithm',
				'cost',
				'expiresAt',
				'keyLength',
				'keyPrefix',
				'nonce',
				'salt',
			] ) ||
			!self::hasKeys( $solution, [ 'counter', 'derivedKey' ], [ 'time' ] )
		) {
			throw new InvalidArgumentException( 'invalid-fields' );
		}

		if (
			$parameters['algorithm'] !== self::ALGORITHM ||
			$parameters['cost'] !== $this->cost ||
			$parameters['keyLength'] !== self::KEY_LENGTH ||
			!self::isHex( $parameters['nonce'], 32 ) ||
			!self::isHex( $parameters['salt'], 32 ) ||
			!self::isHex( $parameters['keyPrefix'], 32 ) ||
			!self::isHex( $data['challenge']['signature'], 64 ) ||
			!is_int( $parameters['expiresAt'] ) ||
			$parameters['expiresAt'] <= 0 ||
			$parameters['expiresAt'] > time() + $this->expiry ||
			!is_int( $solution['counter'] ) ||
			$solution['counter'] < $this->minCounter ||
			$solution['counter'] > $this->maxCounter ||
			!self::isHex( $solution['derivedKey'], 64 ) ||
			!self::isValidSolutionTime( $solution['time'] ?? null )
		) {
			throw new InvalidArgumentException( 'invalid-values' );
		}

		return $data;
	}

	private static function hasKeys( array $data, array $required, array $optional = [] ): bool {
		$allowed = array_merge( $required, $optional );
		foreach ( array_keys( $data ) as $key ) {
			if ( !in_array( $key, $allowed, true ) ) {
				return false;
			}
		}
		foreach ( $required as $key ) {
			if ( !array_key_exists( $key, $data ) ) {
				return false;
			}
		}
		return true;
	}

	private static function isHex( mixed $value, int $length ): bool {
		return is_string( $value ) && preg_match( '/\A[0-9a-f]{' . $length . '}\z/', $value ) === 1;
	}

	private static function isValidSolutionTime( mixed $time ): bool {
		return $time === null || (
			( is_int( $time ) || is_float( $time ) ) &&
			is_finite( (float)$time ) &&
			$time >= 0
		);
	}
}
