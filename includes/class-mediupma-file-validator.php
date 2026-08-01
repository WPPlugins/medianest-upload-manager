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
	 * Allowed MIME map for wp_check_filetype().
	 *
	 * @return array<string, string>
	 */
	public static function allowed_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
		);
	}

	/**
	 * Allowed extensions (lowercase, no dot).
	 *
	 * @return string[]
	 */
	public static function allowed_extensions() {
		return array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'pdf' );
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
				__( 'Invalid file name.', 'medianest-upload-manager' )
			);
		}

		// Reject multiple extensions (e.g. file.php.jpg).
		$name_without_ext = pathinfo( $filename, PATHINFO_FILENAME );
		if ( is_string( $name_without_ext ) && false !== strpos( $name_without_ext, '.' ) ) {
			return new \WP_Error(
				'mediupma_invalid_file_type',
				__( 'File type not allowed. Only images (JPG, PNG, GIF, WebP) and PDF are permitted.', 'medianest-upload-manager' )
			);
		}

		$filetype = wp_check_filetype( $filename, self::allowed_mimes() );

		if ( empty( $filetype['ext'] ) || empty( $filetype['type'] ) ) {
			return new \WP_Error(
				'mediupma_invalid_file_type',
				__( 'File type not allowed. Only images (JPG, PNG, GIF, WebP) and PDF are permitted.', 'medianest-upload-manager' )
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
	 * Use when the on-disk path differs (e.g. chunked uploads write to *.part).
	 *
	 * @param string $abs_path        Absolute path to file on disk.
	 * @param string $intended_name   Intended final filename (e.g. photo.png).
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

		return new \WP_Error(
			'mediupma_invalid_file_type',
			__( 'File type not allowed. Only images (JPG, PNG, GIF, WebP) and PDF are permitted.', 'medianest-upload-manager' )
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
			return new \WP_Error(
				'mediupma_invalid_file',
				__( 'Could not read uploaded file.', 'medianest-upload-manager' )
			);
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
}
