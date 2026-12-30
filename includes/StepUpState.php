<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;

final class StepUpState {
	public static function publicData( array $state ): array {
		if (
			!isset( $state['questionIndex'], $state['question'], $state['score'] ) ||
			!is_int( $state['questionIndex'] ) ||
			$state['questionIndex'] < 0 ||
			!is_string( $state['question'] ) ||
			( !is_int( $state['score'] ) && !is_float( $state['score'] ) ) ||
			!is_finite( (float)$state['score'] ) ||
			$state['score'] < 0.0 ||
			$state['score'] > 1.0
		) {
			throw new InvalidArgumentException( 'Invalid step-up state' );
		}
		return [
			'questionIndex' => $state['questionIndex'],
			'question' => $state['question'],
			'score' => (float)$state['score'],
		];
	}
}
