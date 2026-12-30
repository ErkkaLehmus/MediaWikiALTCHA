<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;
use MediaWiki\Api\ApiBase;
use MediaWiki\Auth\AuthenticationRequest;
use MediaWiki\Config\Config;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ConfirmEdit\Auth\CaptchaAuthenticationRequest;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\Language\RawMessage;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Request\WebRequest;
use RuntimeException;
use Throwable;

class ALTCHA extends SimpleCaptcha {
	protected static $messagePrefix = 'altcha';

	private ?string $error = null;

	public function getCaptcha() {
		try {
			return [ 'challenge' => $this->newChallengeService()->createChallenge() ];
		} catch ( InvalidArgumentException|RuntimeException $e ) {
			$this->error = 'configuration';
			wfDebugLog( 'captcha', 'ALTCHA: challenge configuration failed: ' . $e->getMessage() . "\n" );
		} catch ( Throwable $e ) {
			$this->error = 'challenge';
			wfDebugLog( 'captcha', 'ALTCHA: challenge creation failed: ' . $e->getMessage() . "\n" );
		}
		return [ 'error' => $this->error ];
	}

	public function getFormInformation( $tabIndex = 1, ?OutputPage $out = null ) {
		$captcha = $this->getCaptcha();
		$index = $this->storeCaptcha( $captcha );
		$language = ( $out ?? RequestContext::getMain()->getOutput() )->getLanguage()->getCode();
		$html = self::renderWidget( $captcha['challenge'] ?? null, $language, $this->error !== null );
		if ( !isset( $captcha['challenge'] ) ) {
			return [ 'html' => $html ];
		}

		$html .= Html::element( 'input', [
			'type' => 'hidden',
			'name' => 'wpCaptchaId',
			'id' => 'wpCaptchaId',
			'value' => $index,
		] );

		return [
			'html' => $html,
			'modules' => [ 'ext.altcha' ],
			'modulestyles' => [ 'ext.altcha.styles' ],
		];
	}

	public static function renderWidget(
		?array $challenge,
		string $language,
		bool $hasError = false,
		string $fieldName = 'wpCaptchaWord'
	): string {
		if ( $challenge === null ) {
			return Html::element( 'div', [
				'class' => 'error mw-altcha-error',
				'role' => 'alert',
			], wfMessage( 'altcha-config-error' )->text() );
		}

		try {
			$json = json_encode(
				$challenge,
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
			);
		} catch ( Throwable ) {
			return Html::element( 'div', [
				'class' => 'error mw-altcha-error',
				'role' => 'alert',
			], wfMessage( 'altcha-config-error' )->text() );
		}

		$widget = Html::element( 'altcha-widget', [
			'id' => 'mw-altcha-widget',
			'class' => [ 'mw-altcha-widget' => true, 'mw-confirmedit-captcha-fail' => $hasError ],
			'challenge' => $json,
			'name' => $fieldName,
			'auto' => 'onload',
			'language' => self::normalizeLanguage( $language ),
		] );
		$noscript = Html::element( 'noscript', [], wfMessage( 'altcha-noscript' )->text() );

		return Html::rawElement( 'div', [ 'class' => 'mw-altcha-container' ], $widget . $noscript );
	}

	protected function getCaptchaParamsFromRequest( WebRequest $request ) {
		$index = $request->getVal(
			'wpCaptchaId',
			$request->getVal( 'captchaId', $request->getVal( 'captchaid' ) )
		);
		$word = $request->getVal(
			'wpCaptchaWord',
			$request->getVal(
				'altcha',
				$request->getVal( 'captchaWord', $request->getVal( 'captchaword' ) )
			)
		);
		return [ $index, $word ];
	}

	protected function keyMatch( $answer, $info ) {
		try {
			$service = $this->newChallengeService();
		} catch ( Throwable $e ) {
			$this->error = 'configuration';
			wfDebugLog( 'captcha', 'ALTCHA: verification configuration failed: ' . $e->getMessage() . "\n" );
			return false;
		}

		$expectedChallenge = $info['challenge'] ?? null;
		if ( !is_array( $expectedChallenge ) ) {
			$this->error = 'challenge-mismatch';
			wfDebugLog( 'captcha', "ALTCHA: verification failed: challenge-mismatch\n" );
			return false;
		}

		$result = $service->verify( $answer, $expectedChallenge );
		if ( !$result->verified ) {
			$this->error = $result->reason;
			wfDebugLog( 'captcha', 'ALTCHA: verification failed: ' . $result->reason . "\n" );
			return false;
		}

		$this->error = null;
		return true;
	}

