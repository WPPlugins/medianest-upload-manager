<?php
/**
 * Frontend shortcode upload.
 *
 * @package Mediupma
 */

namespace Mediupma;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Frontend {
	/**
	 * Singleton.
	 *
	 * @var Frontend|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Frontend
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'medianest_upload', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_ajax_mediupma_frontend_upload', array( $this, 'ajax_frontend_upload' ) );
	}

	/**
	 * Register frontend assets.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'mediupma-frontend',
			MEDIUPMA_PLUGIN_URL . 'assets/admin.css',
			array(),
			MEDIUPMA_VERSION
		);

		wp_register_script(
			'mediupma-frontend',
			MEDIUPMA_PLUGIN_URL . 'assets/frontend.js',
			array( 'jquery' ),
			MEDIUPMA_VERSION,
			true
		);
	}

	/**
	 * Render upload shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Please log in to upload files.', 'medianest-upload-manager' ) . '</p>';
		}

		$atts = shortcode_atts(
			array(
				'folder' => '',
				'roles'  => '',
			),
			$atts,
			'medianest_upload'
		);

		if ( ! $this->user_can_frontend_upload( $atts['roles'] ) ) {
			return '<p>' . esc_html__( 'You do not have permission to upload files.', 'medianest-upload-manager' ) . '</p>';
		}

		wp_enqueue_style( 'mediupma-frontend' );
		wp_enqueue_script( 'mediupma-frontend' );

		wp_localize_script(
			'mediupma-frontend',
			'MEDIUPMA_FRONT',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( Admin::NONCE_ACTION ),
				'targetFolder' => sanitize_text_field( $atts['folder'] ),
				'allowedExt'   => implode( ',', File_Validator::allowed_extensions() ),
				'i18n'         => array(
					'uploading' => __( 'Uploading...', 'medianest-upload-manager' ),
					'success'   => __( 'Upload complete.', 'medianest-upload-manager' ),
					'error'     => __( 'Upload failed.', 'medianest-upload-manager' ),
					'select'    => __( 'Select files', 'medianest-upload-manager' ),
				),
			)
		);

		ob_start();
		?>
		<div class="mediupma-frontend-wrap">
			<input type="file" class="mediupma-frontend-input" multiple accept="<?php echo esc_attr( $this->accept_attr() ); ?>" />
			<button type="button" class="button mediupma-frontend-btn"><?php esc_html_e( 'Select files', 'medianest-upload-manager' ); ?></button>
			<div class="mediupma-frontend-status" aria-live="polite"></div>
			<ul class="mediupma-frontend-list"></ul>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Check frontend upload permission.
	 *
	 * @param string $roles_csv Comma-separated roles.
	 * @return bool
	 */
	private function user_can_frontend_upload( $roles_csv ) {
		if ( Capabilities::can( 'upload' ) ) {
			return true;
		}

		if ( '' === trim( (string) $roles_csv ) ) {
			return false;
		}

		$user = wp_get_current_user();
		$allowed = array_map( 'trim', explode( ',', (string) $roles_csv ) );
		return (bool) array_intersect( $user->roles, $allowed );
	}

	/**
	 * Build accept attribute for file input.
	 *
	 * @return string
	 */
	private function accept_attr() {
		$exts = File_Validator::allowed_extensions();
		$parts = array();
		foreach ( $exts as $ext ) {
			$parts[] = '.' . $ext;
		}
		return implode( ',', $parts );
	}

	/**
	 * AJAX: simple frontend file upload (non-chunked, smaller files).
	 *
	 * @return void
	 */
	public function ajax_frontend_upload() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'medianest-upload-manager' ) ), 403 );
		}

		Capabilities::require_ajax( 'upload' );
		check_ajax_referer( Admin::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file provided.', 'medianest-upload-manager' ) ), 400 );
		}

		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$target = isset( $_POST['targetSubdir'] ) ? sanitize_text_field( wp_unslash( $_POST['targetSubdir'] ) ) : '';

		$filetype = File_Validator::validate_filename( $name );
		if ( is_wp_error( $filetype ) ) {
			wp_send_json_error( array( 'message' => $filetype->get_error_message() ), 400 );
		}

		$content_check = File_Validator::validate_upload( $file['tmp_name'], $name );
		if ( is_wp_error( $content_check ) ) {
			wp_send_json_error( array( 'message' => $content_check->get_error_message() ), 400 );
		}

		$relative = '' !== trim( $target ) ? trim( $target, '/' ) . '/' . $name : $name;
		$abs      = Paths::abs_path_from_relative( $relative );
		if ( is_wp_error( $abs ) ) {
			wp_send_json_error( array( 'message' => $abs->get_error_message() ), 400 );
		}

		$dir = dirname( $abs );
		wp_mkdir_p( $dir );
		Paths::harden_directory( $dir );

		if ( file_exists( $abs ) ) {
			$handling = Settings::get( 'duplicate_handling', 'rename' );
			if ( 'skip' === $handling ) {
				wp_send_json_error( array( 'message' => __( 'File already exists.', 'medianest-upload-manager' ) ), 409 );
			}
			if ( 'rename' === $handling ) {
				$pathinfo  = pathinfo( $abs );
				$ext       = isset( $pathinfo['extension'] ) && '' !== $pathinfo['extension'] ? '.' . $pathinfo['extension'] : '';
				$abs       = trailingslashit( $pathinfo['dirname'] ) . $pathinfo['filename'] . '-' . gmdate( 'Ymd-His' ) . $ext;
				$relative  = Paths::relative_from_abs( $abs );
				if ( is_wp_error( $relative ) ) {
					wp_send_json_error( array( 'message' => $relative->get_error_message() ), 400 );
				}
			}
		}

		if ( ! move_uploaded_file( $file['tmp_name'], $abs ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save file.', 'medianest-upload-manager' ) ), 500 );
		}

		Hooks::after_upload( $relative );

		wp_send_json_success(
			array(
				'message'  => __( 'Upload completed.', 'medianest-upload-manager' ),
				'relative' => $relative,
			)
		);
	}
}
