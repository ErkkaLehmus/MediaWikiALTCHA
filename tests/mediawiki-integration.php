<?php

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ALTCHA\ALTCHA as ALTCHACaptcha;
use MediaWiki\Extension\ALTCHA\ChallengeService;
use MediaWiki\Extension\ALTCHA\HTMLALTCHAField;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\User\User;

$IP = getenv( 'MW_INSTALL_PATH' );
if ( $IP === false || $IP === '' ) {
	$IP = dirname( __DIR__, 3 );
}
require_once "$IP/maintenance/Maintenance.php";

class ALTCHAIntegrationMaintenance extends Maintenance {
	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'ALTCHA' );
		$this->addDescription( 'Run ALTCHA integration checks against the bootstrapped wiki' );
	}

	public function execute() {
		$config = $this->getServiceContainer()->getMainConfig();
		$this->assertTrue(
			$config->get( 'CaptchaClass' ) === ALTCHACaptcha::class,
			'ConfirmEdit is not configured to use ALTCHA'
		);
		$this->assertTrue(
			$this->getServiceContainer()->getResourceLoader()->getModule( 'ext.altcha' ) !== null,
			'ext.altcha is not registered'
		);
		$this->assertTrue(
			!wfMessage( 'altcha-createaccount' )->inLanguage( 'fi' )->isDisabled(),
			'Finnish messages are not registered'
		);
		$this->output( "PASS: extension, ResourceLoader, and i18n registration\n" );

		$captcha = $this->newCaptcha();
		$form = $captcha->getFormInformation( 1, RequestContext::getMain()->getOutput() );
		$html = $form['html'] ?? '';
		$this->assertTrue( str_contains( $html, '<altcha-widget' ), 'Widget HTML was not rendered' );
		$this->assertTrue( str_contains( $html, 'name="wpCaptchaWord"' ), 'Payload field is missing' );
		$this->assertTrue( str_contains( $html, 'name="wpCaptchaId"' ), 'Captcha ID field is missing' );
		$this->assertTrue( str_contains( $html, 'challenge=' ), 'Challenge attribute is missing' );
		$this->assertTrue(
			( $form['modules'] ?? [] ) === [ 'ext.altcha' ],
			'Widget ResourceLoader module is missing from form information'
		);
		$this->output( "PASS: edit form rendering\n" );

		$captcha = $this->newCaptcha();
		$request = $captcha->createAuthenticationRequest();
		$fieldInfo = $request->getFieldInfo();
		$descriptor = [
			'captchaWord' => [],
			'captchaInfo' => [],
		];
		$captcha->onAuthChangeFormFields( [ $request ], $fieldInfo, $descriptor, 'create' );
		$this->assertTrue(
			( $descriptor['captchaWord']['class'] ?? null ) === HTMLALTCHAField::class,
			'AuthManager field class is incorrect'
		);
		$this->assertTrue(
			is_array( $descriptor['captchaWord']['challenge'] ?? null ),
			'AuthManager challenge is missing'
		);
		$authHtml = ALTCHACaptcha::renderWidget(
			$descriptor['captchaWord']['challenge'],
			'en',
			false,
			'captchaWord'
		);
		$this->assertTrue(
			str_contains( $authHtml, 'name="captchaWord"' ),
			'AuthManager payload field name is incorrect'
		);
		$this->output( "PASS: AuthManager form descriptor\n" );

		$captcha = $this->newCaptcha();
		$challenge = $captcha->getCaptcha();
		$id = $captcha->storeCaptcha( $challenge );
		$payload = $this->solve( $challenge['challenge'] );
		$this->assertTrue(
			$captcha->passCaptchaLimited( $id, $payload, new User() ),
			'Valid payload was rejected: ' . ( $captcha->getError() ?? 'unknown' )
		);
		$this->assertFalse(
			$this->newCaptcha()->passCaptchaLimited( $id, $payload, new User() ),
			'Replayed captcha ID was accepted'
		);
		$this->output( "PASS: valid verification and replay rejection\n" );

		$captcha = $this->newCaptcha();
		$challenge = $captcha->getCaptcha();
		$id = $captcha->storeCaptcha( $challenge );
		$data = $this->decode( $this->solve( $challenge['challenge'] ) );
		$data['solution']['derivedKey'] = str_repeat( '0', 64 );
		$this->assertFalse(
			$this->newCaptcha()->passCaptchaLimited( $id, $this->encode( $data ), new User() ),
			'Tampered solution was accepted'
		);
		$this->output( "PASS: tampered solution rejection\n" );

		$service = new ChallengeService(
			$config->get( 'ALTCHASecret' ),
			300,
			2,
			1,
			3
		);
		$expired = $service->createChallenge( time() - 1 );
		$captcha = $this->newCaptcha();
		$id = $captcha->storeCaptcha( [ 'challenge' => $expired ] );
		$payload = $this->solve( $expired );
		$verificationCaptcha = $this->newCaptcha();
		$this->assertFalse(
			$verificationCaptcha->passCaptchaLimited( $id, $payload, new User() ),
			'Expired challenge was accepted'
		);
		$this->assertTrue(
			$verificationCaptcha->getError() === 'expired',
			'Expired challenge did not fail for the expected reason'
		);
		$this->output( "PASS: expired challenge rejection\n" );

		$captcha = $this->newCaptcha();
		$first = $captcha->getCaptcha();
		$firstId = $captcha->storeCaptcha( $first );
		$second = $captcha->getCaptcha();
		$secondId = $captcha->storeCaptcha( $second );
		$this->assertFalse(
			$this->newCaptcha()->passCaptchaLimited(
				$secondId,
				$this->solve( $first['challenge'] ),
				new User()
			),
			'Payload was accepted for a different captcha ID'
		);
		$this->assertTrue( $firstId !== $secondId, 'Challenge IDs are not unique' );
		$this->output( "PASS: challenge/session binding\n" );
	}

	private function newCaptcha(): ALTCHACaptcha {
		$captcha = new ALTCHACaptcha();
		$captcha->setAction( 'edit' );
		$captcha->setTrigger( 'ALTCHA integration test' );
		return $captcha;
	}

	private function solve( array $challengeData ): string {
		$secret = $this->getServiceContainer()->getMainConfig()->get( 'ALTCHASecret' );
		$altcha = new Altcha( hmacSignatureSecret: $secret );
		$challenge = Challenge::fromArray( $challengeData );
		$solution = $altcha->solveChallenge( new SolveChallengeOptions(
			algorithm: new Pbkdf2(),
			challenge: $challenge,
			timeout: 10.0,
		) );
		$this->assertTrue( $solution !== null, 'Test challenge could not be solved' );
		return ( new Payload( $challenge, $solution ) )->toBase64();
	}

	private function decode( string $payload ): array {
		return json_decode( base64_decode( $payload, true ), true, 16, JSON_THROW_ON_ERROR );
	}

	private function encode( array $payload ): string {
		return base64_encode( json_encode( $payload, JSON_THROW_ON_ERROR ) );
	}

	private function assertTrue( bool $condition, string $message ): void {
		if ( !$condition ) {
			throw new RuntimeException( $message );
		}
	}

	private function assertFalse( bool $condition, string $message ): void {
		$this->assertTrue( !$condition, $message );
	}
}

$maintClass = ALTCHAIntegrationMaintenance::class;
require_once RUN_MAINTENANCE_IF_MAIN;
