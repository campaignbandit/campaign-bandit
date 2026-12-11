<?php
/**
 * A campaign's own CSS: what is allowed in it, and how it is kept to the campaign.
 *
 * Campaign styles (FR-27) set fonts, colours, radius and phone text size, which covers a
 * campaign that looks like its blocks. It does not cover a campaign whose layout is the
 * design -- a step-by-step quiz, a branching form, a countdown board. Those were built on
 * the marketing site against a must-use plugin and the theme's global styles, neither of
 * which a customer's assistant can reach, so the campaigns it was promised could not
 * actually be built (decision 0047).
 *
 * WordPress-free, so every rule here is unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * Cleaning and scoping for a campaign's own CSS.
 */
final class CampaignCss {

	/**
	 * Most CSS one campaign may carry, in bytes.
	 *
	 * The three campaigns this was built for need 9 to 21 KB each. This leaves room and
	 * still bounds what a version adds to every package every site downloads. Over the
	 * limit the CSS is dropped rather than cut, because half a stylesheet is worse than
	 * none, and `PrePublishChecks` says so before anybody publishes.
	 */
	public const MAX_LENGTH = 32768;

	/**
	 * Clean author CSS. Returns '' when there is nothing usable left.
	 *
	 * This is not a CSS parser and does not try to be a validator: a browser ignores what
	 * it cannot read. It removes the things that would be unsafe or would break a promise
	 * the plugin has made elsewhere.
	 *
	 * @param mixed $raw What was submitted.
	 */
	public static function clean( $raw ): string {
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return '';
		}
		$css = $raw;

		// Comments first: everything below reads the text that is left, and a comment is
		// somewhere to hide from a reader rather than from a browser.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		// No `<` at all, so the CSS can never close the element it is printed in. The
		// block-support CSS has done this since it was written; this is the same rule.
		$css = str_replace( '<', '', $css );

		// `@import` fetches a stylesheet from wherever it names. 05 §7 allows no request
		// from a visitor's browser to a third party, so the rule goes rather than the URL.
		$css = (string) preg_replace( '/@import\b[^;{]*(;|(?=\{))/i', '', $css );

		// Long dead in browsers that matter, and each one used to run script from CSS.
		// `\b` is no use here: there is no word boundary between `{` and `-moz-binding`.
		// The terminator is kept so the result still parses -- `expression(` becomes an
		// unknown function and `behavior:` an unknown property, and a browser drops the
		// declaration either way, where an unbalanced bracket would take the block with it.
		$css = (string) preg_replace( '/(?<![\w-])(expression|behaviou?r|-moz-binding)\s*([:(])/i', '-cb-removed$2', $css );

		$css = self::safe_urls( $css );

