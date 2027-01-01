<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;
use JsonException;

final class TelemetryService {
	private const MAX_COUNT = 1000000;
	private const MAX_TIME_MS = 3600000;

	public function __construct( private readonly int $maxBytes = 1024 ) {
		if ( $this->maxBytes < 256 ) {
			throw new InvalidArgumentException( 'Telemetry size limit is too small' );
		}
	}

	public function verify( mixed $raw, array $expectedChallenge, mixed $captchaId ): TelemetryResult {
		if ( !is_string( $raw ) || trim( $raw ) === '' ) {
			return new TelemetryResult( false, 'missing-telemetry' );
		}
		if ( strlen( $raw ) > $this->maxBytes ) {
			return new TelemetryResult( false, 'telemetry-oversized' );
		}

		try {
			$data = json_decode( $raw, true, 8, JSON_THROW_ON_ERROR );
		} catch ( JsonException ) {
			return new TelemetryResult( false, 'invalid-telemetry' );
		}

		if ( !$this->hasValidStructure( $data ) ) {
			return new TelemetryResult( false, 'invalid-telemetry' );
		}

		$expectedSignature = $expectedChallenge['signature'] ?? null;
		if (
			!is_string( $captchaId ) ||
			!is_string( $expectedSignature ) ||
			!hash_equals( $captchaId, $data['id'] ) ||
			!hash_equals( $expectedSignature, $data['challenge'] )
		) {
			return new TelemetryResult( false, 'telemetry-mismatch' );
		}

		return new TelemetryResult(
			true,
			'ok',
			BehavioralScore::compute( $data ),
			$data['honeypot'] === 1
		);
	}

	private function hasValidStructure( mixed $data ): bool {
		if ( !is_array( $data ) || array_is_list( $data ) ) {
			return false;
		}
		$required = [ 'v', 'id', 'challenge', 'render', 'solve', 'mouse', 'focus', 'key', 'honeypot' ];
		$keys = array_keys( $data );
		sort( $keys );
		sort( $required );
		if ( $keys !== $required ) {
			return false;
		}

		if ( $data['v'] !== 1 || !is_string( $data['id'] ) || $data['id'] === '' || strlen( $data['id'] ) > 64 ) {
			return false;
		}
		if (
			!is_string( $data['challenge'] ) ||
			preg_match( '/\A[0-9a-f]{64}\z/', $data['challenge'] ) !== 1
		) {
			return false;
		}
		foreach ( [ 'render', 'solve' ] as $field ) {
			if ( !is_int( $data[$field] ) || $data[$field] < 0 || $data[$field] > self::MAX_TIME_MS ) {
				return false;
			}
		}
		foreach ( [ 'mouse', 'focus', 'key' ] as $field ) {
			if ( !is_int( $data[$field] ) || $data[$field] < 0 || $data[$field] > self::MAX_COUNT ) {
				return false;
			}
		}
		return is_int( $data['honeypot'] ) && ( $data['honeypot'] === 0 || $data['honeypot'] === 1 );
	}
}
