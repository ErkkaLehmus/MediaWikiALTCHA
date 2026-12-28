<?php

namespace MediaWiki\Extension\ALTCHA;

class VerificationResult {
	public function __construct(
		public readonly bool $verified,
		public readonly string $reason,
		public readonly ?string $challengeSignature = null,
	) {
	}
}
