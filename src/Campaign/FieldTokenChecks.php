<?php
/**
 * The checks on field tokens before a publish (FR-32, FR-79, BR-89, decision 0077).
 *
 * WordPress-free. Reads the pieces of text and the fields FormSchema found, and never the
 * blocks, so there is one place that knows where the form is.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

use CampaignBandit\Forms\FieldToken;
use CampaignBandit\Forms\FormSchema;

/**
 * Finds the tokens that could never show an answer. All of them are errors.
 *
 * @phpstan-import-type Piece from FormSchema
 * @phpstan-type Problem array{id: string, severity: string, message: string, args: array<int, string>}
 */
final class FieldTokenChecks {

	/** Why a token is in the wrong place: the third detail of `token_place`. */
	public const OUTSIDE = 'outside';
	public const SETTING = 'setting';
	public const MESSAGE = 'message';

	/** The messages of `token_place`, by why. */
	private const PLACES = array(
		self::OUTSIDE => '{{field:%1$s}} is in a %2$s block outside the success screen. A visitor’s answer can show only in the text of the success screen.',
		self::SETTING => '{{field:%1$s}} is in an address or a setting of a %2$s block. A visitor’s answer can show only in text.',
		self::MESSAGE => '{{field:%1$s}} is in the form’s own success message. This campaign has a Success screen block: move it there.',
	);

	/**
	 * Every problem, in the order of the campaign, each said once.
	 *
	 * @param FormSchema            $form   The campaign's form and text.
	 * @param array<string, string> $values The campaign's own copy-variable values, name => value.
	 * @return array<int, Problem>
	 */
	public static function problems( FormSchema $form, array $values = array() ): array {
		$fields = array_column( $form->fields, null, 'key' );
		$found  = array();
		foreach ( $form->pieces as $piece ) {
			foreach ( FieldToken::found( CopyVariables::render( $piece['text'], $values ) ) as $token ) {
				$problem = self::problem( $token, $piece, $fields, $form->has_success );
				if ( null !== $problem ) {
					$found[ implode( "\n", array( $problem['id'], ...$problem['args'] ) ) ] = $problem;
				}
			}
		}
		return array_values( $found );
	}

	/**
	 * The first thing wrong with a token, or null. Where it sits comes first: a token that
	 * has to move is not worth a word about its key.
	 *
	 * @param array{key: string, token: bool, broken: bool} $token       What was found.
	 * @param array<string, mixed>                          $piece       The text it is in.
	 * @param array<string, array<string, mixed>>           $fields      The form's fields by key.
	 * @param bool                                          $has_success Whether the campaign has a Success screen block.
	 * @phpstan-param Piece $piece
	 * @return Problem|null
	 */
	private static function problem( array $token, array $piece, array $fields, bool $has_success ): ?array {
		$key = html_entity_decode( $token['key'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$why = match ( true ) {
			! $piece['prints']                                      => self::SETTING,
			FormSchema::MESSAGE === $piece['place'] && $has_success => self::MESSAGE,
			'' === $piece['place']                                  => self::OUTSIDE,
			default                                                 => '',
		};
		if ( '' !== $why ) {
			return self::result( 'token_place', self::PLACES[ $why ], array( $key, AnswerChecks::kind( $piece['block'] ), $why ) );
		}
		if ( $token['broken'] ) {
			return self::result( 'token_line_break', 'The token {{field:%1$s}} has a line break in it. Write it on one line.', array( $key ) );
		}
		$field = $token['token'] ? ( $fields[ $key ] ?? null ) : null;
		if ( null === $field ) {
			return self::result( 'token_missing_key', 'The text uses {{field:%1$s}}, and the form has no field with the key “%1$s”.', array( $key ) );
		}
		return in_array( $field['type'], array( 'consent', 'hidden' ), true )
			? self::result( 'token_field', '{{field:%1$s}} names the field “%2$s”. A Consent or a Hidden field can’t be shown as an answer.', array( $key, FormSchema::name( $field ) ) )
			: null;
	}

	/**
	 * One problem.
	 *
	 * @param string             $id      Check ID.
	 * @param string             $message Message with placeholders.
	 * @param array<int, string> $args    What fills them.
	 * @return Problem
	 */
	private static function result( string $id, string $message, array $args ): array {
		return array(
			'id'       => $id,
			'severity' => PrePublishChecks::ERROR,
			'message'  => vsprintf( $message, $args ),
			'args'     => $args,
		);
	}
}
