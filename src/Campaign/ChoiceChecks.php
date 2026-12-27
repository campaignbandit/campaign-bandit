<?php
/**
 * The checks on Choice options before a publish (FR-32, BR-88).
 *
 * WordPress-free: reads parsed blocks; the caller opens image files.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

use CampaignBandit\Connect\MediaUrls;
use CampaignBandit\Forms\ChoiceOptions;

/**
 * Finds what is wrong with the options of a campaign's Choice fields.
 *
 * @phpstan-type Problem array{id: string, severity: string, message: string, args: array<int, string|int>}
 */
final class ChoiceChecks {

	/** The label of a Choice field that stores none (js/blocks/choice/block.json). */
	private const LABEL = 'Choose one';

	/**
	 * Every problem, field by field.
	 *
	 * @param array<int, array<string, mixed>> $flat   Every block, inner blocks included.
	 * @param callable|null                    $pixels fn( string $url ): ?array{width: int, height: int}, or null to skip what needs the files.
	 * @return array<int, Problem>
	 */
	public static function problems( array $flat, ?callable $pixels = null ): array {
		$found = array();
		foreach ( $flat as $block ) {
			if ( ChoiceOptions::BLOCK !== ( $block['blockName'] ?? '' ) ) {
				continue;
			}
			$attrs = (array) ( $block['attrs'] ?? array() );
			$field = self::field( $attrs );
			$found = array_merge( $found, self::field_problems( $attrs, $field ) );
			foreach ( ChoiceOptions::all( $attrs ) as $i => $option ) {
				if ( null !== $option['image'] ) {
					$name  = '' !== trim( $option['label'] ) ? $option['label'] : '#' . ( $i + 1 );
					$found = array_merge( $found, self::image_problems( $option, $name, $field, $pixels ) );
				}
			}
		}
		return $found;
	}

	/**
	 * What is wrong with a field's options taken together.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @param string               $field The field's name.
	 * @return array<int, Problem>
	 */
	private static function field_problems( array $attrs, string $field ): array {
		$found = array();
		$more  = array_filter( ChoiceOptions::all( $attrs ), static fn ( array $o ): bool => null !== $o['image'] || '' !== $o['description'] );
		if ( ChoiceOptions::is_dropdown( $attrs ) && array() !== $more ) {
			$found[] = self::problem( 'option_dropdown', PrePublishChecks::WARNING, 'The field “%s” shows as a dropdown, which shows labels only. The descriptions and images of its options are not shown.', array( $field ) );
		}
		$defaults = array_filter( ChoiceOptions::shown( $attrs ), static fn ( array $o ): bool => $o['default'] );
		if ( ! ChoiceOptions::several( $attrs ) && count( $defaults ) > 1 ) {
			$found[] = self::problem( 'option_defaults', PrePublishChecks::WARNING, 'The field “%s” takes one answer and has more than one option chosen by default. The first is used.', array( $field ) );
		}
		foreach ( array_count_values( ChoiceOptions::labels( $attrs ) ) as $label => $times ) {
			if ( $times > 1 ) {
				$found[] = self::problem( 'option_same_label', PrePublishChecks::WARNING, 'The field “%1$s” has more than one option with the label “%2$s”. A lead can’t say which was chosen.', array( $field, (string) $label ) );
			}
		}
		return $found;
	}

	/**
	 * What is wrong with one option's image.
	 *
	 * @param array<string, mixed> $option Option with an image, as ChoiceOptions::read() gives it.
	 * @param string               $name   The option's label, or its place in the list.
	 * @param string               $field  The field's name.
	 * @param callable|null        $pixels Reads the size of the file at an address.
	 * @return array<int, Problem>
	 */
	private static function image_problems( array $option, string $name, string $field, ?callable $pixels ): array {
		$found = array();
		$image = $option['image'];
		if ( '' === trim( $option['label'] ) ) {
			$found[] = self::problem( 'option_no_label', PrePublishChecks::ERROR, 'Option %1$s in the field “%2$s” has an image and no label. Give it a label, or remove the image.', array( $name, $field ) );
		}
		$size = null;
		if ( MediaUrls::copied( $image['url'] ) ) {
			if ( null === $pixels ) {
				return $found;
			}
			$size = $pixels( $image['url'] );
		}
		if ( null === $size ) {
			$found[] = self::problem( 'option_image', PrePublishChecks::ERROR, 'The image of the option “%1$s” in the field “%2$s” is not a JPG, PNG, GIF, WebP or AVIF file from this site’s media library. Choose one from the library.', array( $name, $field ) );
		} elseif ( $size['width'] !== $image['width'] || $size['height'] !== $image['height'] ) {
			$found[] = self::problem( 'option_image_size', PrePublishChecks::ERROR, 'The image of the option “%1$s” in the field “%2$s” has no width and height, or not those of its file, which is %3$d by %4$d pixels. Choose the image again.', array( $name, $field, $size['width'], $size['height'] ) );
		}
		return $found;
	}

	/**
	 * A field's name for a person: its label, or its key when the label is empty.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	private static function field( array $attrs ): string {
		$label = $attrs['label'] ?? self::LABEL;
		$label = is_string( $label ) ? LanguageCopy::plain( $label ) : '';
		return '' !== $label ? $label : ( is_string( $attrs['fieldKey'] ?? null ) ? $attrs['fieldKey'] : 'choice' );
	}

	/**
	 * One problem.
	 *
	 * @param string                 $id       Check ID.
	 * @param string                 $severity error or warning.
	 * @param string                 $message  Message with placeholders.
	 * @param array<int, string|int> $args     What fills them.
	 * @return Problem
	 */
	private static function problem( string $id, string $severity, string $message, array $args ): array {
		return array(
			'id'       => $id,
			'severity' => $severity,
			'message'  => vsprintf( $message, $args ),
			'args'     => $args,
		);
	}
}
