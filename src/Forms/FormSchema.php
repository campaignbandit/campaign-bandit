<?php
/**
 * A campaign form's fields, read from the version's blocks (FR-23, BR-45).
 *
 * The server always uses the fields of the published version, never what the
 * browser claims, so a submission can't add fields or change the consent text.
 * WordPress-free: works on the parse_blocks() shape.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Fields of the first Campaign Bandit form in a version, and the answer conditions of the
 * whole campaign. The only code that finds the form (BR-87, "Where it reads the form"), and so
 * the one that says which stored text is on the success screen (BR-89).
 *
 * @phpstan-import-type Rule from AnswerCondition
 * @phpstan-type BlockCondition array{block: string, label: string, place: string, field: bool, before: string[], rules: array<int, Rule>}
 * @phpstan-type Piece array{block: string, place: string, prints: bool, text: string}
 */
final class FormSchema {

	/**
	 * Consent purposes (BR-44): contact about this request, email marketing, text messages.
	 */
	public const PURPOSES = array( 'contact', 'email', 'sms' );

	public const FIELD_BLOCKS = array(
		'campaign-bandit/text'      => 'text',
		'campaign-bandit/long-text' => 'long_text',
		'campaign-bandit/email'     => 'email',
		'campaign-bandit/phone'     => 'phone',
		'campaign-bandit/date'      => 'date',
		'campaign-bandit/choice'    => 'choice',
		'campaign-bandit/consent'   => 'consent',
		'campaign-bandit/hidden'    => 'hidden',
	);

	/** A Consent nobody could agree to (FR-32). */
	public const NO_CONSENT_TEXT = 'A Consent block shows no text. Write what the visitor agrees to, or give its copy variable a value.';

	private const FORM    = 'campaign-bandit/form';
	private const SUCCESS = 'campaign-bandit/success';

	/** Where a condition sits when it may not sit there (FR-78). */
	public const FORM_ITSELF    = 'form';
	public const AROUND_FORM    = 'around_form';
	public const SUCCESS_SCREEN = 'success';

	/** Where a piece of text sits when it is the form's own success message (BR-89). */
	public const MESSAGE = 'message';

	private const COUNTDOWN = 'campaign-bandit/countdown';

	/**
	 * Block attribute defaults by block name. Saved block markup leaves out attributes
	 * that equal their default, so they are filled in from the registered blocks.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $defaults = array();

	/**
	 * Set the attribute defaults of the field blocks (from their block.json).
	 *
	 * @param array<string, array<string, mixed>> $defaults Defaults by block name.
	 */
	public static function set_defaults( array $defaults ): void {
		self::$defaults = $defaults;
	}

	/**
	 * Create a schema.
	 *
	 * @param bool                             $has_form   Whether the version has a form.
	 * @param array<int, array<string, mixed>> $fields     Fields: key, type, label, required, options, chosen, multiple, text, purpose (consent), rules (BR-87).
	 * @param array<int, BlockCondition>       $conditions Every answer condition in the campaign, in and outside the form.
	 * @param array<int, Piece>                $pieces     Every stored string in the campaign that holds braces, for the checks on field tokens (BR-89).
	 * @param bool                             $has_success Whether the campaign has a Success screen block.
	 */
	public function __construct(
		public readonly bool $has_form,
		public readonly array $fields,
		public readonly array $conditions = array(),
		public readonly array $pieces = array(),
		public readonly bool $has_success = false,
	) {}

