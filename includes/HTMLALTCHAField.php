<?php

namespace MediaWiki\Extension\ALTCHA;

use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLFormField;

class HTMLALTCHAField extends HTMLFormField {
	private readonly ?array $challenge;
	private readonly ?string $error;
	private readonly bool $withTelemetry;
	private readonly ?array $stepUp;

	public function __construct( array $params ) {
		$params += [
			'challenge' => null,
			'error' => null,
			'withTelemetry' => false,
			'stepUp' => null,
		];
		parent::__construct( $params );
		$this->challenge = is_array( $params['challenge'] ) ? $params['challenge'] : null;
		$this->error = is_string( $params['error'] ) ? $params['error'] : null;
		$this->withTelemetry = $params['withTelemetry'] === true;
		$this->stepUp = is_array( $params['stepUp'] ) ? StepUpState::publicData( $params['stepUp'] ) : null;
	}

	public function getInputHTML( $value ) {
		$out = $this->mParent->getOutput();
		if ( $this->stepUp !== null ) {
			$out->addModuleStyles( 'ext.altcha.styles' );
			$questionId = $this->mID . '-question';
			return Html::rawElement( 'div', [ 'class' => 'mw-altcha-step-up' ],
				Html::element( 'p', [ 'id' => $questionId ], $this->stepUp['question'] ) .
				Html::element( 'input', [
					'type' => 'text',
					'name' => $this->mName,
					'id' => $this->mID,
					'required' => 'required',
					'autocomplete' => 'off',
					'aria-describedby' => $questionId,
				] )
			);
		}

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
