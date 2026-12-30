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
use MediaWiki\User\User;
use RuntimeException;
use Throwable;

class ALTCHA extends SimpleCaptcha {
	protected static $messagePrefix = 'altcha';

	private ?string $error = null;
	private mixed $telemetry = null;
	private ?string $captchaId = null;

	public function getCaptcha() {
		try {
			return [ 'challenge' => $this->newChallengeService()->createChallenge() ];
		} catch ( InvalidArgumentException|RuntimeException $e ) {
			$this->error = 'configuration';
			wfDebugLog( 'captcha', "ALTCHA: challenge configuration failed: configuration\n" );
		} catch ( Throwable $e ) {
			$this->error = 'challenge';
			wfDebugLog( 'captcha', "ALTCHA: challenge creation failed: challenge\n" );
		}
		return [ 'error' => $this->error ];
	}

	public function getFormInformation( $tabIndex = 1, ?OutputPage $out = null ) {
		$captcha = $this->getCaptcha();
		$index = $this->storeCaptcha( $captcha );
		$language = ( $out ?? RequestContext::getMain()->getOutput() )->getLanguage()->getCode();
		$html = self::renderWidget(
			$captcha['challenge'] ?? null,
			$language,
			$this->error !== null,
			'wpCaptchaWord',
			$this->action === 'createaccount'
		);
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
		string $fieldName = 'wpCaptchaWord',
		bool $withTelemetry = false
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
		$telemetry = '';
		if ( $withTelemetry ) {
			$telemetry = Html::element( 'input', [
				'type' => 'hidden',
				'name' => 'altchaTelemetry',
				'value' => '',
			] ) . Html::element( 'input', [
				'type' => 'text',
				'name' => 'altcha_website',
				'class' => 'altcha-honeypot',
				'tabindex' => '-1',
				'autocomplete' => 'off',
				'aria-hidden' => 'true',
			] );
		}

		return Html::rawElement( 'div', [ 'class' => 'mw-altcha-container' ], $widget . $noscript . $telemetry );
	}

	public function passCaptchaLimited( $index, $word, User $user ) {
		$this->captureTelemetry( RequestContext::getMain()->getRequest(), $index );
		return parent::passCaptchaLimited( $index, $word, $user );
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
		$this->captureTelemetry( $request, $index );
		return [ $index, $word ];
	}

	protected function keyMatch( $answer, $info ) {
		try {
			$service = $this->newChallengeService();
		} catch ( Throwable ) {
			return $this->rejectVerification( 'configuration' );
		}

		$expectedChallenge = $info['challenge'] ?? null;
		if ( !is_array( $expectedChallenge ) ) {
			return $this->rejectVerification( 'challenge-mismatch' );
		}

		$result = $service->verify( $answer, $expectedChallenge );
		if ( !$result->verified ) {
			return $this->rejectVerification( $result->reason );
		}

		if ( $this->action !== 'createaccount' ) {
			$this->error = null;
			$this->logOutcome( 'passed', null, 'pow-only' );
			return true;
		}

		try {
			$threshold = $this->getScoreThreshold();
			$telemetryService = $this->newTelemetryService();
		} catch ( Throwable ) {
			return $this->rejectVerification( 'configuration' );
		}

		$telemetry = $telemetryService->verify(
			$this->telemetry,
			$expectedChallenge,
			$this->captchaId
		);
		if ( !$telemetry->valid ) {
			return $this->rejectVerification( $telemetry->reason );
		}

		$decision = ScorePolicy::evaluate(
			$telemetry->score,
			$threshold,
			$telemetry->honeypot,
			false
		);
		if ( $decision->passed ) {
			$this->error = null;
			$this->logOutcome(
				'passed',
				$telemetry->score,
				$decision->reason,
				$decision->warning !== null
			);
			return true;
		}
		return $this->rejectVerification( $decision->reason, $telemetry->score );
	}

	private function rejectVerification( string $reason, ?float $score = null ): bool {
		$this->error = $reason;
		$this->logOutcome( 'rejected', $score, $reason );
		return false;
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
			'withTelemetry' => $request->getAction() === 'createaccount',
			'label-message' => $this->getMessage( $request->getAction() ),
			'help-message' => 'altcha-help',
			'required' => true,
		] + $formDescriptor['captchaWord'];
	}

	private function captureTelemetry( WebRequest $request, mixed $index ): void {
		$this->captchaId = is_string( $index ) ? $index : null;
		$this->telemetry = $request->getVal( 'altchaTelemetry' );
	}

	private function logOutcome(
		string $outcome,
		?float $score,
		string $reason,
		bool $lowScoreWarning = false
	): void {
		wfDebugLog(
			'captcha',
			OutcomeLogger::line( $outcome, $score, $reason, $lowScoreWarning )
		);
	}

	private function newTelemetryService(): TelemetryService {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$maxPayload = self::getIntegerConfig( $config, 'ALTCHAMaxPayloadLength' );
		return new TelemetryService( min( 1024, $maxPayload ) );
	}

	private function getScoreThreshold(): float {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$value = $config->get( 'ALTCHAScoreThreshold' );
		if (
			( !is_int( $value ) && !is_float( $value ) ) ||
			!is_finite( (float)$value ) ||
			$value < 0.0 ||
			$value > 1.0
		) {
			throw new InvalidArgumentException( 'ALTCHAScoreThreshold must be between 0.0 and 1.0' );
		}
		return (float)$value;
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