	/**
	 * Read the schema from parsed blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	public static function from_blocks( array $blocks ): self {
		$found = array(
			'form'       => false,
			'fields'     => array(),
			'conditions' => array(),
			'pieces'     => array(),
			'success'    => false,
		);
		self::read( $blocks, false, array(), $found );
		return new self( $found['form'], $found['fields'], $found['conditions'], $found['pieces'], $found['success'] );
	}

	/**
	 * Read one level of blocks, and what is inside them. The first Form block is the
	 * campaign's form.
	 *
	 * @param array<int, array<string, mixed>>                                                                                                              $blocks  Blocks.
	 * @param bool                                                                                                                                          $inside  Whether they are inside the campaign's form.
	 * @param array<int, Rule>                                                                                                                              $around  Rules of the blocks around them, inside the form.
	 * @param array{form: bool, fields: array<int, array<string, mixed>>, conditions: array<int, BlockCondition>, pieces: array<int, Piece>, success: bool} $found   What was read so far.
	 * @param bool                                                                                                                                          $success Whether they are inside the Success screen block.
	 * @return array{form: bool, field: bool} Whether a Form block, or a field of the campaign's form, is among them.
	 */
	private static function read( array $blocks, bool $inside, array $around, array &$found, bool $success = false ): array {
		$holds = array(
			'form'  => false,
			'field' => false,
		);
		foreach ( $blocks as $block ) {
			$name   = (string) ( $block['blockName'] ?? '' );
			$attrs  = array_merge( self::$defaults[ $name ] ?? array(), is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array() );
			$type   = $inside ? ( self::FIELD_BLOCKS[ $name ] ?? null ) : null;
			$rules  = AnswerCondition::rules( $attrs );
			$before = array_map( 'strval', array_column( $found['fields'], 'key' ) );
			$place  = count( $found['conditions'] );
			$all    = $inside ? array_merge( $around, $rules ) : array();
			if ( null !== $type ) {
				$found['fields'][] = self::field( $type, $attrs, $all );
			}
			$is_success       = self::SUCCESS === $name;
			$found['success'] = $found['success'] || $is_success;
			$found['pieces']  = array_merge( $found['pieces'], self::pieces( $name, $attrs, (string) ( $block['innerHTML'] ?? '' ), $success || $is_success ) );

			$is_form = self::FORM === $name;
			$starts  = $is_form && ! $found['form'];
			if ( $starts ) {
				$found['form'] = true;
			}
			$inner = self::read( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array(), $inside || $starts, $all, $found, $success || $is_success );
			$field = null !== $type || $inner['field'];
			if ( array() !== $rules ) {
				// Before those of the blocks inside it, which are read by now.
				$condition = array(
					'block'  => $name,
					'label'  => null !== $type ? self::name( $attrs ) : '',
					'place'  => match ( true ) {
						$is_form                => self::FORM_ITSELF,
						$inner['form']          => self::AROUND_FORM,
						$is_success             => self::SUCCESS_SCREEN,
						default                 => '',
					},
					'field'  => $field,
					'before' => $before,
					'rules'  => $rules,
				);
				array_splice( $found['conditions'], $place, 0, array( $condition ) );
			}
			$holds['form']  = $holds['form'] || $is_form || $inner['form'];
			$holds['field'] = $holds['field'] || $field;
		}//end foreach
		return $holds;
	}

	/**
	 * A block's own stored strings that hold braces, each with where it sits and whether
	 * the block's renderer prints it between tags (BR-89, decision 0077). A string that is
	 * stored and not printed as text is no place for a token: an address, an attribute, a
	 * button's `text` attribute, which WordPress reads from the markup instead.
	 *
	 * @param string               $name    Block name.
	 * @param array<string, mixed> $attrs   Block attributes, defaults filled in.
	 * @param string               $html    The block's own markup.
	 * @param bool                 $success Whether it is the Success screen block or inside it.
	 * @return array<int, Piece>
	 */
	private static function pieces( string $name, array $attrs, string $html, bool $success ): array {
		$out    = array();
		$add    = static function ( array $texts, bool $prints, ?string $place = null ) use ( &$out, $name, $success ): void {
			foreach ( $texts as $text ) {
				if ( is_string( $text ) && str_contains( $text, '{{' ) ) {
					$out[] = array(
						'block'  => $name,
						'place'  => $place ?? ( $success ? self::SUCCESS_SCREEN : '' ),
						'prints' => $prints,
						'text'   => $text,
					);
				}
			}
		};
		$markup = static function ( string $text, bool $prints, ?string $place = null ) use ( $add ): void {
			$parts = FieldToken::divide( $text );
			$add( $parts['text'], $prints, $place );
			$add( $parts['tags'], false, $place );
		};

		// A field and a Countdown render from their attributes and leave their markup out.
		$field = isset( self::FIELD_BLOCKS[ $name ] ) && 'campaign-bandit/hidden' !== $name;
		$markup( $html, ! isset( self::FIELD_BLOCKS[ $name ] ) && self::COUNTDOWN !== $name );

		// What a renderer prints from an attribute, and only then. Consent prints no label.
		$printed = array();
		if ( self::COUNTDOWN === $name || ( $field && 'campaign-bandit/consent' !== $name ) ) {
			$printed[] = 'label';
		}
		if ( self::FORM === $name ) {
			$printed[] = 'submitLabel';
			$markup( self::string( $attrs, 'successMessage' ), true, self::MESSAGE );
			unset( $attrs['successMessage'] );
		}
		if ( 'campaign-bandit/consent' === $name ) {
			$markup( self::string( $attrs, 'text' ), true );
			unset( $attrs['text'] );
		}
		if ( ChoiceOptions::BLOCK === $name ) {
			$dropdown = ChoiceOptions::is_dropdown( $attrs );
			if ( $dropdown ) {
				$printed[] = 'placeholder';
			}
			$options = is_array( $attrs['options'] ?? null ) ? array_values( $attrs['options'] ) : array();
			foreach ( ChoiceOptions::shown( $attrs ) as $i => $option ) {
				$add( array( $option['label'] ), true );
				$add( array( $option['description'] ), ! $dropdown );
				// The rest of the option, its image's address among it, prints as no text.
				$options[ $i ] = is_array( $options[ $i ] ) ? array_diff_key( $options[ $i ], array_flip( array( 'label', 'description' ) ) ) : null;
			}
			$attrs['options'] = $options;
		}
		foreach ( $printed as $key ) {
			$add( array( $attrs[ $key ] ?? null ), true );
			unset( $attrs[ $key ] );
		}
		array_walk_recursive( $attrs, static fn ( $value ) => $add( array( $value ), false ) );
		return $out;
	}

