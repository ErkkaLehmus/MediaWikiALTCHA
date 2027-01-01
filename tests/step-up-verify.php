<?php

require __DIR__ . '/bootstrap.php';

use MediaWiki\Extension\ALTCHA\ChallengeService;
use MediaWiki\Extension\ALTCHA\QuestionBank;
use MediaWiki\Extension\ALTCHA\StepUpBudget;
use MediaWiki\Extension\ALTCHA\StepUpState;

$tests = 0;
$failures = 0;

function stepUpCheck( bool $condition, string $message ): void {
	if ( !$condition ) {
		throw new RuntimeException( $message );
	}
}

function stepUpTest( string $name, callable $callback ): void {
	global $tests, $failures;
	$tests++;
	try {
		$callback();
		echo "PASS: $name\n";
	} catch ( Throwable $e ) {
		$failures++;
		echo "FAIL: $name: {$e->getMessage()}\n";
	}
}

final class FakeStepUpStash {
	public array $values = [];
	public array $windows = [];

	public function makeGlobalKey( ...$parts ): string {
		return implode( ':', $parts );
	}

	public function get( $key ) {
		return $this->values[$key] ?? false;
	}

	public function incrWithInit( $key, $exptime ) {
		$this->values[$key] = (int)( $this->values[$key] ?? 0 ) + 1;
		$this->windows[$key] = $exptime;
		return $this->values[$key];
	}
}

stepUpTest( 'exact, trimmed, and case-insensitive answers pass', static function (): void {
	$bank = new QuestionBank( [
		[ 'q' => 'Capital of Finland?', 'a' => [ 'Helsinki', 'Helsingfors' ] ],
	] );
	stepUpCheck( $bank->verify( 0, 'Helsinki' ), 'Exact answer was rejected' );
	stepUpCheck( $bank->verify( 0, '  helsinki  ' ), 'Trimmed case-insensitive answer was rejected' );
	stepUpCheck( $bank->verify( 0, 'HELSINGFORS' ), 'Alternative answer was rejected' );
	stepUpCheck( !$bank->verify( 0, 'Helsinki!' ), 'Wrong answer was accepted' );
	stepUpCheck( !$bank->verify( 0, '' ), 'Empty answer was accepted' );
	stepUpCheck( !$bank->verify( 9, 'Helsinki' ), 'Unknown question index was accepted' );
} );

stepUpTest( 'Unicode case folding preserves diacritics', static function (): void {
	$bank = new QuestionBank( [
		[ 'q' => 'Language', 'a' => [ 'Äidinkieli', 'Été' ] ],
	] );
	stepUpCheck( $bank->verify( 0, 'äidinkieli' ), 'Unicode uppercase answer was rejected' );
	stepUpCheck( $bank->verify( 0, 'ÄIDINKIELI' ), 'Unicode lowercase answer was rejected' );
	stepUpCheck( $bank->verify( 0, 'été' ), 'Accented answer was rejected' );
	stepUpCheck( !$bank->verify( 0, 'aidinkieli' ), 'Diacritics were incorrectly removed' );
	stepUpCheck( !$bank->verify( 0, 'ete' ), 'Accent-insensitive answer was accepted' );
} );

stepUpTest( 'public question output never contains answers', static function (): void {
	$bank = new QuestionBank( [
		[ 'q' => 'Public question', 'a' => [ 'Secret answer one', 'Secret answer two' ] ],
	] );
	foreach ( [ $bank->publicQuestion( 0 ), $bank->randomQuestion() ] as $public ) {
		$json = json_encode( $public, JSON_THROW_ON_ERROR );
		stepUpCheck( array_keys( $public ) === [ 'index', 'q' ], 'Unexpected public question fields' );
		stepUpCheck( !str_contains( $json, 'Secret answer' ), 'An answer leaked into public output' );
	}
	$state = StepUpState::publicData( [
		'questionIndex' => 0,
		'question' => 'Public question',
		'score' => 0.1,
		'challenge' => [ 'private' => true ],
		'answers' => [ 'Secret answer one' ],
	] );
	$json = json_encode( $state, JSON_THROW_ON_ERROR );
	stepUpCheck( array_keys( $state ) === [ 'questionIndex', 'question', 'score' ], 'Step-up state leaked extra fields' );
	stepUpCheck( !str_contains( $json, 'Secret answer' ) && !str_contains( $json, 'private' ), 'Server-side state leaked into public output' );
} );

stepUpTest( 'invalid question banks are rejected', static function (): void {
	foreach ( [
		[],
		[ [ 'q' => 'Missing answers' ] ],
		[ [ 'q' => 'Empty answers', 'a' => [] ] ],
		[ [ 'q' => '', 'a' => [ 'answer' ] ] ],
		[ [ 'q' => 'Bad answer', 'a' => [ '' ] ] ],
	] as $questions ) {
		try {
			new QuestionBank( $questions );
			throw new RuntimeException( 'Invalid question bank was accepted' );
		} catch ( InvalidArgumentException ) {
		}
	}
} );

stepUpTest( 'step-up challenge signatures are verified', static function (): void {
	$service = new ChallengeService( 'step-up-test-key', 300, 2, 1, 3 );
	$challenge = $service->createChallenge();
	stepUpCheck( $service->verifyChallengeSignature( $challenge ), 'Valid challenge signature was rejected' );
	$challenge['parameters']['nonce'] = str_repeat( '0', 32 );
	stepUpCheck( !$service->verifyChallengeSignature( $challenge ), 'Tampered challenge signature was accepted' );
} );

stepUpTest( 'over-budget IP fails closed before answer verification', static function (): void {
	$stash = new FakeStepUpStash();
	$budget = new StepUpBudget( $stash, 2, 3600 );
	$ip = '192.0.2.10';
	stepUpCheck( !$budget->attempt( $ip, static fn (): bool => false ), 'First wrong answer did not fail' );
	stepUpCheck( !$budget->isOverBudget( $ip ), 'Budget expired after one failure' );
	stepUpCheck( !$budget->attempt( $ip, static fn (): bool => false ), 'Second wrong answer did not fail' );
	stepUpCheck( $budget->isOverBudget( $ip ), 'Budget was not exhausted' );
	$called = false;
	$result = $budget->attempt( $ip, static function () use ( &$called ): bool {
		$called = true;
		return true;
	} );
	stepUpCheck( !$result && !$called, 'Over-budget answer reached verification or passed' );
	stepUpCheck( $budget->attempt( '192.0.2.11', static fn (): bool => true ), 'Budget leaked to another IP' );
	foreach ( $stash->values as $key => $value ) {
		stepUpCheck( !str_contains( $key, $ip ), 'Raw IP address was used in a cache key' );
		stepUpCheck( $stash->windows[$key] === 3600, 'Budget window is not one hour' );
	}
} );

echo sprintf( "\n%d step-up tests, %d failures on PHP %s\n", $tests, $failures, PHP_VERSION );
exit( $failures === 0 ? 0 : 1 );
