<?php
/**
 * Capability checks for plugin actions.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Capabilities {
	/**
	 * Custom manage capability.
	 *
	 * @var string
	 */
	const CAP_MANAGE = 'manage_medianest_uploads';

	/**
	 * Register custom capability on admin roles.
	 *
	 * @return void
	 */
	public static function register() {
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( self::CAP_MANAGE ) ) {
			$admin->add_cap( self::CAP_MANAGE );
		}
	}

	/**
	 * Check if user can perform an action.
	 *
	 * @param string   $action  Action: upload, import, delete, manage, view.
	 * @param int|null $user_id User ID.
	 * @return bool
	 */
	public static function can( $action, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}

		$can = false;

		switch ( $action ) {
			case 'manage':
				$can = user_can( $user_id, 'manage_options' ) || user_can( $user_id, self::CAP_MANAGE );
				break;
			case 'upload':
				$can = self::user_has_role_setting( $user_id, 'roles_upload' ) || user_can( $user_id, 'upload_files' );
				break;
			case 'import':
				$can = self::user_has_role_setting( $user_id, 'roles_import' ) || user_can( $user_id, 'upload_files' );
				break;
			case 'delete':
				$can = self::user_has_role_setting( $user_id, 'roles_delete' ) || user_can( $user_id, 'delete_posts' );
				break;
			case 'view':
				$can = self::can( 'upload', $user_id ) || self::can( 'import', $user_id );
				break;
			default:
				$can = user_can( $user_id, 'upload_files' );
		}

		/**
		 * Filter whether a user can perform a MediaNest action.
		 *
		 * @param bool   $can     Whether allowed.
		 * @param int    $user_id User ID.
		 * @param string $action  Action name.
		 */
		return (bool) apply_filters( 'mediupma_can_manage', $can, $user_id, $action );
	}

	/**
	 * Check user role against settings.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Settings key for roles.
	 * @return bool
	 */
	private static function user_has_role_setting( $user_id, $key ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_array( $user->roles ) ) {
			return false;
		}

		$allowed = Settings::get( $key, array() );
		if ( ! is_array( $allowed ) ) {
			return false;
		}

		return (bool) array_intersect( $user->roles, $allowed );
	}

	/**
	 * Require capability or send JSON error.
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	public static function require_ajax( $action ) {
		if ( ! self::can( $action ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ),
				403
			);
		}
	}
}
