<?php

namespace MediaWiki\Extension\ALTCHA;

final class TelemetryResult {
	public function __construct(
		public readonly bool $valid,
		public readonly string $reason,
		public readonly float $score = 0.0,
		public readonly bool $honeypot = false,
	) {
	}
}