	/**
	 * A text attribute, or '' when it is missing or something else.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @param string               $key   Attribute.
	 */
	private static function string( array $attrs, string $key ): string {
		return is_string( $attrs[ $key ] ?? null ) ? $attrs[ $key ] : '';
	}

	/**
	 * One field.
	 *
	 * @param string               $type  Field type.
	 * @param array<string, mixed> $attrs Block attributes, defaults filled in.
	 * @param array<int, Rule>     $rules Its own rules and those of the blocks around it inside the form.
	 * @return array<string, mixed>
	 */
	private static function field( string $type, array $attrs, array $rules ): array {
		return array(
			'key'      => is_string( $attrs['fieldKey'] ?? null ) ? $attrs['fieldKey'] : '',
			'type'     => $type,
			'label'    => is_string( $attrs['label'] ?? null ) ? $attrs['label'] : '',
			// Consent is required unless the editor turns that off.
			'required' => 'consent' === $type ? false !== ( $attrs['required'] ?? true ) : true === ( $attrs['required'] ?? false ),
			// Choice only: the labels, which are the values (BR-88).
			'options'  => ChoiceOptions::labels( $attrs ),
			// Choice only: the labels chosen when the campaign is shown (BR-88). The
			// browser counts them as answers from that moment; the server never does.
			'chosen'   => array_values( array_column( array_intersect_key( ChoiceOptions::shown( $attrs ), array_flip( ChoiceOptions::chosen( $attrs ) ) ), 'label' ) ),
			'multiple' => true === ( $attrs['multiple'] ?? false ),
			'text'     => is_string( $attrs['text'] ?? null ) ? $attrs['text'] : '',
			// Date only: the dates allowed (FR-23).
			'range'    => 'date' === $type ? DateRange::from_attributes( $attrs ) : null,
			// Hidden only: the value sent with each lead.
			'value'    => 'hidden' === $type && is_string( $attrs['value'] ?? null ) ? mb_substr( $attrs['value'], 0, 200 ) : '',
			// Consent only: contact (default), email or sms (BR-44).
			'purpose'  => 'consent' === $type && in_array( $attrs['purpose'] ?? null, self::PURPOSES, true ) ? $attrs['purpose'] : self::PURPOSES[0],
			// Every rule that has to be met for it to be shown (BR-87).
			'rules'    => $rules,
		);
	}

	/**
	 * A field's name for a person: its label, or its key when it has none.
	 *
	 * @param array<string, mixed> $field Field, or a field block's attributes.
	 */
	public static function name( array $field ): string {
		$label = is_string( $field['label'] ?? null ) ? self::plain( $field['label'] ) : '';
		$key   = $field['key'] ?? $field['fieldKey'] ?? '';
		return '' !== $label ? $label : ( is_string( $key ) ? $key : '' );
	}

