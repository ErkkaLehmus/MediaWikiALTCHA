<?php

namespace MediaWiki\Extension\ALTCHA;

use InvalidArgumentException;
use OutOfBoundsException;

final class QuestionBank {
	private readonly array $questions;

	public function __construct( array $questions ) {
		if ( $questions === [] || !array_is_list( $questions ) ) {
			throw new InvalidArgumentException( 'Question bank must be a non-empty list' );
		}
		foreach ( $questions as $question ) {
			if ( !is_array( $question ) ) {
				throw new InvalidArgumentException( 'Invalid question entry' );
			}
			$keys = array_keys( $question );
			sort( $keys );
			if ( $keys !== [ 'a', 'q' ] ) {
				throw new InvalidArgumentException( 'Question entries must contain only q and a' );
			}
			if (
				!is_string( $question['q'] ) ||
				trim( $question['q'] ) === '' ||
				strlen( $question['q'] ) > 500 ||
				preg_match( '//u', $question['q'] ) !== 1
			) {
				throw new InvalidArgumentException( 'Invalid question text' );
			}
			if ( !is_array( $question['a'] ) || $question['a'] === [] || !array_is_list( $question['a'] ) ) {
				throw new InvalidArgumentException( 'Answers must be a non-empty list' );
			}
			foreach ( $question['a'] as $answer ) {
				if (
					!is_string( $answer ) ||
					trim( $answer ) === '' ||
					strlen( $answer ) > 200 ||
					preg_match( '//u', $answer ) !== 1
				) {
					throw new InvalidArgumentException( 'Invalid answer text' );
				}
			}
		}
		$this->questions = array_values( $questions );
	}

	public function randomQuestion(): array {
		return $this->publicQuestion( random_int( 0, count( $this->questions ) - 1 ) );
	}

	public function publicQuestion( int $index ): array {
		return [
			'index' => $index,
			'q' => $this->questionText( $index ),
		];
	}

	public function questionText( int $index ): string {
		if ( !isset( $this->questions[$index] ) ) {
			throw new OutOfBoundsException( 'Unknown question index' );
		}
		return $this->questions[$index]['q'];
	}

	public function verify( int $index, mixed $answer ): bool {
		if ( !isset( $this->questions[$index] ) || !is_string( $answer ) ) {
			return false;
		}
		$answer = trim( $answer );
		if ( $answer === '' || preg_match( '//u', $answer ) !== 1 ) {
			return false;
		}
		foreach ( $this->questions[$index]['a'] as $accepted ) {
			$accepted = trim( $accepted );
			$pattern = '/\A' . preg_quote( $accepted, '/' ) . '\z/iu';
			if ( preg_match( $pattern, $answer ) === 1 ) {
				return true;
			}
		}
		return false;
	}
}
