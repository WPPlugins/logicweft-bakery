<?php
/**
 * The demo bakery's content.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Demo;

use LogicWeft\Bakery\Domain\BakeStatus;
use LogicWeft\Bakery\Domain\Method;
use LogicWeft\Bakery\Domain\OptionGroup;

/**
 * What the demo creates, as data: three option groups, four products (three made to order, each with its own
 * notice and daily limit, and one that is not), the customers, and the plan of orders over the next two weeks.
 * Names are translated once, when the demo is loaded. Everything is fictional; emails end in example.com and phone
 * numbers are from the range kept for fiction.
 */
final class DemoData {

	public const FLAVOUR = 'flavour';
	public const EXTRAS  = 'extras';
	public const MESSAGE = 'message';

	public const CAKE     = 'cake';
	public const CUPCAKES = 'cupcakes';
	public const LOAF     = 'loaf';
	public const BREAD    = 'bread';

	/**
	 * The status an order is cancelled into through WooCommerce, beside the bake statuses staff set.
	 */
	public const CANCELLED = BakeStatus::CANCELLED;

	/**
	 * Option groups by key, as OptionGroup::validate() takes them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function groups(): array {
		return array(
			self::FLAVOUR => array(
				'name'     => __( 'Flavours', 'logicweft-bakery' ),
				'label'    => __( 'Flavour', 'logicweft-bakery' ),
				'kind'     => OptionGroup::SINGLE,
				'required' => true,
				'options'  => array(
					array(
						'name'       => __( 'Vanilla', 'logicweft-bakery' ),
						'is_default' => true,
					),
					array(
						'name'  => __( 'Chocolate', 'logicweft-bakery' ),
						'price' => '2',
					),
					array( 'name' => __( 'Lemon', 'logicweft-bakery' ) ),
					array(
						'name'  => __( 'Red velvet', 'logicweft-bakery' ),
						'price' => '3',
					),
				),
			),
			self::EXTRAS  => array(
				'name'       => __( 'Extras', 'logicweft-bakery' ),
				'label'      => __( 'Extras', 'logicweft-bakery' ),
				'kind'       => OptionGroup::MULTIPLE,
				'max_select' => 3,
				'options'    => array(
					array(
						'name'  => __( 'Candles', 'logicweft-bakery' ),
						'price' => '1.5',
					),
					array(
						'name'  => __( 'Cake topper', 'logicweft-bakery' ),
						'price' => '4',
					),
					array(
						'name'  => __( 'Gift box', 'logicweft-bakery' ),
						'price' => '2.5',
					),
				),
			),
			self::MESSAGE => array(
				'name'       => __( 'Cake message', 'logicweft-bakery' ),
				'label'      => __( 'Message on the cake', 'logicweft-bakery' ),
				'kind'       => OptionGroup::TEXT,
				'required'   => false,
				'max_length' => 40,
			),
		);
	}

	/**
	 * Products by key: name, short description, price or sizes with prices, made to order, notice in minutes
	 * (0 = the bakery's usual notice), daily limit and option group keys.
	 *
	 * @return array<string, array{name: string, about: string, price: string, sizes: array<string, string>, made: bool, notice: int, limit: int, groups: string[]}>
	 */
	public static function products(): array {
		return array(
			self::CAKE     => array(
				'name'   => __( 'Celebration cake', 'logicweft-bakery' ),
				'about'  => __( 'Three layers, made for your day. Choose the size, the flavour and a message.', 'logicweft-bakery' ),
				'price'  => '',
				'sizes'  => array(
					__( '6 inch', 'logicweft-bakery' )  => '28',
					__( '8 inch', 'logicweft-bakery' )  => '38',
					__( '10 inch', 'logicweft-bakery' ) => '52',
				),
				'made'   => true,
				'notice' => 4320,
				'limit'  => 4,
				'groups' => array( self::FLAVOUR, self::EXTRAS, self::MESSAGE ),
			),
			self::CUPCAKES => array(
				'name'   => __( 'Cupcake box (6)', 'logicweft-bakery' ),
				'about'  => __( 'Six cupcakes in one flavour, baked the morning you collect them.', 'logicweft-bakery' ),
				'price'  => '15',
				'sizes'  => array(),
				'made'   => true,
				'notice' => 1440,
				'limit'  => 10,
				'groups' => array( self::FLAVOUR ),
			),
			self::LOAF     => array(
				'name'   => __( 'Lemon drizzle loaf', 'logicweft-bakery' ),
				'about'  => __( 'A whole loaf cake, baked to order.', 'logicweft-bakery' ),
				'price'  => '9.5',
				'sizes'  => array(),
				'made'   => true,
				'notice' => 0,
				'limit'  => 6,
				'groups' => array(),
			),
			self::BREAD    => array(
				'name'   => __( 'Sourdough loaf', 'logicweft-bakery' ),
				'about'  => __( 'Baked every morning. No need to order ahead.', 'logicweft-bakery' ),
				'price'  => '4.8',
				'sizes'  => array(),
				'made'   => false,
				'notice' => 0,
				'limit'  => 0,
				'groups' => array(),
			),
		);
	}

