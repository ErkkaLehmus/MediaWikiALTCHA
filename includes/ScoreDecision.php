<?php

namespace MediaWiki\Extension\ALTCHA;

final class ScoreDecision {
	public function __construct(
		public readonly bool $passed,
		public readonly bool $stepUp,
		public readonly string $reason,
		public readonly ?string $warning = null,
	) {
	}
}
