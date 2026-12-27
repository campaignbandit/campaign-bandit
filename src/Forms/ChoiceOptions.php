<?php
/**
 * The options of a Choice field, read one way everywhere (BR-88, decision 0067).
 *
 * An option is stored as a string when it holds only a label, and as an object when it
 * holds more. Published versions never change, so both shapes are read for good. This
 * reads them and rewrites nothing: whatever is stored stays as it is.
 *
 * WordPress-free: works on a block's attributes in the parse_blocks() shape.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Reads Choice options.
 *
 * @phpstan-type Image  array{url: string, id: int, width: int, height: int}
 * @phpstan-type Option array{label: string, description: string, image: Image|null, default: bool}
 */
final class ChoiceOptions {

	/** The block that holds options. */
	public const BLOCK = 'campaign-bandit/choice';

	/** Longest a description can be (BR-88). */
	public const MAX_DESCRIPTION = 200;

	/**
	 * One stored option, or null for something that is neither a string nor an object.
	 *
	 * @param mixed $raw Stored option.
	 * @return Option|null
	 */
	public static function read( $raw ): ?array {
		if ( is_string( $raw ) ) {
			$raw = array( 'label' => $raw );
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$description = $raw['description'] ?? null;
		return array(
			'label'       => is_string( $raw['label'] ?? null ) ? $raw['label'] : '',
			'description' => is_string( $description ) ? mb_substr( trim( $description ), 0, self::MAX_DESCRIPTION ) : '',
			'image'       => self::image( $raw['image'] ?? null ),
			'default'     => true === ( $raw['default'] ?? null ),
		);
	}

	/**
	 * A field's options in order, keyed by their place in the stored list.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, Option>
	 */
	public static function all( array $attrs ): array {
		$raw = $attrs['options'] ?? null;
		return array_filter( array_map( array( self::class, 'read' ), is_array( $raw ) ? array_values( $raw ) : array() ) );
	}

	/**
	 * The options a visitor sees: those with a label. One without is not rendered.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, Option>
	 */
	public static function shown( array $attrs ): array {
		return array_filter( self::all( $attrs ), static fn ( array $option ): bool => '' !== $option['label'] );
	}

	/**
	 * The values the field takes: its options' labels.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return string[]
	 */
	public static function labels( array $attrs ): array {
		return array_values( array_column( self::shown( $attrs ), 'label' ) );
	}

	/**
	 * Which options are chosen when the campaign is shown. A single choice has at most
	 * one: when content marks more, the first is used.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return int[] Places in the stored list.
	 */
	public static function chosen( array $attrs ): array {
		$chosen = array_keys( array_filter( self::shown( $attrs ), static fn ( array $option ): bool => $option['default'] ) );
		return self::several( $attrs ) ? $chosen : array_slice( $chosen, 0, 1 );
	}

	/**
	 * Whether visitors can choose several.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	public static function several( array $attrs ): bool {
		return true === ( $attrs['multiple'] ?? false );
	}

	/**
	 * Whether the field shows as a dropdown, which shows labels only. A choice of several
	 * never does, whatever is stored.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	public static function is_dropdown( array $attrs ): bool {
		return ! self::several( $attrs ) && 'dropdown' === ( $attrs['display'] ?? 'options' );
	}

	/**
	 * An option's image, or null when it has none. Missing numbers read as 0, so the
	 * check before publish can say so (FR-32).
	 *
	 * @param mixed $raw Stored image.
	 * @return Image|null
	 */
	private static function image( $raw ): ?array {
		$url = is_array( $raw ) && is_string( $raw['url'] ?? null ) ? trim( $raw['url'] ) : '';
		if ( '' === $url ) {
			return null;
		}
		$number = static fn ( string $key ): int => is_numeric( $raw[ $key ] ?? null ) ? max( 0, (int) $raw[ $key ] ) : 0;
		return array(
			'url'    => $url,
			'id'     => $number( 'id' ),
			'width'  => $number( 'width' ),
			'height' => $number( 'height' ),
		);
	}
}
