<?php
/**
 * Who may make which bake status change.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Bakelist;

use LogicWeft\Bakery\Domain\BakeStatus as S;
use LogicWeft\Bakery\Install\Roles;

/**
 * The capability a change of bake status needs (docs/rest.md "Status changes"): baking moves an order to In
 * progress or Ready and takes it one step back; handing over marks it Collected or Delivered. The state machine
 * (Domain\BakeStatus) decides which changes exist; this decides who may make them. Pure.
 */
final class Transitions {

	/**
	 * The capability needed to move an order to $to.
	 *
	 * @param string $to Next status.
	 */
	public static function capability( string $to ): string {
		return S::COLLECTED === $to || S::DELIVERED === $to ? Roles::CAP_HANDOVER : Roles::CAP_BAKE;
	}

	/**
	 * Whether a user with these capabilities may move an order to $to.
	 *
	 * @param string   $to   Next status.
	 * @param string[] $caps The user's capabilities.
	 */
	public static function allowed( string $to, array $caps ): bool {
		return in_array( self::capability( $to ), $caps, true );
	}

	/**
	 * The statuses a user may set on an order now: the state machine's, without those the user's capabilities do
	 * not cover.
	 *
	 * @param string   $from   Current status.
	 * @param string   $method `pickup` or `delivery`.
	 * @param string[] $caps   The user's capabilities.
	 * @return string[]
	 */
	public static function for_user( string $from, string $method, array $caps ): array {
		return array_values( array_filter( S::allowed( $from, $method ), static fn( string $to ): bool => self::allowed( $to, $caps ) ) );
	}

	/**
	 * The action that follows `lwbakery_status_changed` for a status: ready, collected or delivered; else null.
	 *
	 * @param string $to Next status.
	 */
	public static function milestone( string $to ): ?string {
		return in_array( $to, array( S::READY, S::COLLECTED, S::DELIVERED ), true ) ? $to : null;
	}
}
