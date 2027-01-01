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
	private ?array $stepUp = null;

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

	protected function passCaptcha( $index, $word, $user ) {
		if ( $this->isCaptchaSolved() !== null ) {
			return (bool)$this->isCaptchaSolved();
		}
		if ( !is_string( $index ) || $index === '' ) {
			$this->log( 'new captcha session' );
			return $this->rejectVerification( 'challenge-mismatch' );
		}

		$info = $this->retrieveCaptcha( $index );
		if ( !is_array( $info ) || $info === [] ) {
			$this->log( 'new captcha session' );
			return $this->rejectVerification( 'challenge-mismatch' );
		}

		if ( $this->keyMatch( $word, $info ) ) {
			$this->log( 'passed' );
			$this->clearCaptcha( $index );
			$this->setCaptchaSolved( true );
			$this->stepUp = null;
			return true;
		}

		if (
			$this->stepUp !== null &&
			isset( $this->stepUp['index'] ) &&
			is_string( $this->stepUp['index'] ) &&
			hash_equals( $index, $this->stepUp['index'] )
		) {
			$this->storeCaptcha( $this->stepUp );
			$this->log( 'step-up required' );
			return false;
		}

		$this->clearCaptcha( $index );
		$this->log( 'bad form input' );
		$this->setCaptchaSolved( false );
		return false;
	}

	protected function keyMatch( $answer, $info ) {
		if ( ( $info['stage'] ?? null ) === 'step-up' ) {
			return $this->verifyStepUpAnswer( $answer, $info );
		}
		$this->stepUp = null;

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
			$questionBank = $this->newQuestionBank();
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
			$questionBank !== null
		);
		if ( $decision->stepUp ) {
			$question = $questionBank->randomQuestion();
			$this->stepUp = [
				'stage' => 'step-up',
				'index' => $this->captchaId,
				'challenge' => $expectedChallenge,
				'questionIndex' => $question['index'],
				'question' => $question['q'],
				'score' => $telemetry->score,
			];
			$this->error = 'step-up';
			$this->logOutcome( 'step-up shown', $telemetry->score, $decision->reason );
			return false;
		}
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

	private function verifyStepUpAnswer( $answer, array $info ): bool {
		$score = isset( $info['score'] ) && ( is_int( $info['score'] ) || is_float( $info['score'] ) ) && is_finite( (float)$info['score'] )
			? (float)$info['score']
			: null;
		try {
			if ( !$this->isValidStepUpInfo( $info ) ) {
				$this->stepUp = null;
				return $this->rejectVerification( 'step-up-mismatch', $score );
			}
			$questionBank = $this->newQuestionBank();
			if ( $questionBank === null ) {
				$this->stepUp = null;
				return $this->rejectVerification( 'step-up-configuration', $score );
			}
			$questionIndex = $info['questionIndex'];
			if ( !hash_equals( $questionBank->questionText( $questionIndex ), $info['question'] ) ) {
				$this->stepUp = null;
				return $this->rejectVerification( 'step-up-mismatch', $score );
			}
		} catch ( Throwable ) {
			$this->stepUp = null;
			return $this->rejectVerification( 'step-up-configuration', $score );
		}

		$this->stepUp = $info;
		try {
			$budget = $this->newStepUpBudget();
			$ip = RequestContext::getMain()->getRequest()->getIP();
			if ( $budget->isOverBudget( $ip ) ) {
				$this->stepUp = null;
				return $this->rejectVerification( 'step-up-budget', $score );
			}
			$valid = $budget->attempt(
				$ip,
				static fn (): bool => $questionBank->verify( $questionIndex, $answer )
			);
		} catch ( Throwable ) {
			$this->stepUp = null;
			return $this->rejectVerification( 'step-up-budget', $score );
		}

		if ( $valid ) {
			$this->stepUp = null;
			$this->error = null;
			$this->logOutcome( 'passed', $score, 'step-up-passed' );
			return true;
		}
		$this->error = 'step-up-invalid';
		$this->logOutcome( 'rejected', $score, 'step-up-invalid' );
		return false;
	}

	private function isValidStepUpInfo( array $info ): bool {
		$keys = array_keys( $info );
		sort( $keys );
		$expected = [ 'stage', 'index', 'challenge', 'questionIndex', 'question', 'score' ];
		sort( $expected );
		if (
			$keys !== $expected ||
			( $info['stage'] ?? null ) !== 'step-up' ||
			!isset( $info['index'] ) ||
			!is_string( $info['index'] ) ||
			$this->captchaId === null ||
			!hash_equals( $this->captchaId, $info['index'] ) ||
			!isset( $info['questionIndex'] ) ||
			!is_int( $info['questionIndex'] ) ||
			$info['questionIndex'] < 0 ||
			!isset( $info['question'] ) ||
			!is_string( $info['question'] ) ||
			trim( $info['question'] ) === '' ||
			preg_match( '//u', $info['question'] ) !== 1 ||
			!isset( $info['score'] ) ||
			( !is_int( $info['score'] ) && !is_float( $info['score'] ) ) ||
			!is_finite( (float)$info['score'] ) ||
			$info['score'] < 0.0 ||
			$info['score'] > 1.0 ||
			!isset( $info['challenge'] ) ||
			!is_array( $info['challenge'] )
		) {
			return false;
		}
		$expiresAt = $info['challenge']['parameters']['expiresAt'] ?? null;
		if ( !is_int( $expiresAt ) || $expiresAt < time() ) {
			return false;
		}
		return $this->newChallengeService()->verifyChallengeSignature( $info['challenge'] );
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
		$message = match ( $this->error ) {
			'step-up' => wfMessage( 'altcha-step-up-message' ),
			'step-up-invalid' => wfMessage( 'altcha-step-up-invalid' ),
			'step-up-budget' => wfMessage( 'altcha-step-up-budget' ),
			default => parent::getMessage( $action ),
		};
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
		if ( $this->stepUp !== null ) {
			try {
				$publicStepUp = StepUpState::publicData( $this->stepUp );
			} catch ( Throwable ) {
				$this->stepUp = null;
				$this->logOutcome( 'rejected', null, 'step-up-mismatch' );
				$publicStepUp = null;
			}
			if ( $publicStepUp !== null ) {
				$formDescriptor['captchaId']['default'] = $this->stepUp['index'];
				$formDescriptor['captchaWord'] = [
					'class' => HTMLALTCHAField::class,
					'stepUp' => $publicStepUp,
					'error' => $this->error,
					'label-message' => 'altcha-step-up-answer',
					'help-message' => 'altcha-step-up-help',
					'required' => true,
				] + $formDescriptor['captchaWord'];
				return;
			}
		}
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

	private function newQuestionBank(): ?QuestionBank {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$questions = $config->get( 'ALTCHAQuestions' );
		if ( !is_array( $questions ) ) {
			throw new InvalidArgumentException( 'ALTCHAQuestions must be an array' );
		}
		return $questions === [] ? null : new QuestionBank( $questions );
	}

	private function newStepUpBudget(): StepUpBudget {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$maxAttempts = self::getIntegerConfig( $config, 'ALTCHAStepUpMaxAttempts' );
		if ( $maxAttempts < 1 || $maxAttempts > 100 ) {
			throw new InvalidArgumentException( 'ALTCHAStepUpMaxAttempts must be between 1 and 100' );
		}
		return new StepUpBudget(
			MediaWikiServices::getInstance()->getMainObjectStash(),
			$maxAttempts,
			3600
		);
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
