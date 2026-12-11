<?php
/**
 * The choices a product form posted.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Options;

use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Domain\ProductRule;
use LogicWeft\Bakery\Domain\Values;

/**
 * Reads `lwbakery_options[<group id>]` from the add-to-cart form: an option id (radio buttons or a select), a list
 * of option ids (checkboxes) or typed text. The form carries its own nonce; every value passes a WordPress sanitizer
 * as it is read, and clean() then keeps only the shapes Domain\OptionPricing takes. Whether an id is an option of
 * the product is OptionPricing's check, not this class's.
 */
final class PostedSelection {

	public const FIELD        = 'lwbakery_options';
	public const NONCE_FIELD  = 'lwbakery_options_nonce';
	public const NONCE_ACTION = 'lwbakery_options';

	/**
	 * What the request posted.
	 *
	 * @return array<int, string|string[]>|false|null The raw selection (group id => value); null when the request
	 *                                                 carries no product form of this plugin; false when it does
	 *                                                 but its nonce is missing or has run out.
	 */
	public static function read() {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			// A form without the nonce field is not this plugin's form, so its values are not read.
			return isset( $_POST[ self::FIELD ] ) ? false : null;
		}
		if ( false === wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return false;
		}
		if ( ! isset( $_POST[ self::FIELD ] ) || ! is_array( $_POST[ self::FIELD ] ) ) {
			return array();
		}
		return self::clean( map_deep( wp_unslash( $_POST[ self::FIELD ] ), 'sanitize_text_field' ) );
	}

	/**
	 * Brings posted values (already sanitized leaf by leaf) into the raw selection. Pure.
	 *
	 * @param mixed $posted    Group id => a string, or a list of strings.
	 * @param bool  $sanitized Whether the values came through sanitize_text_field() (a posted form); false for a
	 *                         selection another part of the site passes in as it is.
	 * @return array<int, string|string[]> Group id => the option id or the typed text, or a list of option ids.
	 */
	public static function clean( mixed $posted, bool $sanitized = true ): array {
		if ( ! is_array( $posted ) ) {
			return array();
		}
		$raw = array();
		foreach ( $posted as $group_id => $value ) {
			$group_id = Values::whole( is_int( $group_id ) ? $group_id : (string) $group_id, 1, PHP_INT_MAX );
			if ( null === $group_id || count( $raw ) >= ProductRule::MAX_OPTION_GROUPS ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$ids = array();
				foreach ( array_slice( $value, 0, OptionGroup::MAX_OPTIONS ) as $id ) {
					if ( is_scalar( $id ) && '' !== trim( (string) $id ) ) {
						$ids[] = trim( (string) $id );
					}
				}
				$raw[ $group_id ] = $ids;
			} elseif ( is_scalar( $value ) ) {
				$raw[ $group_id ] = $sanitized ? self::text( (string) $value ) : (string) $value;
			}
		}
		return $raw;
	}

	/**
	 * Typed text as plain text. WordPress's text sanitizer removes tags and writes a lone "<" as an entity, so
	 * "I <3 cake" arrives as "I &lt;3 cake"; this turns such entities back into characters. Text that would then
	 * hold something shaped like a tag stays as the sanitizer left it. Pure.
	 *
	 * @param string $sanitized Text after sanitize_text_field().
	 */
	public static function text( string $sanitized ): string {
		$decoded = htmlspecialchars_decode( $sanitized, ENT_QUOTES );
		return 1 === preg_match( '/<[^<>]*>/', $decoded ) ? $sanitized : $decoded;
	}
}
