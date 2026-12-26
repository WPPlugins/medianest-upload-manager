<?php
/**
 * REST API endpoints.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rest_API {
	/**
	 * Namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'mediupma/v1';

	/**
	 * Singleton.
	 *
	 * @var Rest_API|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Rest_API
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ! Settings::get( 'enable_rest_api', true ) ) {
			return;
		}

		register_rest_route(
			self::NAMESPACE,
			'/files',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_files' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_files' ),
				'permission_callback' => array( $this, 'can_import' ),
				'args'                => array(
					'relatives' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/files/(?P<path>.+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'download_file' ),
					'permission_callback' => array( $this, 'can_view' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_file' ),
					'permission_callback' => array( $this, 'can_delete' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/activity',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_activity' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_settings' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Permission: view.
	 *
	 * @return bool
	 */
	public function can_view() {
		return Capabilities::can( 'view' );
	}

	/**
	 * Permission: import.
	 *
	 * @return bool
	 */
	public function can_import() {
		return Capabilities::can( 'import' );
	}

	/**
	 * Permission: delete.
	 *
	 * @return bool
	 */
	public function can_delete() {
		return Capabilities::can( 'delete' );
	}

	/**
	 * GET /files
	 *
	 * @return \WP_REST_Response
	 */
	public function get_files() {
		$base = Paths::base_dir();
		if ( is_wp_error( $base ) ) {
			return new \WP_REST_Response( array( 'message' => $base->get_error_message() ), 500 );
		}

		$tree = Tree::build_tree( $base, $base );
		return new \WP_REST_Response( array( 'tree' => $tree ), 200 );
	}

	/**
	 * POST /import
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function import_files( $request ) {
		$relatives = $request->get_param( 'relatives' );
		if ( ! is_array( $relatives ) ) {
			return new \WP_REST_Response( array( 'message' => __( 'Invalid request.', 'medianest-upload-manager' ) ), 400 );
		}

		$results = Importer::import_bulk( $relatives );
		return new \WP_REST_Response( $results, 200 );
	}

	/**
	 * GET /files/{path}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return void
	 */
	public function download_file( $request ) {
		File_Server::output_file( (string) $request->get_param( 'path' ) );
	}

	/**
	 * DELETE /files/{path}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function delete_file( $request ) {
		$path   = (string) $request->get_param( 'path' );
		$result = File_Manager::delete_item( $path );

		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response( array( 'message' => $result->get_error_message() ), 400 );
		}

		return new \WP_REST_Response( array( 'message' => __( 'Deleted successfully.', 'medianest-upload-manager' ) ), 200 );
	}

	/**
	 * GET /activity
	 *
	 * @return \WP_REST_Response
	 */
	public function get_activity() {
		return new \WP_REST_Response( array( 'entries' => Activity_Log::get_entries( 100 ) ), 200 );
	}

	/**
	 * GET /settings
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		$s = Settings::get_all();
		unset( $s['webhook_url'] );
		return new \WP_REST_Response( $s, 200 );
	}
}