		$css = trim( $css );
		if ( '' === $css || strlen( $css ) > self::MAX_LENGTH ) {
			return '';
		}
		return $css;
	}

	/**
	 * Whether this CSS was dropped for being too long, so a screen can say so.
	 *
	 * @param mixed $raw What was submitted.
	 */
	public static function too_long( $raw ): bool {
		return is_string( $raw ) && '' === self::clean( $raw ) && strlen( trim( $raw ) ) > self::MAX_LENGTH;
	}

	/**
	 * Replace any `url()` that would leave the site with nothing.
	 *
	 * 05 §7: no request from a visitor's browser to a third-party service. A campaign's
	 * own images are copied to each site and served from that site's uploads, so a
	 * same-site path is the shape that works everywhere a campaign runs. A data URI is
	 * allowed because it fetches nothing.
	 *
	 * @param string $css CSS.
	 */
	private static function safe_urls( string $css ): string {
		return (string) preg_replace_callback(
			'/url\(\s*([\'"]?)(.*?)\1\s*\)/is',
			static function ( array $m ): string {
				$value = trim( $m[2] );
				if ( '' === $value ) {
					return 'none';
				}
				// A scheme-relative URL is another origin by any other name.
				if ( str_starts_with( $value, '//' ) ) {
					return 'none';
				}
				// Either delimiter: `data:image/svg+xml;base64,…` and the shorter
				// `data:image/svg+xml,%3Csvg…`, which is the form most inline SVG takes.
				if ( 1 === preg_match( '#^data:image/(png|jpe?g|gif|webp|avif|svg\+xml)[;,]#i', $value ) ) {
					return 'url("' . $value . '")';
				}
				// Any other scheme, including data: of another type, http(s) and
				// javascript:, is refused. What is left is a path on this site.
				if ( 1 === preg_match( '#^[a-z][a-z0-9+.-]*:#i', $value ) ) {
					return 'none';
				}
				return 'url("' . $value . '")';
			},
			$css
		);
	}

	/**
	 * The selector a campaign's CSS is kept inside.
	 *
	 * The attribute is written twice on purpose. Once is `[data-cbandit-campaign="…"]`,
	 * which weighs the same as one class, so `scope .cbandit-panel` ties with the
	 * runtime's own `.cbandit-bar .cbandit-panel` and the winner is whichever stylesheet
	 * came last. That order is not the same on both delivery paths -- the runtime adds
	 * its stylesheet from JavaScript, after anything enqueued -- so a tie would mean a
	 * campaign styled differently depending on how it reached the page. Twice makes the
	 * campaign's own CSS win either way, without `!important` anywhere.
	 *
	 * @param string $uid Campaign ULID.
	 */
	public static function scope( string $uid ): string {
		$safe = 1 === preg_match( '/^[0-9A-HJKMNP-TV-Z]{26}$/', $uid ) ? $uid : '';
		return '' === $safe ? '' : '[data-cbandit-campaign="' . $safe . '"][data-cbandit-campaign]';
	}

	/**
	 * Clean CSS, with every selector kept inside this campaign.
	 *
	 * Selectors are rewritten rather than nested. CSS nesting would be one line, and
	 * would silently style nothing on Safari 17.1 and earlier -- which includes iOS 16,
	 * named in 05 §1. A visitor on an older iPhone would see an unstyled campaign and
	 * nobody would hear about it.
	 *
	 * `&` means the campaign's own element: `& { padding: 0 }` styles the root, and
	 * anything else is a descendant of it.
	 *
	 * @param mixed  $raw What was submitted.
	 * @param string $uid Campaign ULID.
	 */
	public static function scoped( $raw, string $uid ): string {
		$css   = self::clean( $raw );
		$scope = self::scope( $uid );
		if ( '' === $css || '' === $scope ) {
			return '';
		}
		return self::prefix( $css, $scope );
	}

	/**
	 * Walk top-level rules, prefixing the selectors of each.
	 *
	 * @param string $css   Clean CSS.
	 * @param string $scope Scope selector.
	 */
	private static function prefix( string $css, string $scope ): string {
		$out    = '';
		$length = strlen( $css );
		$start  = 0;
		while ( $start < $length ) {
			$open = self::find_block( $css, $start );
			if ( null === $open ) {
				break;
			}
			$prelude = trim( substr( $css, $start, $open - $start ) );
			$close   = self::match_brace( $css, $open );
			$body    = substr( $css, $open + 1, $close - $open - 1 );
			$out    .= self::rule( $prelude, $body, $scope );
			$start   = $close + 1;
		}
		return $out;
	}

	/**
	 * One rule, prefixed if it has selectors to prefix.
	 *
	 * @param string $prelude Everything before the brace.
	 * @param string $body    Everything inside it.
	 * @param string $scope   Scope selector.
	 */
	private static function rule( string $prelude, string $body, string $scope ): string {
		if ( '' === $prelude ) {
			return '';
		}
		if ( '@' === $prelude[0] ) {
			$name = strtolower( (string) preg_replace( '/^@([a-z-]*).*$/is', '$1', $prelude ) );
			// A condition around ordinary rules: the rules inside still need scoping.
			if ( in_array( $name, array( 'media', 'supports', 'container', 'layer' ), true ) ) {
				return $prelude . '{' . self::prefix( $body, $scope ) . '}';
			}
			// Keyframe steps are not selectors, and a font face or page has none at all.
			return $prelude . '{' . $body . '}';
		}
		$selectors = array_filter( array_map( 'trim', self::split_selectors( $prelude ) ), static fn ( string $s ): bool => '' !== $s );
		if ( array() === $selectors ) {
			return '';
		}
		$scoped = array_map(
			static function ( string $selector ) use ( $scope ): string {
				// `&` is the campaign's own element. What follows it is kept exactly as
				// written, because that is what says how it attaches: `& .x` is a
				// descendant, `&.x` and `&:hover` are the element itself. Trimming the
				// space here made those two the same selector, and the descendant form
				// then matched nothing and said nothing.
				if ( str_starts_with( $selector, '&' ) ) {
					return $scope . substr( $selector, 1 );
				}
				return $scope . ' ' . $selector;
			},
			$selectors
		);
		return implode( ',', $scoped ) . '{' . $body . '}';
	}

	/**
	 * Split a selector list on the commas that separate selectors, ignoring commas
	 * inside brackets or quotes (`:is(a, b)`, `[title="a,b"]`).
	 *
	 * @param string $prelude Selector list.
	 * @return string[]
	 */
	private static function split_selectors( string $prelude ): array {
		$out   = array();
		$buf   = '';
		$depth = 0;
		$quote = '';
		$chars = str_split( $prelude );
		foreach ( $chars as $char ) {
			if ( '' !== $quote ) {
				$buf .= $char;
				if ( $char === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				$buf  .= $char;
				continue;
			}
			if ( '(' === $char || '[' === $char ) {
				++$depth;
			} elseif ( ')' === $char || ']' === $char ) {
				$depth = max( 0, $depth - 1 );
			}
			if ( ',' === $char && 0 === $depth ) {
				$out[] = $buf;
				$buf   = '';
				continue;
			}
			$buf .= $char;
		}//end foreach
		$out[] = $buf;
		return $out;
	}

	/**
	 * Offset of the next `{` that opens a block, skipping quoted text, or null.
	 *
	 * @param string $css  CSS.
	 * @param int    $from Where to start.
	 */
	private static function find_block( string $css, int $from ): ?int {
		$quote  = '';
		$length = strlen( $css );
		for ( $i = $from; $i < $length; $i++ ) {
			$char = $css[ $i ];
			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				continue;
			}
			if ( '{' === $char ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Offset of the `}` closing the block that opens at `$open`.
	 *
	 * @param string $css  CSS.
	 * @param int    $open Offset of the opening brace.
	 */
	private static function match_brace( string $css, int $open ): int {
		$depth  = 0;
		$quote  = '';
		$length = strlen( $css );
		for ( $i = $open; $i < $length; $i++ ) {
			$char = $css[ $i ];
			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				continue;
			}
			if ( '{' === $char ) {
				++$depth;
			} elseif ( '}' === $char ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i;
				}
			}
		}//end for
		// Unbalanced: treat the rest of the stylesheet as the body.
		return $length;
	}
}
