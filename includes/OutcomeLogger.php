<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;

final class OutcomeLogger {
	public static function line(
		string $outcome,
		?float $score,
		string $reason = 'ok',
		bool $lowScoreWarning = false
	): string {
		if ( !in_array( $outcome, [ 'passed', 'step-up shown', 'rejected' ], true ) ) {
			throw new InvalidArgumentException( 'Invalid verification outcome' );
		}
		if ( preg_match( '/\A[a-z0-9-]+\z/', $reason ) !== 1 ) {
			throw new InvalidArgumentException( 'Unsafe verification reason' );
		}
		$scoreText = $score === null ? 'na' : number_format( $score, 3, '.', '' );
		$prefix = $lowScoreWarning
			? 'ALTCHA: WARNING: low score, no step-up configured; '
			: 'ALTCHA: verification ';
		return $prefix . 'outcome=' . $outcome . ' score=' . $scoreText . ' reason=' . $reason . "\n";
	}
}
