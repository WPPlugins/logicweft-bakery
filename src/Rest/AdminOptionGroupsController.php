<?php
/**
 * Admin option group routes.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Domain\OptionGroup;
use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\OptionGroupRepository;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/option-groups` and `GET/PUT/DELETE admin/option-groups/{id}` (capability
 * `lwbakery_manage_options`): the reusable option groups with their options, as docs/rest.md `OptionGroup`. The
 * route arguments only clean the request (types, sizes, unknown keys dropped); the rules of a group are
 * Domain\OptionGroup::validate(), whose field => code array is the `data.errors` of `400 lwbakery_invalid`.
 */
final class AdminOptionGroupsController {

	/**
	 * Longest text the routes read; the domain objects set the real limits and answer `too_long`.
	 */
	private const MAX_TEXT = 1000;

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_OPTIONS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/option-groups',
			array(
				AdminResponses::route( 'GET', array( self::class, 'index' ), $perm ),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( false ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/option-groups/(?P<id>\d+)',
			array(
				AdminResponses::route( 'GET', array( self::class, 'show' ), $perm, AdminResponses::id_arg() ),
				AdminResponses::route( 'PUT', array( self::class, 'update' ), $perm, AdminResponses::id_arg() + Input::rest_args( self::schema( true ) ) ),
				AdminResponses::route(
					'DELETE',
					array( self::class, 'delete' ),
					$perm,
					AdminResponses::id_arg() + Input::rest_args(
						array(
							'version' => array(
								'type'     => 'int',
								'min'      => 1,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * The fields of a group.
	 *
	 * @param bool $versioned Whether `version` is required (a change to an existing group).
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $versioned ): array {
		$text = array(
			'type' => 'text',
			'max'  => self::MAX_TEXT,
		);
		return array(
			'name'       => $text,
			'label'      => $text,
			'kind'       => array(
				'type' => 'key',
				'max'  => 32,
			),
			'required'   => array( 'type' => 'bool' ),
			'min_select' => array( 'type' => 'int' ),
			'max_select' => array( 'type' => 'int' ),
			'max_length' => array( 'type' => 'int' ),
			'price'      => array(
				'type' => 'text',
				'max'  => 40,
			),
			'sort_order' => array( 'type' => 'int' ),
			'active'     => array( 'type' => 'bool' ),
			'options'    => array(
				'type'  => 'list',
				'max'   => OptionGroup::MAX_OPTIONS,
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array( 'type' => 'int' ),
						'name'       => $text,
						'price'      => array(
							'type' => 'text',
							'max'  => 40,
						),
						'is_default' => array( 'type' => 'bool' ),
						'sort_order' => array( 'type' => 'int' ),
						'active'     => array( 'type' => 'bool' ),
					),
				),
			),
			'version'    => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => $versioned,
			),
		);
	}

	/**
	 * GET admin/option-groups: every group with its options, and the store's currency for the price fields.
	 */
	public static function index(): WP_REST_Response {
		return AdminResponses::ok(
			array(
				'groups'   => array_map( static fn( OptionGroup $group ): array => $group->to_array(), ( new OptionGroupRepository() )->all() ),
				'currency' => array(
					'code'     => (string) get_woocommerce_currency(),
					'symbol'   => html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'decimals' => (int) wc_get_price_decimals(),
				),
			)
		);
	}

	/**
	 * GET admin/option-groups/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function show( WP_REST_Request $request ) {
		$group = ( new OptionGroupRepository() )->find( (int) $request['id'] );
		return null === $group ? AdminResponses::not_found() : AdminResponses::ok( $group->to_array() );
	}

	/**
	 * POST admin/option-groups. A group sent without `sort_order` goes after the last one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$repo = new OptionGroupRepository();
		$data = self::data( $request );
		if ( ! isset( $data['sort_order'] ) ) {
			$data['sort_order'] = $repo->next_sort_order();
		}
		$errors = array();
		foreach ( (array) ( $data['options'] ?? array() ) as $position => $option ) {
			if ( is_array( $option ) && (int) ( $option['id'] ?? 0 ) > 0 ) {
				$errors[ 'options.' . $position . '.id' ] = 'invalid'; // A new group's options are new too.
			}
		}
		[ $group, $invalid ] = OptionGroup::validate( $data );
		if ( null === $group || array() !== $errors ) {
			return AdminResponses::invalid( $invalid + $errors );
		}
		$saved = $repo->create( $group );
		return $saved instanceof WP_Error ? $saved : AdminResponses::ok( $saved->to_array(), 201 );
	}

	/**
	 * PUT admin/option-groups/{id}: the group with its full list of options. A field the request leaves out keeps
	 * its value, so a screen can move a group by sending only `sort_order` and `version`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new OptionGroupRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( $current->to_array() );
		}
		$data   = self::data( $request ) + $current->to_array(); // A field left out keeps its value.
		$errors = array();
		$seen   = array();
		foreach ( (array) ( $data['options'] ?? array() ) as $position => $option ) {
			$id = is_array( $option ) ? (int) ( $option['id'] ?? 0 ) : 0;
			if ( $id > 0 && ( null === $current->option( $id ) || isset( $seen[ $id ] ) ) ) {
				$errors[ 'options.' . $position . '.id' ] = 'invalid'; // Not an option of this group, or sent twice.
			}
			$seen[ $id ] = true;
		}
		[ $group, $invalid ] = OptionGroup::validate( $data, $current->id, $current->version );
		if ( null === $group || array() !== $errors ) {
			return AdminResponses::invalid( $invalid + $errors );
		}
		$saved = $repo->update( $group, $version );
		return $saved instanceof WP_Error ? $saved : AdminResponses::ok( $saved->to_array() );
	}

	/**
	 * DELETE admin/option-groups/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$deleted = ( new OptionGroupRepository() )->delete( $id, (int) $request->get_param( 'version' ) );
		if ( $deleted instanceof WP_Error ) {
			return $deleted;
		}
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * The group fields the request sent (those it left out are absent, so the domain's defaults apply).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function data( WP_REST_Request $request ): array {
		$data = array();
		foreach ( array_keys( self::schema( false ) ) as $key ) {
			$value = $request->get_param( $key );
			if ( 'version' !== $key && null !== $value ) {
				$data[ $key ] = $value;
			}
		}
		return $data;
	}
}