	/**
	 * The orders: days from today (moved on to the next open day), method, the bake status they end in, cash on
	 * delivery, and the lines as [product key, size index or -1, quantity, flavour index or -1, extras indexes,
	 * message]. Day 5 fills the celebration cake's daily limit.
	 *
	 * @return array<int, array{day: int, method: string, status: string, cod: bool, lines: array<int, array{0: string, 1: int, 2: int, 3: int, 4: int[], 5: string}>}>
	 */
	public static function plan(): array {
		$p = Method::PICKUP;
		$d = Method::DELIVERY;
		return array(
			self::order( 0, $p, BakeStatus::COLLECTED, array( array( self::CUPCAKES, -1, 1, 1, array(), '' ) ) ),
			self::order( 0, $d, BakeStatus::DELIVERED, array( array( self::CAKE, 1, 1, 0, array( 0 ), __( 'Happy 30th Maya', 'logicweft-bakery' ) ) ) ),
			self::order( 0, $p, BakeStatus::READY, array( array( self::LOAF, -1, 1, -1, array(), '' ), array( self::BREAD, -1, 2, -1, array(), '' ) ) ),
			self::order( 0, $p, BakeStatus::IN_PROGRESS, array( array( self::CAKE, 0, 1, 1, array(), __( 'Congratulations Sam & Jo', 'logicweft-bakery' ) ) ), true ),
			self::order( 1, $p, BakeStatus::IN_PROGRESS, array( array( self::CUPCAKES, -1, 2, 0, array(), '' ) ) ),
			self::order( 1, $d, BakeStatus::NEW, array( array( self::CAKE, 2, 1, 3, array( 1, 2 ), __( 'Happy Birthday Grandma', 'logicweft-bakery' ) ) ) ),
			self::order( 1, $p, BakeStatus::NEW, array( array( self::LOAF, -1, 1, -1, array(), '' ) ) ),
			self::order( 2, $p, BakeStatus::NEW, array( array( self::CAKE, 1, 1, 2, array(), '' ) ), true ),
			self::order( 3, $d, BakeStatus::NEW, array( array( self::CUPCAKES, -1, 3, 1, array(), '' ) ) ),
			self::order( 4, $p, self::CANCELLED, array( array( self::CAKE, 0, 1, 0, array(), '' ) ) ),
			self::order( 5, $p, BakeStatus::NEW, array( array( self::CAKE, 1, 2, 0, array( 0 ), '' ) ) ),
			self::order( 5, $d, BakeStatus::NEW, array( array( self::CAKE, 2, 1, 1, array(), __( 'Good luck Priya!', 'logicweft-bakery' ) ) ) ),
			self::order( 5, $p, BakeStatus::NEW, array( array( self::CAKE, 0, 1, 2, array(), '' ), array( self::BREAD, -1, 1, -1, array(), '' ) ) ),
			self::order( 7, $p, BakeStatus::NEW, array( array( self::CAKE, 1, 1, 3, array( 2 ), '' ), array( self::CUPCAKES, -1, 1, 0, array(), '' ) ) ),
			self::order( 9, $d, BakeStatus::NEW, array( array( self::LOAF, -1, 2, -1, array(), '' ) ) ),
			self::order( 12, $p, BakeStatus::NEW, array( array( self::CAKE, 2, 1, 0, array( 0, 1 ), __( 'Just married', 'logicweft-bakery' ) ) ) ),
		);
	}

