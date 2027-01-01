<?php

namespace MediaWiki\Extension\ALTCHA;

final class BehavioralScore {
	public static function compute( array $telemetry ): float {
		if ( $telemetry['honeypot'] === 1 ) {
			return 0.0;
		}

		$score = 1.0;
		if ( $telemetry['render'] < 250 ) {
			$score -= 0.5;
		} elseif ( $telemetry['render'] < 1000 ) {
			$score -= 0.25;
		}

		if ( $telemetry['solve'] < 100 ) {
			$score -= 0.3;
		} elseif ( $telemetry['solve'] < 500 ) {
			$score -= 0.15;
		}

		if ( $telemetry['mouse'] + $telemetry['key'] === 0 ) {
			$score -= $telemetry['focus'] === 0 ? 0.35 : 0.15;
		}

		return round( max( 0.0, min( 1.0, $score ) ), 3 );
	}
}
