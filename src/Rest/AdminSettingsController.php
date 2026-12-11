<?php
/**
 * The schema-driven settings route.
 *
 * @package LogicWeft\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\Bakery\Rest;

use LogicWeft\Bakery\Extend\Api;
use LogicWeft\Bakery\Install\Roles;
use LogicWeft\Bakery\Options\Admin\SettingsLabels;
use LogicWeft\Bakery\Settings\Settings;
use LogicWeft\Bakery\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET admin/settings` returns every tab and field from Settings::tabs() and Settings::fields() (fields other
 * plugins add through `lwbakery_settings_tabs` and `lwbakery_settings_schema` included) with labels, current
 * values and a `version` (a hash of the values, so no extra option is stored); `PUT admin/settings` saves
 * `values`, each sanitized by its field, and refuses a stale `version` with 409. The admin Settings screen renders
 * only this, so every setting has a screen.
 */
final class AdminSettingsController {

	/**
	 * Hooks the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_SETTINGS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/settings',
			array(
				AdminResponses::route( 'GET', array( self::class, 'get' ), $perm ),
				AdminResponses::route(
					'PUT',
					array( self::class, 'save' ),
					$perm,
					Input::rest_args(
						array(
							'values'  => array(
								'type'       => 'object',
								'required'   => true,
								'properties' => self::input_schema( Settings::fields() ),
							),
							'version' => array(
								'type'     => 'key',
								'max'      => 32,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * Input fields for the settings schema (each value is then sanitized again by Settings::sanitize()).
	 *
	 * @param array<string, array<string, mixed>> $fields Settings schema.
	 * @return array<string, array<string, mixed>>
	 */
	public static function input_schema( array $fields ): array {
		$out = array();
		foreach ( $fields as $key => $field ) {
			$out[ $key ] = match ( (string) ( $field['type'] ?? 'text' ) ) {
				'bool'     => array( 'type' => 'bool' ),
				'int'      => array_filter(
					array(
						'type' => 'int',
						'min'  => $field['min'] ?? null,
						'max'  => $field['max'] ?? null,
					),
					static fn( $v ): bool => null !== $v
				),
				'choice'   => array(
					'type' => 'key',
					'enum' => array_values( array_map( 'strval', (array) ( $field['choices'] ?? array() ) ) ),
				),
				'multi'    => array(
					'type'  => 'list',
					'max'   => count( (array) ( $field['choices'] ?? array() ) ),
					'items' => array(
						'type' => 'key',
						'enum' => array_values( array_map( 'strval', (array) ( $field['choices'] ?? array() ) ) ),
					),
				),
				'weekdays' => array(
					'type'  => 'list',
					'max'   => count( Settings::WEEKDAYS ),
					'items' => array(
						'type' => 'int',
						'min'  => 0,
						'max'  => 6,
					),
				),
				'windows'  => array(
					'type'  => 'list',
					'max'   => (int) ( $field['max'] ?? Settings::MAX_WINDOWS ),
					'items' => array(
						'type' => 'text',
						'max'  => 20,
					),
				),
				'lines'    => array(
					'type'  => 'list',
					'max'   => (int) ( $field['max'] ?? 50 ),
					'items' => array(
						'type' => 'text',
						'max'  => 190,
					),
				),
				'textarea' => array(
					'type' => 'textarea',
					'max'  => (int) ( $field['max'] ?? 1000 ),
				),
				'time'     => array(
					'type' => 'text',
					'max'  => 5,
				),
				'slug'     => array(
					'type' => 'text',
					'max'  => 60,
				),
				default    => array(
					'type' => 'text',
					'max'  => 500,
				),
			};
		}
		return $out;
	}

	/**
	 * GET admin/settings.
	 */
	public static function get(): WP_REST_Response {
		return AdminResponses::ok( self::payload() );
	}

	/**
	 * PUT admin/settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		if ( (string) $request->get_param( 'version' ) !== self::version( Settings::all() ) ) {
			return AdminResponses::conflict( self::payload() );
		}
		Settings::update( array_filter( (array) $request->get_param( 'values' ), static fn( $v ): bool => null !== $v ) );
		return AdminResponses::ok( self::payload() );
	}

	/**
	 * Tabs, fields with labels, values and version.
	 *
	 * @return array{tabs: array<int, array{id: string, label: string}>, fields: array<int, array<string, mixed>>, values: array<string, mixed>, version: string}
	 */
	public static function payload(): array {
		$tabs = array();
		foreach ( Settings::tabs() as $id => $label ) {
			$tabs[] = array(
				'id'    => (string) $id,
				'label' => (string) $label,
			);
		}
		$fields = array();
		foreach ( Settings::fields() as $key => $field ) {
			$fields[] = SettingsLabels::describe( (string) $key, $field );
		}
		$values = Settings::all();
		return array(
			'tabs'    => $tabs,
			'fields'  => $fields,
			'values'  => $values,
			'version' => self::version( $values ),
		);
	}

	/**
	 * A version for a set of values: changes whenever any value does.
	 *
	 * @param array<string, mixed> $values Values.
	 */
	public static function version( array $values ): string {
		ksort( $values );
		return substr( md5( (string) wp_json_encode( $values ) ), 0, 12 );
	}
}
