<?php
/**
 * Activity / audit log.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activity_Log {
	/**
	 * Option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'mediupma_activity_log';

	/**
	 * Max entries to keep.
	 *
	 * @var int
	 */
	const MAX_ENTRIES = 500;

	/**
	 * Singleton.
	 *
	 * @var Activity_Log|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Activity_Log
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_mediupma_get_activity', array( $this, 'ajax_get_activity' ) );
	}

	/**
	 * Log an activity entry.
	 *
	 * @param string               $action   Action name.
	 * @param string               $relative Relative path.
	 * @param int                  $user_id  User ID.
	 * @param array<string, mixed> $extra    Extra data.
	 * @return void
	 */
	public static function log( $action, $relative, $user_id = 0, $extra = array() ) {
		if ( ! Settings::get( 'enable_activity_log', true ) ) {
			return;
		}

		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		$user    = get_userdata( $user_id );
		$entry   = array(
			'time'     => time(),
			'action'   => sanitize_key( $action ),
			'relative' => sanitize_text_field( $relative ),
			'user_id'  => $user_id,
			'user'     => $user ? $user->display_name : '',
			'extra'    => is_array( $extra ) ? $extra : array(),
		);

		$log   = get_option( self::OPTION_KEY, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $entry;

		if ( count( $log ) > self::MAX_ENTRIES ) {
			$log = array_slice( $log, -1 * self::MAX_ENTRIES );
		}

		update_option( self::OPTION_KEY, $log, false );
	}

	/**
	 * Get log entries.
	 *
	 * @param int $limit Limit.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_entries( $limit = 50 ) {
		$log = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}
		$log = array_reverse( $log );
		return array_slice( $log, 0, max( 1, (int) $limit ) );
	}

	/**
	 * AJAX: get activity log.
	 *
	 * @return void
	 */
	public function ajax_get_activity() {
		Capabilities::require_ajax( 'view' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		wp_send_json_success(
			array(
				'entries' => self::get_entries( 100 ),
			)
		);
	}
}
