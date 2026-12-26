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

		$url = self::sanitize_webhook_url( $url );
		if ( '' === $url ) {
			return;
		}

		wp_safe_remote_post(
			$url,
			array(
				'timeout'            => 5,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
				'headers'            => array( 'Content-Type' => 'application/json' ),
				'body'               => wp_json_encode(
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

	/**
	 * Allow only public HTTP(S) webhook URLs.
	 *
	 * @param string $url Raw URL.
	 * @return string Safe URL or empty string.
	 */
	public static function sanitize_webhook_url( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$validated = wp_http_validate_url( $url );
		if ( ! is_string( $validated ) || '' === $validated ) {
			return '';
		}

		$parts = wp_parse_url( $validated );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		$host = strtolower( (string) $parts['host'] );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return '';
		}

		$ips = array();
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips[] = $host;
		} else {
			$resolved = gethostbynamel( $host );
			if ( is_array( $resolved ) ) {
				$ips = $resolved;
			}
		}

		foreach ( $ips as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return '';
			}
		}

		return $validated;
	}
}