	protected function addCaptchaAPI( &$resultArr ) {
		$captcha = $this->getCaptcha();
		$index = $this->storeCaptcha( $captcha );
		$resultArr['captcha'] = $this->describeCaptchaType( $this->action );
		$resultArr['captcha']['id'] = $index;
		if ( isset( $captcha['challenge'] ) ) {
			$resultArr['captcha']['challenge'] = $captcha['challenge'];
		} else {
			$resultArr['captcha']['error'] = $this->error;
		}
	}

	public function describeCaptchaType( ?string $action = null ) {
		return [
			'type' => 'altcha',
			'mime' => 'application/json',
		];
	}

	public function getCaptchaInfo( $captchaData, $id ) {
		if ( !isset( $captchaData['challenge'] ) || !is_array( $captchaData['challenge'] ) ) {
			return '';
		}
		return json_encode( $captchaData['challenge'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ?: '';
	}

	public function getMessage( $action ) {
		$message = parent::getMessage( $action );
		if ( $this->error !== null ) {
			return new RawMessage( '<div class="error">$1</div>', [ $message ] );
		}
		return $message;
	}

	public function getError() {
		return $this->error;
	}

	public function apiGetAllowedParams( ApiBase $module, &$params, $flags ) {
		parent::apiGetAllowedParams( $module, $params, $flags );
		if ( $flags && $this->isAPICaptchaModule( $module ) ) {
			$params['altcha'] = [
				ApiBase::PARAM_HELP_MSG => 'altcha-apihelp-param-altcha',
			];
		}
		return true;
	}

	public function onAuthChangeFormFields(
		array $requests, array $fieldInfo, array &$formDescriptor, $action
	) {
		$request = AuthenticationRequest::getRequestByClass(
			$requests,
			CaptchaAuthenticationRequest::class,
			true
		);
		if ( !$request ) {
			return;
		}

		$captchaData = is_array( $request->captchaData ) ? $request->captchaData : [];
		unset( $formDescriptor['captchaInfo'] );
		$formDescriptor['captchaWord'] = [
			'class' => HTMLALTCHAField::class,
			'challenge' => $captchaData['challenge'] ?? null,
			'error' => $this->error,
			'label-message' => $this->getMessage( $request->getAction() ),
			'help-message' => 'altcha-help',
			'required' => true,
		] + $formDescriptor['captchaWord'];
	}

	private function newChallengeService(): ChallengeService {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$secret = $config->get( 'ALTCHASecret' );
		if ( !is_string( $secret ) ) {
			throw new InvalidArgumentException( 'ALTCHASecret must be a string' );
		}
		if ( $secret === '' ) {
			throw new RuntimeException( 'missing-secret' );
		}

		$service = new ChallengeService(
			$secret,
			self::getIntegerConfig( $config, 'ALTCHAExpiry' ),
			self::getIntegerConfig( $config, 'ALTCHACost' ),
			self::getIntegerConfig( $config, 'ALTCHAMinCounter' ),
			self::getIntegerConfig( $config, 'ALTCHAMaxCounter' ),
			self::getIntegerConfig( $config, 'ALTCHAMaxPayloadLength' ),
		);
		return $service;
	}

	private static function getIntegerConfig( Config $config, string $name ): int {
		$value = $config->get( $name );
		if ( !is_int( $value ) ) {
			throw new InvalidArgumentException( $name . ' must be an integer' );
		}
		return $value;
	}

	private static function normalizeLanguage( string $language ): string {
		$language = strtolower( str_replace( '_', '-', $language ) );
		if ( preg_match( '/\A[a-z]{2,3}(?:-[a-z0-9]{2,8})*\z/', $language ) !== 1 ) {
			return 'en';
		}
		return $language;
	}
}
