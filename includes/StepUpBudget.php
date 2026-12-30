<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;
use RuntimeException;

final class StepUpBudget {
	public function __construct(
		private readonly object $stash,
		private readonly int $maxAttempts = 5,
		private readonly int $window = 3600,
	) {
		if ( $this->maxAttempts < 1 || $this->window < 1 ) {
			throw new InvalidArgumentException( 'Invalid step-up budget' );
		}
	}

	public function isOverBudget( string $ip ): bool {
		return (int)$this->stash->get( $this->key( $ip ) ) >= $this->maxAttempts;
	}

	public function attempt( string $ip, callable $answerVerifier ): bool {
		if ( $this->isOverBudget( $ip ) ) {
			return false;
		}
		if ( $answerVerifier() ) {
			return true;
		}
		$this->stash->incrWithInit( $this->key( $ip ), $this->window );
		return false;
	}

	private function key( string $ip ): string {
		if ( $ip === '' ) {
			throw new RuntimeException( 'Cannot apply step-up budget without an IP address' );
		}
		return $this->stash->makeGlobalKey( 'altcha', 'step-up', hash( 'sha256', $ip ) );
	}
}