	/**
	 * Whether a field key follows BR-45: letters, digits and underscore, starting with a letter.
	 *
	 * @param string $key Field key.
	 */
	public static function valid_key( string $key ): bool {
		return 1 === preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $key );
	}

	/**
	 * Suggest a field key from a label (BR-45).
	 *
	 * @param string $label Field label.
	 */
	public static function suggest_key( string $label ): string {
		$key = strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', $label ), '_' ) );
		if ( '' === $key || 1 !== preg_match( '/^[a-z]/', $key ) ) {
			$key = 'field_' . $key;
		}
		return substr( rtrim( $key, '_' ), 0, 64 );
	}

	/**
	 * The same form with some Consent texts said another way (ConsentText).
	 *
	 * @param array<int, string> $words Plain text by the field's place in the list.
	 */
	public function with_consent_words( array $words ): self {
		$fields = $this->fields;
		foreach ( $words as $i => $text ) {
			$fields[ $i ]['words'] = $text;
		}
		return new self( $this->has_form, $fields, $this->conditions );
	}

	/**
	 * What a Consent field says: as the site shows it when that was asked for, or as the
	 * version has it.
	 *
	 * @param array<string, mixed> $field Consent field.
	 */
	private static function words( array $field ): string {
		return is_string( $field['words'] ?? null ) ? $field['words'] : self::plain( $field['text'] );
	}

	/**
	 * Problems with the form, for pre-publish checks (FR-32): missing, invalid or duplicate
	 * keys, two Consent blocks with one purpose, and a Consent block with no text.
	 *
	 * @return array<int, array{id: string, message: string}>
	 */
	public function problems(): array {
		$problems = array();
		if ( $this->has_form && array() === $this->fields ) {
			$problems[] = array(
				'id'      => 'form_no_fields',
				'message' => 'The form has no fields.',
			);
		}
		$seen     = array();
		$purposes = array();
		foreach ( $this->fields as $field ) {
			if ( '' === $field['key'] ) {
				$problems[] = array(
					'id'      => 'form_missing_key',
					'message' => sprintf( 'The field "%s" needs a field key.', '' !== $field['label'] ? $field['label'] : $field['type'] ),
				);
			} elseif ( ! self::valid_key( $field['key'] ) ) {
				$problems[] = array(
					'id'      => 'form_invalid_key',
					'message' => sprintf( 'The field key "%s" can only use letters, digits and underscores, starting with a letter.', $field['key'] ),
				);
			} elseif ( isset( $seen[ strtolower( $field['key'] ) ] ) ) {
				$problems[] = array(
					'id'      => 'form_duplicate_key',
					'message' => sprintf( 'Two fields use the key "%s".', $field['key'] ),
				);
			}
			$seen[ strtolower( $field['key'] ) ] = true;
			if ( 'consent' === $field['type'] ) {
				if ( isset( $purposes[ $field['purpose'] ] ) ) {
					$problems[] = array(
						'id'      => 'form_duplicate_consent',
						'message' => 'Two Consent blocks have the same purpose. Give each one a different purpose.',
					);
				}
				$purposes[ $field['purpose'] ] = true;
				// Nobody can agree to nothing, and a lead reads a declined empty text as
				// "Not shown" (FR-23, BR-87).
				if ( ! self::readable( self::words( $field ) ) ) {
					$problems[] = array(
						'id'      => 'form_consent_no_text',
						'message' => self::NO_CONSENT_TEXT,
					);
				}
			}
		}//end foreach
		return $problems;
	}

	/**
	 * Each Consent block's answer and exact text, keyed by purpose (FR-23, BR-44). One the
	 * visitor was not shown keeps its purpose, not given and with empty text (BR-87).
	 *
	 * @param array<string, mixed> $values    Clean submitted values by field key.
	 * @param string[]             $not_shown Keys of the fields that were not shown.
	 * @return array<string, array{given: bool, text: string}>
	 */
	public function consents( array $values, array $not_shown = array() ): array {
		$out = array();
		foreach ( $this->fields as $field ) {
			if ( 'consent' === $field['type'] && ! isset( $out[ $field['purpose'] ] ) ) {
				$shown                    = ! in_array( $field['key'], $not_shown, true );
				$out[ $field['purpose'] ] = array(
					'given' => $shown && true === ( $values[ $field['key'] ] ?? false ),
					'text'  => $shown ? self::words( $field ) : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Text without tags and with single spaces.
	 *
	 * @param string $text Text, possibly with inline formatting.
	 */
	public static function plain( string $text ): string {
		return trim(
			(string) preg_replace(
				'/\s+/',
				' ',
				strip_tags( $text ) // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress-free class; only plain text is kept.
			)
		);
	}

	/**
	 * Whether a visitor can read anything in some text: more than spaces of any kind.
	 *
	 * @param string $text Text without markup.
	 */
	private static function readable( string $text ): bool {
		return 1 === preg_match( '/[^\s\p{Z}\p{Cf}]/u', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The text of the first Consent block the visitor was shown, never from the browser, or ''
	 * when none was shown (FR-23, BR-87).
	 *
	 * @param string[] $not_shown Keys of the fields that were not shown.
	 */
	public function consent_text( array $not_shown = array() ): string {
		foreach ( $this->fields as $field ) {
			if ( 'consent' === $field['type'] && ! in_array( $field['key'], $not_shown, true ) ) {
				return self::words( $field );
			}
		}
		return '';
	}
}
