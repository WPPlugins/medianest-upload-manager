<?php
/**
 * Allowed file type validation (extension + content).
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class File_Validator {
	/**
	 * Full MIME map for all supported types.
	 *
	 * @return array<string, string>
	 */
	public static function all_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
			'mp4|m4v'      => 'video/mp4',
			'webm'         => 'video/webm',
			'mp3'          => 'audio/mpeg',
			'wav'          => 'audio/wav',
		);
	}

	/**
	 * Allowed MIME map filtered by settings.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_mimes() {
		$all      = self::all_mimes();
		$allowed  = self::allowed_extensions();
		$filtered = array();

		foreach ( $all as $ext_group => $mime ) {
			$parts = explode( '|', $ext_group );
			foreach ( $parts as $ext ) {
				if ( in_array( $ext, $allowed, true ) ) {
					$filtered[ $ext_group ] = $mime;
					break;
				}
			}
		}

		return $filtered;
	}

	/**
	 * Allowed extensions (lowercase, no dot).
	 *
	 * @return string[]
	 */
	public static function allowed_extensions() {
		$defaults = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'pdf' );
		$from_settings = Settings::get( 'allowed_extensions', $defaults );
		if ( ! is_array( $from_settings ) || empty( $from_settings ) ) {
			$from_settings = $defaults;
		}

		$exts = array_values(
			array_unique(
				array_map(
					static function ( $ext ) {
						return strtolower( sanitize_key( (string) $ext ) );
					},
					$from_settings
				)
			)
		);

		return Hooks::allowed_extensions( $exts );
	}

	/**
	 * Validate filename extension against whitelist.
	 *
	 * @param string $filename File name or path (basename used).
	 * @return array{ext: string, type: string}|\WP_Error
	 */
	public static function validate_filename( $filename ) {
		$filename = basename( (string) $filename );

		if ( '' === $filename ) {
			return new \WP_Error(
				'mediupma_invalid_file_type',
				self::type_error_message()
			);
		}

		$name_without_ext = pathinfo( $filename, PATHINFO_FILENAME );
		if ( is_string( $name_without_ext ) && false !== strpos( $name_without_ext, '.' ) ) {
			return new \WP_Error(
				'mediupma_invalid_file_type',
				self::type_error_message()
			);
		}

		$filetype = wp_check_filetype( $filename, self::allowed_mimes() );

		if ( empty( $filetype['ext'] ) || empty( $filetype['type'] ) ) {
			return new \WP_Error(
				'mediupma_invalid_file_type',
				self::type_error_message()
			);
		}

		return array(
			'ext'  => $filetype['ext'],
			'type' => $filetype['type'],
		);
	}

	/**
	 * Validate file on disk (extension + MIME/content).
	 *
	 * @param string $abs_path Absolute path to file.
	 * @return array{ext: string, type: string}|\WP_Error
	 */
	public static function validate_file( $abs_path ) {
		return self::validate_upload( $abs_path, basename( (string) $abs_path ) );
	}

	/**
	 * Validate upload temp/final file using the intended filename for extension checks.
	 *
	 * @param string $abs_path      Absolute path to file on disk.
	 * @param string $intended_name Intended final filename.
	 * @return array{ext: string, type: string}|\WP_Error
	 */
	public static function validate_upload( $abs_path, $intended_name ) {
		if ( ! is_string( $abs_path ) || '' === $abs_path || ! is_file( $abs_path ) || ! is_readable( $abs_path ) ) {
			return new \WP_Error(
				'mediupma_invalid_file',
				__( 'File not found or not readable.', 'medianest-upload-manager' )
			);
		}

		$filetype = self::validate_filename( $intended_name );
		if ( is_wp_error( $filetype ) ) {
			return $filetype;
		}

		$content_check = self::validate_file_contents( $abs_path, $filetype['type'] );
		if ( is_wp_error( $content_check ) ) {
			return $content_check;
		}

		return $filetype;
	}

	/**
	 * Generic type error message.
	 *
	 * @return string
	 */
	private static function type_error_message() {
		$exts = implode( ', ', self::allowed_extensions() );
		return sprintf(
			/* translators: %s: comma-separated extensions */
			__( 'File type not allowed. Allowed extensions: %s', 'medianest-upload-manager' ),
			$exts
		);
	}

	/**
	 * Verify file content matches declared MIME type.
	 *
	 * @param string $abs_path Absolute file path.
	 * @param string $mime     Expected MIME from extension check.
	 * @return true|\WP_Error
	 */
	private static function validate_file_contents( $abs_path, $mime ) {
		if ( 0 === strpos( $mime, 'image/' ) ) {
			return self::validate_image_contents( $abs_path, $mime );
		}

		if ( 'application/pdf' === $mime ) {
			return self::validate_pdf_contents( $abs_path );
		}

		if ( 0 === strpos( $mime, 'video/' ) || 0 === strpos( $mime, 'audio/' ) ) {
			return self::validate_media_contents( $abs_path, $mime );
		}

		return new \WP_Error(
			'mediupma_invalid_file_type',
			self::type_error_message()
		);
	}

	/**
	 * Validate image using WordPress image MIME detection.
	 *
	 * @param string $abs_path Absolute file path.
	 * @param string $mime     Expected MIME.
	 * @return true|\WP_Error
	 */
	private static function validate_image_contents( $abs_path, $mime ) {
		$detected = wp_get_image_mime( $abs_path );

		if ( ! $detected || ! in_array( $detected, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return new \WP_Error(
				'mediupma_invalid_file_content',
				__( 'File content does not match an allowed image type.', 'medianest-upload-manager' )
			);
		}

		if ( $detected !== $mime ) {
			return new \WP_Error(
				'mediupma_invalid_file_content',
				__( 'File extension does not match file content.', 'medianest-upload-manager' )
			);
		}

		return true;
	}

	/**
	 * Validate PDF magic bytes.
	 *
	 * @param string $abs_path Absolute file path.
	 * @return true|\WP_Error
	 */
	private static function validate_pdf_contents( $abs_path ) {
		$handle = fopen( $abs_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return new \WP_Error( 'mediupma_invalid_file', __( 'Could not read uploaded file.', 'medianest-upload-manager' ) );
		}

		$header = fread( $handle, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( ! is_string( $header ) || '%PDF-' !== $header ) {
			return new \WP_Error(
				'mediupma_invalid_file_content',
				__( 'File content does not match a valid PDF.', 'medianest-upload-manager' )
			);
		}

		return true;
	}

	/**
	 * Basic validation for audio/video files.
	 *
	 * @param string $abs_path Absolute file path.
	 * @param string $mime     Expected MIME.
	 * @return true|\WP_Error
	 */
	private static function validate_media_contents( $abs_path, $mime ) {
		$detected = wp_check_filetype( basename( $abs_path ), array( basename( $abs_path ) => $mime ) );
		if ( empty( $detected['type'] ) ) {
			$filetype = wp_check_filetype( $abs_path, self::allowed_mimes() );
			if ( empty( $filetype['type'] ) || $filetype['type'] !== $mime ) {
				return new \WP_Error(
					'mediupma_invalid_file_content',
					__( 'File content does not match an allowed media type.', 'medianest-upload-manager' )
				);
			}
		}

		$size = filesize( $abs_path );
		if ( false === $size || $size <= 0 ) {
			return new \WP_Error( 'mediupma_invalid_file', __( 'File is empty or unreadable.', 'medianest-upload-manager' ) );
		}

		return true;
	}

	/**
	 * Check if file is previewable as image.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	public static function is_previewable_image( $mime ) {
		return is_string( $mime ) && 0 === strpos( $mime, 'image/' );
	}

	/**
	 * Check if file is previewable as PDF.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	public static function is_previewable_pdf( $mime ) {
		return 'application/pdf' === $mime;
	}
}
