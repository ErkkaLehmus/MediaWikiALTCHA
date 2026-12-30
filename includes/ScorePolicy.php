<?php

namespace MediaWiki\Extension\ALTCHA;

final class ScorePolicy {
	public static function evaluate(
		float $score,
		float $threshold,
		bool $honeypot,
		bool $hasQuestionBank
	): ScoreDecision {
		if ( $honeypot ) {
			return new ScoreDecision( false, $hasQuestionBank, 'honeypot' );
		}
		if ( $score < $threshold ) {
			if ( $hasQuestionBank ) {
				return new ScoreDecision( false, true, 'low-score' );
			}
			return new ScoreDecision(
				true,
				false,
				'low-score-no-step-up',
				'low score, no step-up configured'
			);
		}
		return new ScoreDecision( true, false, 'ok' );
	}
}
