<?php
/**
 * A checkout hold on a date.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A row of `wp_lwbakery_holds`: one cart keeps the units of `demand` on one date until `expires_at` (UTC). When
 * checkout creates the order the hold gets its `order_id`; when the order reaches a booked status the units become
 * a booking and the hold row goes. Immutable and pure.
 */
final class Hold {

	/**
	 * Creates the hold; use from_row().
	 *
	 * @param int               $id          Row id (0 before it is saved).
	 * @param string            $cart_key    Keyed hash of the cart's session id (64 hex characters).
	 * @param string            $day_local   The date held, store-local `Y-m-d`.
	 * @param string            $time_window The time window as `HH:MM-HH:MM`, or "".
	 * @param Demand            $demand      The units held.
	 * @param int|null          $order_id    Order, once checkout created it.
	 * @param DateTimeImmutable $expires_at  UTC expiry.
	 * @throws InvalidArgumentException When the day is not valid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $cart_key,
		public readonly string $day_local,
		public readonly string $time_window,
		public readonly Demand $demand,
		public readonly ?int $order_id,
		public readonly DateTimeImmutable $expires_at,
	) {
		if ( ! Day::valid( $day_local ) ) {
			throw new InvalidArgumentException( 'A hold is for a calendar day written Y-m-d.' );
		}
	}

	/**
	 * From a database row (`expires_at` is a UTC `Y-m-d H:i:s`).
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row's day or expiry is not valid.
	 */
	public static function from_row( array $row ): self {
		$expires = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) ( $row['expires_at'] ?? '' ), new DateTimeZone( 'UTC' ) );
		if ( false === $expires ) {
			throw new InvalidArgumentException( 'A hold needs a UTC expiry written Y-m-d H:i:s.' );
		}
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['cart_key'] ?? '' ),
			(string) ( $row['day_local'] ?? '' ),
			(string) ( $row['time_window'] ?? '' ),
			Demand::from_json( (string) ( $row['demand'] ?? '' ) ),
			isset( $row['order_id'] ) && (int) $row['order_id'] > 0 ? (int) $row['order_id'] : null,
			$expires,
		);
	}

	/**
	 * Whether it has run out at $now.
	 *
	 * @param DateTimeImmutable $now Now.
	 */
	public function expired( DateTimeImmutable $now ): bool {
		return $now >= $this->expires_at;
	}

	/**
	 * The cart key for a WooCommerce session customer id: a keyed hash, so the table never stores the id itself.
	 *
	 * @param string $session_id WooCommerce session customer id.
	 * @param string $salt       Site secret (wp_salt()).
	 */
	public static function cart_key( string $session_id, string $salt ): string {
		return hash_hmac( 'sha256', $session_id, $salt );
	}
}
