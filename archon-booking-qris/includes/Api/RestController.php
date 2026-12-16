<?php
/**
 * REST API controller for slots lookup and booking creation.
 *
 * @package ArchonDigital\BookingQris\Api
 */

namespace ArchonDigital\BookingQris\Api;

use ArchonDigital\BookingQris\Services\QueueService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles archon-bq/v1 REST endpoints.
 */
final class RestController {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	public const API_NAMESPACE = 'archon-bq/v1';

	/**
	 * Queue & booking domain service.
	 *
	 * @var QueueService
	 */
	private QueueService $queue_service;

	/**
	 * Inject QueueService dependency.
	 *
	 * @param QueueService $queue_service Queue service instance.
	 */
	public function __construct( QueueService $queue_service ) {
		$this->queue_service = $queue_service;
	}

	/**
	 * Hook REST route registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register GET /slots and POST /bookings routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::API_NAMESPACE,
			'/slots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_slots' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ): bool {
							return is_numeric( $value ) && (int) $value > 0;
						},
					),
					'date'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ): bool {
							return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( $value ) );
						},
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_booking' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service_id'     => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'booking_date'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'slot_time'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'customer_name'  => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'customer_phone' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'customer_email' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);
	}

	/**
	 * Handle GET /wp-json/archon-bq/v1/slots.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_slots( WP_REST_Request $request ) {
		$service_id = absint( $request->get_param( 'service_id' ) );
		$date       = trim( sanitize_text_field( (string) $request->get_param( 'date' ) ) );

		$result = $this->queue_service->get_available_slots( $service_id, $date );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handle POST /wp-json/archon-bq/v1/bookings.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_booking( WP_REST_Request $request ) {
		$payload = array(
			'service_id'     => $request->get_param( 'service_id' ),
			'booking_date'   => $request->get_param( 'booking_date' ),
			'slot_time'      => $request->get_param( 'slot_time' ),
			'customer_name'  => $request->get_param( 'customer_name' ),
			'customer_phone' => $request->get_param( 'customer_phone' ),
			'customer_email' => $request->get_param( 'customer_email' ),
		);

		$result = $this->queue_service->create_booking( $payload );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 201 );
	}
}
