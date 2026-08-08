<?php
/**
 * Action/filter hooks and webhooks.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Hooks {
	/**
	 * Fire before upload completes.
	 *
	 * @param string $relative Relative path.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public static function before_upload( $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_before_upload', $relative, $user_id );
	}

	/**
	 * Fire after upload completes.
	 *
	 * @param string $relative Relative path.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public static function after_upload( $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_after_upload', $relative, $user_id );
		Activity_Log::log( 'upload', $relative, $user_id );
		self::maybe_webhook(
			'upload',
			array(
				'relative' => $relative,
				'user_id'  => $user_id,
			)
		);
	}

	/**
	 * Fire before import.
	 *
	 * @param string $relative Relative path.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public static function before_import( $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_before_import', $relative, $user_id );
	}

	/**
	 * Fire after import.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $relative    Relative path.
	 * @param int    $user_id     User ID.
	 * @return void
	 */
	public static function after_import( $attachment_id, $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_after_import', $attachment_id, $relative, $user_id );
		Activity_Log::log( 'import', $relative, $user_id, array( 'attachment_id' => $attachment_id ) );
		self::maybe_webhook(
			'import',
			array(
				'relative'      => $relative,
				'attachment_id' => $attachment_id,
				'user_id'       => $user_id,
			)
		);
	}

	/**
	 * Fire before delete.
	 *
	 * @param string $relative Relative path.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public static function before_delete( $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_before_delete', $relative, $user_id );
	}

	/**
	 * Fire after delete.
	 *
	 * @param string $relative Relative path.
	 * @param int    $user_id  User ID.
	 * @return void
	 */
	public static function after_delete( $relative, $user_id = 0 ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		do_action( 'mediupma_after_delete', $relative, $user_id );
		Activity_Log::log( 'delete', $relative, $user_id );
		self::maybe_webhook(
			'delete',
			array(
				'relative' => $relative,
				'user_id'  => $user_id,
			)
		);
	}

	/**
	 * Filter allowed extensions.
	 *
	 * @param string[] $extensions Extensions.
	 * @return string[]
	 */
	public static function allowed_extensions( $extensions ) {
		return apply_filters( 'mediupma_allowed_extensions', $extensions );
	}

	/**
	 * Filter import attachment args.
	 *
	 * @param array<string, mixed> $args     Attachment args.
	 * @param string               $relative Relative path.
	 * @return array<string, mixed>
	 */
	public static function import_attachment_args( $args, $relative ) {
		return apply_filters( 'mediupma_import_attachment_args', $args, $relative );
	}

	/**
	 * Send webhook if enabled.
	 *
	 * @param string               $event Event name.
	 * @param array<string, mixed> $data  Payload.
	 * @return void
	 */
	private static function maybe_webhook( $event, $data ) {
		if ( ! Settings::get( 'enable_webhooks', false ) ) {
			return;
		}

		$url = Settings::get( 'webhook_url', '' );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		wp_remote_post(
			$url,
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'event'     => $event,
						'data'      => $data,
						'timestamp' => gmdate( 'c' ),
						'site'      => home_url( '/' ),
					)
				),
			)
		);
	}
}