	/**
	 * The staff changes that take a new order to a status.
	 *
	 * @param string $status The status the order ends in.
	 * @return string[]
	 */
	public static function path( string $status ): array {
		return match ( $status ) {
			BakeStatus::IN_PROGRESS => array( BakeStatus::IN_PROGRESS ),
			BakeStatus::READY       => array( BakeStatus::IN_PROGRESS, BakeStatus::READY ),
			BakeStatus::COLLECTED   => array( BakeStatus::IN_PROGRESS, BakeStatus::READY, BakeStatus::COLLECTED ),
			BakeStatus::DELIVERED   => array( BakeStatus::IN_PROGRESS, BakeStatus::READY, BakeStatus::DELIVERED ),
			default                 => array(),
		};
	}

	/**
	 * Customers: first name, last name.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function customers(): array {
		return array(
			array( 'Asha', 'Rao' ),
			array( 'Tom', 'Becker' ),
			array( 'Mei', 'Lin' ),
			array( 'Kwame', 'Mensah' ),
			array( 'Sofia', 'Garcia' ),
			array( 'Liam', 'Byrne' ),
			array( 'Fatima', 'Khan' ),
			array( 'Noah', 'Williams' ),
			array( 'Yuki', 'Tanaka' ),
			array( 'Elena', 'Rossi' ),
			array( 'Omar', 'Haddad' ),
			array( 'Priya', 'Nair' ),
			array( 'Jonas', 'Berg' ),
			array( 'Grace', 'Okafor' ),
			array( 'Lucas', 'Martin' ),
			array( 'Hannah', 'Schmidt' ),
		);
	}

	/**
	 * Street names for the demo addresses.
	 *
	 * @return string[]
	 */
	public static function streets(): array {
		return array( 'Orchard Road', 'Mill Lane', 'Station Road', 'Church Street', 'Park Avenue', 'Victoria Road' );
	}

	/**
	 * A customer's demo email.
	 *
	 * @param int $index Customer index.
	 */
	public static function email( int $index ): string {
		$customers = self::customers();
		$customer  = $customers[ $index % count( $customers ) ];
		return strtolower( $customer[0] . '.' . $customer[1] ) . '.bakery-demo@example.com';
	}

	/**
	 * A fictional phone number (the UK range kept for drama, 07700 900000 to 900999).
	 *
	 * @param int $index Customer index.
	 */
	public static function phone( int $index ): string {
		return '07700 900' . str_pad( (string) ( 100 + ( $index * 37 ) % 900 ), 3, '0', STR_PAD_LEFT );
	}

	/**
	 * One planned order.
	 *
	 * @param int                                                                       $day    Days from today.
	 * @param string                                                                    $method `pickup` or `delivery`.
	 * @param string                                                                    $status The status it ends in.
	 * @param array<int, array{0: string, 1: int, 2: int, 3: int, 4: int[], 5: string}> $lines  Lines.
	 * @param bool                                                                      $cod    Cash on delivery.
	 * @return array{day: int, method: string, status: string, cod: bool, lines: array<int, array{0: string, 1: int, 2: int, 3: int, 4: int[], 5: string}>}
	 */
	private static function order( int $day, string $method, string $status, array $lines, bool $cod = false ): array {
		return array(
			'day'    => $day,
			'method' => $method,
			'status' => $status,
			'cod'    => $cod,
			'lines'  => $lines,
		);
	}
}
