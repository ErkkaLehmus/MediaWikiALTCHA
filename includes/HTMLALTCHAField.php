<?php

namespace MediaWiki\Extension\ALTCHA;

use MediaWiki\HTMLForm\HTMLFormField;

class HTMLALTCHAField extends HTMLFormField {
	private readonly ?array $challenge;
	private readonly ?string $error;
	private readonly bool $withTelemetry;

	public function __construct( array $params ) {
		$params += [
			'challenge' => null,
			'error' => null,
			'withTelemetry' => false,
		];
		parent::__construct( $params );
		$this->challenge = is_array( $params['challenge'] ) ? $params['challenge'] : null;
		$this->error = is_string( $params['error'] ) ? $params['error'] : null;
		$this->withTelemetry = $params['withTelemetry'] === true;
	}

	public function getInputHTML( $value ) {
		$out = $this->mParent->getOutput();
		$out->addModules( 'ext.altcha' );
		$out->addModuleStyles( 'ext.altcha.styles' );

		return ALTCHA::renderWidget(
			$this->challenge,
			$this->mParent->getLanguage()->getCode(),
			$this->error !== null,
			$this->mName,
			$this->withTelemetry
		);
	}
}
